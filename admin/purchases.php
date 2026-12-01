<?php
require_once 'auth.php';
$pdo     = get_pdo();
$company = get_company_settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_purchase') {
        $vendorId = (int)($_POST['vendor_id'] ?? 0);
        $billNo   = trim(sanitize_input($_POST['bill_number'] ?? ''));
        $pDate    = sanitize_input($_POST['purchase_date'] ?? date('Y-m-d'));
        $freight  = max(0.0, (float)($_POST['freight_charges'] ?? 0));
        $notes    = sanitize_input($_POST['notes'] ?? '');
        $rawItems = $_POST['items'] ?? [];

        if ($vendorId <= 0 || $billNo === '') {
            send_json_response('error', 'Vendor and Vendor Bill No. are required.');
        }

        // Duplicate bill check per vendor
        $dup = $pdo->prepare("SELECT id FROM purchases WHERE vendor_id = ? AND bill_number = ? LIMIT 1");
        $dup->execute([$vendorId, $billNo]);
        if ($dup->fetch()) {
            send_json_response('error', 'Duplicate Bill No. "' . $billNo . '" already exists for this vendor.');
        }

        $vStmt = $pdo->prepare("SELECT state_code FROM vendors WHERE id = ? LIMIT 1");
        $vStmt->execute([$vendorId]);
        $vendorState = (string)($vStmt->fetchColumn() ?: ($company['state_code'] ?? '09'));
        $isIgst      = $vendorState !== ($company['state_code'] ?? '09');

        $items = [];
        $sub = 0.0; $disc = 0.0; $taxableSum = 0.0; $gstSum = 0.0;
        foreach ($rawItems as $r) {
            $itemId = (int)($r['item_id'] ?? 0);
            $qty    = max(0.0, (float)($r['qty'] ?? 0));
            $price  = max(0.0, (float)($r['unit_price'] ?? 0));
            $discP  = min(100.0, max(0.0, (float)($r['discount'] ?? 0)));
            $gstR   = max(0.0, (float)($r['gst_rate'] ?? 18));
            if ($itemId <= 0 || $qty <= 0) continue;

            $cStmt = $pdo->prepare("SELECT item_name, hsn_sac_code, unit FROM items_catalog WHERE id = ? LIMIT 1");
            $cStmt->execute([$itemId]);
            $cat = $cStmt->fetch();
            if (!$cat) continue;

            $gross   = $qty * $price;
            $discA   = $gross * ($discP / 100.0);
            $taxable = $gross - $discA;
            $gstAmt  = $taxable * ($gstR / 100.0);
            $lineTot = $taxable + $gstAmt;

            $sub        += $gross;
            $disc       += $discA;
            $taxableSum += $taxable;
            $gstSum     += $gstAmt;

            $items[] = [
                'item_id'  => $itemId,
                'name'     => $cat['item_name'],
                'hsn'      => $cat['hsn_sac_code'] ?? '',
                'unit'     => $cat['unit'] ?? 'Nos',
                'qty'      => $qty,
                'price'    => $price,
                'discount' => $discP,
                'taxable'  => round($taxable, 2),
                'gst_rate' => $gstR,
                'gst_amt'  => round($gstAmt, 2),
                'total'    => round($lineTot, 2),
            ];
        }

        if (!$items) {
            send_json_response('error', 'Please add at least one valid item with quantity > 0.');
        }

        $cgst  = $isIgst ? 0.0 : round($gstSum / 2, 2);
        $sgst  = $isIgst ? 0.0 : round($gstSum / 2, 2);
        $igst  = $isIgst ? round($gstSum, 2) : 0.0;
        $grand = round($taxableSum + $gstSum + $freight, 2);
        $purNo = generate_purchase_number($pdo);

        try {
            $pdo->beginTransaction();
            $pdo->prepare("
                INSERT INTO purchases (purchase_number,vendor_id,bill_number,purchase_date,subtotal,total_discount,freight_charges,taxable_value,cgst_amount,sgst_amount,igst_amount,grand_total,paid_amount,balance_due,payment_status,notes,status,created_at,updated_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0.00,?,'unpaid',?,'active',NOW(),NOW())
            ")->execute([$purNo,$vendorId,$billNo,$pDate,round($sub,2),round($disc,2),$freight,round($taxableSum,2),$cgst,$sgst,$igst,$grand,$grand,$notes]);
            $purId = (int)$pdo->lastInsertId();

            $insItem = $pdo->prepare("INSERT INTO purchase_items (purchase_id,item_id,item_name,hsn_sac_code,unit,qty,unit_price,discount_percent,taxable_amount,gst_rate,gst_amount,line_total) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
            foreach ($items as $it) {
                $insItem->execute([$purId,$it['item_id'],$it['name'],$it['hsn'],$it['unit'],$it['qty'],$it['price'],$it['discount'],$it['taxable'],$it['gst_rate'],$it['gst_amt'],$it['total']]);
                adjust_item_stock($pdo, $it['item_id'], $it['qty'], 'PURCHASE_IN', 'purchase', $purId, 'Purchase ' . $purNo . ' (Bill ' . $billNo . ')', (int)$currentAdmin['id'], true);
                $pdo->prepare("UPDATE items_catalog SET purchase_rate = ? WHERE id = ?")->execute([$it['price'], $it['item_id']]);
            }

            $pdo->commit();
            send_json_response('success', 'Purchase ' . $purNo . ' saved and stock updated.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            send_json_response('error', $e->getMessage());
        }
    }

    if ($action === 'record_payment') {
        $purId  = (int)($_POST['purchase_id'] ?? 0);
        $amount = round((float)($_POST['amount'] ?? 0), 2);
        $mode   = sanitize_input($_POST['payment_mode'] ?? 'NEFT');
        $date   = sanitize_input($_POST['payment_date'] ?? date('Y-m-d'));
        $ref    = sanitize_input($_POST['transaction_reference'] ?? '');
        $notes  = sanitize_input($_POST['notes'] ?? '');

        if ($amount <= 0) send_json_response('error', 'Amount must be > 0.');

        try {
            $pdo->beginTransaction();
            $pStmt = $pdo->prepare("SELECT grand_total, paid_amount FROM purchases WHERE id=? FOR UPDATE");
            $pStmt->execute([$purId]);
            $pRow = $pStmt->fetch();
            if (!$pRow) throw new RuntimeException('Purchase not found.');

            $maxPay = round((float)$pRow['grand_total'] - (float)$pRow['paid_amount'], 2);
            if ($amount > $maxPay + 0.01) {
                throw new InvalidArgumentException('Amount exceeds balance due (₹' . number_format($maxPay, 2) . ').');
            }

            $pdo->prepare("INSERT INTO purchase_payments (purchase_id,payment_date,amount,payment_mode,transaction_reference,notes,created_at) VALUES (?,?,?,?,?,?,NOW())")
                ->execute([$purId,$date,$amount,$mode,$ref,$notes]);

            $newPaid = round((float)$pRow['paid_amount'] + $amount, 2);
            $bal     = max(0.0, round((float)$pRow['grand_total'] - $newPaid, 2));
            $pStat   = $bal <= 0.01 ? 'paid' : 'partial';
            $pdo->prepare("UPDATE purchases SET paid_amount=?, balance_due=?, payment_status=?, updated_at=NOW() WHERE id=?")
                ->execute([$newPaid, $bal, $pStat, $purId]);

            $pdo->commit();
            send_json_response('success', 'Vendor payment recorded.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            send_json_response('error', $e->getMessage());
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $pdo->beginTransaction();
            reverse_reference_stock($pdo, 'purchase', $id, 'RETURN_OUT', 'Purchase deleted/reversed #' . $id, (int)$currentAdmin['id']);
            $pdo->prepare("DELETE FROM purchase_payments WHERE purchase_id=?")->execute([$id]);
            $pdo->prepare("DELETE FROM purchase_items WHERE purchase_id=?")->execute([$id]);
            $pdo->prepare("DELETE FROM purchases WHERE id=?")->execute([$id]);
            $pdo->commit();
            send_json_response('success', 'Purchase deleted and stock reversed.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            send_json_response('error', $e->getMessage());
        }
    }
}

$purchases = $pdo->query("
    SELECT p.*, v.business_name AS vendor_name
    FROM purchases p
    LEFT JOIN vendors v ON p.vendor_id = v.id
    ORDER BY p.purchase_date DESC, p.id DESC
")->fetchAll();

$vendors = $pdo->query("SELECT id, business_name, state_code FROM vendors WHERE status='active' ORDER BY business_name")->fetchAll();
$catalog = $pdo->query("SELECT id, item_name, hsn_sac_code, unit, purchase_rate, gst_rate, current_stock FROM items_catalog WHERE status='active' ORDER BY item_name")->fetchAll();

$totPur  = array_sum(array_column($purchases, 'grand_total'));
$totPaid = array_sum(array_column($purchases, 'paid_amount'));
$totDue  = array_sum(array_column($purchases, 'balance_due'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Purchases | Bhagirathi Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="assets/css/admin.css" rel="stylesheet">
</head>
<body>
<div class="admin-wrapper">
<?php include 'partials/sidebar.php'; ?>
<div class="admin-main">
<div class="admin-topbar">
  <button class="btn-action view me-2 d-lg-none" id="sidebarToggle"><i class="fas fa-bars"></i></button>
  <div class="topbar-title">Purchases &amp; Vendor Bills</div>
  <div class="topbar-actions d-flex gap-2">
    <a href="vendors.php" class="btn-admin-secondary"><i class="fas fa-truck me-1"></i>Vendors</a>
    <a href="stock.php" class="btn-admin-secondary"><i class="fas fa-warehouse me-1"></i>Stock Ledger</a>
    <button type="button" class="btn-admin-primary" data-bs-toggle="modal" data-bs-target="#purModal"><i class="fas fa-plus"></i> New Purchase</button>
  </div>
</div>

<div class="admin-content">
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-4"><div class="kpi-card navy"><div class="kpi-icon navy"><i class="fas fa-shopping-cart"></i></div>
      <div><div class="kpi-label">Total Purchased</div><div class="kpi-value" style="font-size:1.2rem;"><?= format_currency($totPur) ?></div></div></div></div>
    <div class="col-6 col-md-4"><div class="kpi-card teal"><div class="kpi-icon teal"><i class="fas fa-check-circle"></i></div>
      <div><div class="kpi-label">Paid to Vendors</div><div class="kpi-value" style="font-size:1.2rem;"><?= format_currency($totPaid) ?></div></div></div></div>
    <div class="col-12 col-md-4"><div class="kpi-card red"><div class="kpi-icon red"><i class="fas fa-exclamation-circle"></i></div>
      <div><div class="kpi-label">Payable Due</div><div class="kpi-value" style="font-size:1.2rem;"><?= format_currency($totDue) ?></div></div></div></div>
  </div>

  <div class="admin-card">
    <div class="admin-card-header"><h6><i class="fas fa-file-invoice"></i> All Purchase Bills</h6></div>
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table id="purTable" class="admin-table w-100">
          <thead><tr>
            <th>Purchase No.</th><th>Vendor</th><th>Bill No.</th><th>Date</th>
            <th>Grand Total</th><th>Paid</th><th>Due</th><th>Status</th><th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($purchases as $p): ?>
            <tr>
              <td><strong class="text-navy"><?= htmlspecialchars($p['purchase_number']) ?></strong></td>
              <td><?= htmlspecialchars($p['vendor_name'] ?? '—') ?></td>
              <td><code><?= htmlspecialchars($p['bill_number']) ?></code></td>
              <td><?= date('d M Y', strtotime($p['purchase_date'])) ?></td>
              <td class="fw-semibold"><?= format_currency((float)$p['grand_total']) ?></td>
              <td class="text-success"><?= format_currency((float)$p['paid_amount']) ?></td>
              <td class="<?= (float)$p['balance_due']>0?'text-danger fw-semibold':'' ?>"><?= format_currency((float)$p['balance_due']) ?></td>
              <td><span class="badge-status <?= ['unpaid'=>'badge-unpaid','partial'=>'badge-partial','paid'=>'badge-paid'][$p['payment_status']] ?? 'badge-draft' ?>"><?= strtoupper($p['payment_status']) ?></span></td>
              <td>
                <?php if ($p['payment_status'] !== 'paid'): ?>
                <button class="btn-action edit btn-pay" data-id="<?= (int)$p['id'] ?>" data-no="<?= htmlspecialchars($p['purchase_number']) ?>" data-bal="<?= (float)$p['balance_due'] ?>" title="Pay Vendor"><i class="fas fa-rupee-sign"></i></button>
                <?php endif; ?>
                <button class="btn-action delete btn-del" data-id="<?= (int)$p['id'] ?>" data-no="<?= htmlspecialchars($p['purchase_number']) ?>" title="Delete & Reverse Stock"><i class="fas fa-trash"></i></button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
</div>
</div>

<!-- New Purchase Modal -->
<div class="modal fade" id="purModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header" style="background:var(--navy);color:white;">
        <h5 class="modal-title"><i class="fas fa-shopping-cart me-2"></i>New Purchase Bill (Stock In)</h5>
        <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="purForm">
          <input type="hidden" name="action" value="save_purchase">
          <div class="row g-3 mb-3">
            <div class="col-md-4">
              <label class="admin-form-label">Vendor <span class="text-danger">*</span></label>
              <select name="vendor_id" class="admin-form-control" required>
                <option value="">— Select Vendor —</option>
                <?php foreach ($vendors as $v): ?>
                  <option value="<?= (int)$v['id'] ?>"><?= htmlspecialchars($v['business_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="admin-form-label">Vendor Bill / Challan No. <span class="text-danger">*</span></label>
              <input type="text" name="bill_number" class="admin-form-control" required placeholder="e.g. INV-904">
            </div>
            <div class="col-md-3">
              <label class="admin-form-label">Purchase Date</label>
              <input type="date" name="purchase_date" class="admin-form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-2">
              <label class="admin-form-label">Freight (₹)</label>
              <input type="number" name="freight_charges" class="admin-form-control" step="0.01" value="0">
            </div>
          </div>

          <div class="table-responsive mb-2">
            <table class="table table-sm align-middle">
              <thead><tr>
                <th>Catalog Item</th><th style="width:90px;">Qty</th><th style="width:120px;">Buy Rate (₹)</th>
                <th style="width:90px;">Disc %</th><th style="width:90px;">GST %</th><th style="width:40px;"></th>
              </tr></thead>
              <tbody id="pur-items-body"></tbody>
            </table>
          </div>
          <button type="button" id="add-pur-row" class="btn-admin-secondary btn-sm mb-3"><i class="fas fa-plus me-1"></i>Add Item</button>
          <div class="mb-2">
            <label class="admin-form-label">Notes</label>
            <input type="text" name="notes" class="admin-form-control" placeholder="Optional remarks">
          </div>
          <div id="pur-err"></div>
          <button type="submit" class="btn-admin-primary mt-2"><i class="fas fa-save me-1"></i>Save Purchase &amp; Update Stock</button>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Vendor Payment Modal -->
<div class="modal fade" id="vPayModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:440px;">
    <div class="modal-content">
      <div class="modal-header" style="background:var(--navy);color:white;">
        <h5 class="modal-title">Pay Vendor — <span id="vp-no"></span></h5>
        <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="vpForm">
          <input type="hidden" name="action" value="record_payment">
          <input type="hidden" name="purchase_id" id="vp-id">
          <div class="mb-2"><label class="admin-form-label">Date</label><input type="date" name="payment_date" class="admin-form-control" value="<?= date('Y-m-d') ?>" required></div>
          <div class="mb-2"><label class="admin-form-label">Amount (₹)</label><input type="number" name="amount" id="vp-amt" class="admin-form-control" step="0.01" min="0.01" required></div>
          <div class="mb-2"><label class="admin-form-label">Mode</label>
            <select name="payment_mode" class="admin-form-control"><option>NEFT</option><option>RTGS</option><option>UPI</option><option>IMPS</option><option>Cash</option><option>Cheque</option></select>
          </div>
          <div class="mb-2"><label class="admin-form-label">Ref No.</label><input type="text" name="transaction_reference" class="admin-form-control"></div>
          <div class="mb-2"><label class="admin-form-label">Notes</label><input type="text" name="notes" class="admin-form-control"></div>
          <div id="vp-err"></div>
          <button type="submit" class="btn-admin-primary w-100 mt-2">Record Payment</button>
        </form>
      </div>
    </div>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script>
window.PUR_CATALOG = <?= json_encode($catalog) ?>;
$(function(){
  $('#purTable').DataTable({order:[[3,'desc']],pageLength:25});
  $('#sidebarToggle').on('click', function(){ $('.admin-sidebar').toggleClass('open'); });

  let rIdx = 0;
  function addPurRow() {
    rIdx++;
    let opts = '<option value="">— Select Item —</option>';
    window.PUR_CATALOG.forEach(c => {
      opts += `<option value="${c.id}" data-rate="${c.purchase_rate||0}" data-gst="${parseFloat(c.gst_rate||18)}">${c.item_name} (Stock: ${parseFloat(c.current_stock||0)})</option>`;
    });
    $('#pur-items-body').append(`
      <tr>
        <td><select name="items[${rIdx}][item_id]" class="admin-form-control pur-item-sel" required>${opts}</select></td>
        <td><input type="number" name="items[${rIdx}][qty]" class="admin-form-control" value="1" step="0.01" min="0.01" required></td>
        <td><input type="number" name="items[${rIdx}][unit_price]" class="admin-form-control pur-rate" value="0" step="0.01" min="0" required></td>
        <td><input type="number" name="items[${rIdx}][discount]" class="admin-form-control" value="0" step="0.01" min="0" max="100"></td>
        <td><input type="number" name="items[${rIdx}][gst_rate]" class="admin-form-control pur-gst" value="18" step="0.01" min="0"></td>
        <td><button type="button" class="btn-action delete rm-pur-row"><i class="fas fa-times"></i></button></td>
      </tr>
    `);
  }
  addPurRow();
  $('#add-pur-row').on('click', addPurRow);
  $(document).on('click', '.rm-pur-row', function(){ $(this).closest('tr').remove(); });
  $(document).on('change', '.pur-item-sel', function(){
    const opt = $(this).find('option:selected');
    const tr = $(this).closest('tr');
    tr.find('.pur-rate').val(parseFloat(opt.data('rate') || 0).toFixed(2));
    tr.find('.pur-gst').val(parseFloat(opt.data('gst') ?? 18));
  });

  $('#purForm').on('submit', function(e){
    e.preventDefault();
    $.post('purchases.php', $(this).serialize(), function(res){
      if (res.status === 'success') location.reload();
      else $('#pur-err').html('<div class="alert alert-danger py-2">' + res.message + '</div>');
    }, 'json');
  });

  $(document).on('click', '.btn-pay', function(){
    $('#vp-id').val($(this).data('id'));
    $('#vp-no').text($(this).data('no'));
    $('#vp-amt').val(parseFloat($(this).data('bal')).toFixed(2));
    $('#vp-err').html('');
    bootstrap.Modal.getOrCreateInstance('#vPayModal').show();
  });

  $('#vpForm').on('submit', function(e){
    e.preventDefault();
    $.post('purchases.php', $(this).serialize(), function(res){
      if (res.status === 'success') location.reload();
      else $('#vp-err').html('<div class="alert alert-danger py-2">' + res.message + '</div>');
    }, 'json');
  });

  $(document).on('click', '.btn-del', function(){
    if (!confirm('Delete Purchase ' + $(this).data('no') + ' and reverse its stock?')) return;
    $.post('purchases.php', {action:'delete', id:$(this).data('id')}, function(res){
      if (res.status === 'success') location.reload();
      else alert(res.message);
    }, 'json');
  });
});
</script>
</body></html>
