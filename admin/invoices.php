<?php
require_once 'auth.php';
$pdo = get_pdo();

// ── AJAX / POST: payment recording ────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'record_payment') {
        try {
            $res = save_invoice_payment($pdo, [
                'invoice_id'            => (int)($_POST['invoice_id'] ?? 0),
                'amount'                => (float)($_POST['amount'] ?? 0),
                'payment_mode'          => sanitize_input($_POST['payment_mode'] ?? 'NEFT'),
                'payment_date'          => sanitize_input($_POST['payment_date'] ?? date('Y-m-d')),
                'transaction_reference' => sanitize_input($_POST['transaction_reference'] ?? ''),
                'bank_name'             => sanitize_input($_POST['bank_name'] ?? ''),
                'cheque_number'         => sanitize_input($_POST['cheque_number'] ?? ''),
                'notes'                 => sanitize_input($_POST['notes'] ?? ''),
            ]);
            send_json_response('success', 'Payment recorded. Balance due: ' . format_currency($res['balance_due']), $res);
        } catch (Throwable $e) {
            send_json_response('error', $e->getMessage());
        }
    }

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $woLookup = $pdo->prepare("SELECT work_order_id FROM invoices WHERE id=?");
        $woLookup->execute([$id]);
        $woId = (int)($woLookup->fetchColumn() ?: 0);

        reverse_reference_stock($pdo, 'invoice', $id, 'RETURN_IN', 'Invoice deleted #' . $id, (int)($currentAdmin['id'] ?? 0) ?: null);
        $pdo->prepare("UPDATE quotations SET converted_to_invoice_id=NULL, status=IF(status='converted','accepted',status), updated_at=NOW() WHERE converted_to_invoice_id=?")->execute([$id]);
        $pdo->prepare("UPDATE work_orders SET converted_to_invoice_id=NULL WHERE converted_to_invoice_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM invoice_items WHERE invoice_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM payments WHERE invoice_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM invoices WHERE id=?")->execute([$id]);
        if ($woId > 0) {
            sync_work_order_fulfillment($pdo, $woId);
        }
        send_json_response('success','Invoice deleted');
    }
}

// ── Fetch invoices ─────────────────────────────────────────────
$filter = sanitize_input($_GET['status'] ?? 'all');
$sql    = "SELECT i.*, c.business_name, c.phone as client_phone, q.quotation_number, w.work_order_number
           FROM invoices i
           LEFT JOIN clients c ON i.client_id=c.id
           LEFT JOIN quotations q ON i.quotation_id=q.id
           LEFT JOIN work_orders w ON i.work_order_id=w.id";
$params = [];
if ($filter !== 'all') { $sql .= " WHERE i.payment_status=?"; $params[] = $filter; }
$sql .= " ORDER BY i.created_at DESC";
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$invoices = $stmt->fetchAll();

$counts = [];
foreach (['all','unpaid','partial','paid'] as $s) {
    $c = $pdo->prepare("SELECT COUNT(*) FROM invoices".($s!=='all'?" WHERE payment_status=?":""));
    $c->execute($s!=='all'?[$s]:[]);
    $counts[$s] = $c->fetchColumn();
}

// Summary stats
$totalRev   = (float)$pdo->query("SELECT COALESCE(SUM(paid_amount),0) FROM invoices WHERE status='active'")->fetchColumn();
$totalPend  = (float)$pdo->query("SELECT COALESCE(SUM(balance_due),0) FROM invoices WHERE payment_status IN ('unpaid','partial')")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Tax Invoices | Bhagirathi Admin</title>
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
  <div class="topbar-title">Tax Invoices</div>
  <div class="topbar-actions d-flex gap-2">
    <a href="quotations.php" class="btn-admin-secondary"><i class="fas fa-file-alt me-1"></i>Quotations</a>
    <a href="quotation-new.php?doc_type=invoice" class="btn-admin-primary"><i class="fas fa-plus"></i> New Invoice</a>
  </div>
</div>
<div class="admin-content">

  <!-- KPI strip -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <div class="kpi-card teal"><div class="kpi-icon teal"><i class="fas fa-rupee-sign"></i></div>
        <div><div class="kpi-label">Total Collected</div><div class="kpi-value" style="font-size:1.3rem;"><?= format_currency($totalRev) ?></div></div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="kpi-card red"><div class="kpi-icon red"><i class="fas fa-exclamation-circle"></i></div>
        <div><div class="kpi-label">Pending</div><div class="kpi-value" style="font-size:1.3rem;"><?= format_currency($totalPend) ?></div></div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="kpi-card gold"><div class="kpi-icon gold"><i class="fas fa-file-invoice"></i></div>
        <div><div class="kpi-label">Unpaid</div><div class="kpi-value"><?= $counts['unpaid'] ?></div></div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="kpi-card green"><div class="kpi-icon green"><i class="fas fa-check-circle"></i></div>
        <div><div class="kpi-label">Paid</div><div class="kpi-value"><?= $counts['paid'] ?></div></div></div>
    </div>
  </div>

  <!-- Filter Tabs -->
  <div class="admin-card mb-4">
    <div class="admin-card-body py-2">
      <div class="d-flex flex-wrap gap-2">
        <?php foreach (['all'=>'All','unpaid'=>'Unpaid','partial'=>'Partial','paid'=>'Paid'] as $key=>$label): ?>
        <a href="?status=<?= $key ?>" class="btn-action <?= $filter===$key?'edit':'view' ?>">
          <?= $label ?> <span class="badge bg-secondary ms-1"><?= $counts[$key] ?></span>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="admin-card">
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table id="invTable" class="admin-table w-100">
          <thead><tr>
            <th>Invoice No.</th><th>Client</th><th>Date</th><th>Grand Total</th>
            <th>Paid</th><th>Balance</th><th>Linked Docs</th><th>Status</th><th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($invoices as $inv): ?>
            <tr>
              <td><strong class="text-navy"><?= htmlspecialchars($inv['invoice_number']) ?></strong></td>
              <td><?= htmlspecialchars($inv['business_name']??'—') ?></td>
              <td><?= date('d M Y',strtotime($inv['invoice_date'])) ?></td>
              <td class="fw-semibold"><?= format_currency($inv['grand_total']) ?></td>
              <td class="text-success fw-semibold"><?= format_currency($inv['paid_amount']) ?></td>
              <td class="<?= $inv['balance_due']>0?'text-danger fw-semibold':'' ?>"><?= format_currency($inv['balance_due']) ?></td>
              <td style="font-size:.78rem;">
                <?php if (!empty($inv['quotation_id'])): ?>
                  <div><a href="quotation-view.php?id=<?= (int)$inv['quotation_id'] ?>" class="text-teal fw-semibold"><i class="fas fa-file-alt me-1"></i><?= htmlspecialchars($inv['quotation_number'] ?: 'Quotation #'.$inv['quotation_id']) ?></a></div>
                <?php endif; ?>
                <?php if (!empty($inv['work_order_id'])): ?>
                  <div><a href="work-order-new.php?id=<?= (int)$inv['work_order_id'] ?>" class="text-navy fw-semibold"><i class="fas fa-clipboard-list me-1"></i><?= htmlspecialchars($inv['work_order_number'] ?: 'WO #'.$inv['work_order_id']) ?></a></div>
                <?php endif; ?>
                <?php if (empty($inv['quotation_id']) && empty($inv['work_order_id'])): ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </td>
              <td><span class="badge-status <?= [
                'unpaid'=>'badge-unpaid','partial'=>'badge-partial','paid'=>'badge-paid'
              ][$inv['payment_status']] ?? 'badge-draft' ?>"><?= ucfirst($inv['payment_status']) ?></span></td>
              <td>
                <a href="invoice-view.php?id=<?= $inv['id'] ?>" class="btn-action view" title="View Formatted Tax Invoice"><i class="fas fa-eye"></i></a>
                <a href="quotation-new.php?inv_id=<?= $inv['id'] ?>" class="btn-action edit" title="Edit Invoice"><i class="fas fa-edit"></i></a>
                <?php if ($inv['payment_status'] !== 'paid'): ?>
                <button class="btn-action edit btn-pay"
                  data-id="<?= $inv['id'] ?>"
                  data-no="<?= htmlspecialchars($inv['invoice_number']) ?>"
                  data-balance="<?= $inv['balance_due'] ?>"
                  title="Record Payment"><i class="fas fa-rupee-sign"></i></button>
                <?php endif; ?>
                <button class="btn-action delete btn-delete" data-id="<?= $inv['id'] ?>" data-no="<?= htmlspecialchars($inv['invoice_number']) ?>"><i class="fas fa-trash"></i></button>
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

<!-- Payment Modal -->
<div class="modal fade" id="payModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:480px;">
    <div class="modal-content border-0 rounded-4 shadow-lg">
      <div class="modal-header" style="background:var(--navy);color:white;border-radius:1rem 1rem 0 0;">
        <h5 class="modal-title"><i class="fas fa-rupee-sign me-2"></i>Record Payment — <span id="pay-inv-no"></span></h5>
        <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <form id="payForm">
          <input type="hidden" name="action" value="record_payment">
          <input type="hidden" name="invoice_id" id="pay-inv-id">
          <div class="mb-3">
            <label class="admin-form-label">Payment Date</label>
            <input type="date" name="payment_date" class="admin-form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="row g-3 mb-3">
            <div class="col-7">
              <label class="admin-form-label">Amount (₹)</label>
              <input type="number" name="amount" id="pay-amount" class="admin-form-control" step="0.01" min="0.01" required>
              <small class="text-muted">Balance: <strong id="pay-balance-display"></strong></small>
            </div>
            <div class="col-5">
              <label class="admin-form-label">Payment Mode</label>
              <select name="payment_mode" class="admin-form-control" required>
                <option>NEFT</option><option>RTGS</option><option>UPI</option>
                <option>Cheque</option><option>Cash</option><option>IMPS</option>
              </select>
            </div>
          </div>
          <div class="mb-3">
            <label class="admin-form-label">Transaction Reference / UTR</label>
            <input type="text" name="transaction_reference" class="admin-form-control" placeholder="Ref number">
          </div>
          <div class="mb-3">
            <label class="admin-form-label">Notes</label>
            <textarea name="notes" class="admin-form-control" rows="2"></textarea>
          </div>
          <button type="submit" class="btn-admin-primary w-100"><i class="fas fa-check me-1"></i>Record Payment</button>
          <div id="pay-msg" class="mt-2"></div>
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
$(function(){
  $('#invTable').DataTable({order:[[0,'desc']],pageLength:25});
  $('#sidebarToggle').on('click',function(){ $('.admin-sidebar').toggleClass('open'); });

  $(document).on('click','.btn-pay',function(){
    const id=$(this).data('id'), no=$(this).data('no'), bal=$(this).data('balance');
    $('#pay-inv-id').val(id);
    $('#pay-inv-no').text(no);
    $('#pay-amount').val(parseFloat(bal).toFixed(2));
    $('#pay-balance-display').text('₹'+parseFloat(bal).toLocaleString('en-IN',{minimumFractionDigits:2}));
    new bootstrap.Modal('#payModal').show();
  });

  $('#payForm').on('submit',function(e){
    e.preventDefault();
    $.post('invoices.php',$(this).serialize(),function(res){
      if(res.status==='success'){ bootstrap.Modal.getInstance('#payModal').hide(); location.reload(); }
      else $('#pay-msg').html('<div class="alert alert-danger mt-2">'+res.message+'</div>');
    },'json');
  });

  $(document).on('click','.btn-delete',function(){
    if(!confirm('Delete invoice '+$(this).data('no')+'?')) return;
    $.post('invoices.php',{action:'delete',id:$(this).data('id')},function(res){
      if(res.status==='success') location.reload();
    },'json');
  });
});
</script>
</body></html>
