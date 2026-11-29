<?php
require_once 'auth.php';
$pdo = get_pdo();

// ── AJAX handlers ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_payment') {
        try {
            $paymentId = (int)($_POST['payment_id'] ?? 0);
            $res = save_invoice_payment($pdo, [
                'invoice_id'            => (int)($_POST['invoice_id'] ?? 0),
                'amount'                => (float)($_POST['amount'] ?? 0),
                'payment_mode'          => sanitize_input($_POST['payment_mode'] ?? 'NEFT'),
                'payment_date'          => sanitize_input($_POST['payment_date'] ?? date('Y-m-d')),
                'transaction_reference' => sanitize_input($_POST['transaction_reference'] ?? ''),
                'bank_name'             => sanitize_input($_POST['bank_name'] ?? ''),
                'cheque_number'         => sanitize_input($_POST['cheque_number'] ?? ''),
                'notes'                 => sanitize_input($_POST['notes'] ?? ''),
            ], $paymentId);
            send_json_response('success', 'Payment saved. Invoice balance due: ' . format_currency($res['balance_due']), $res);
        } catch (Throwable $e) {
            send_json_response('error', $e->getMessage());
        }
    }

    if ($action === 'get_payment') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM payments WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) send_json_response('error', 'Payment not found.');
        send_json_response('success', 'ok', ['data' => $row]);
    }

    if ($action === 'delete_payment') {
        try {
            $id  = (int)($_POST['id'] ?? 0);
            $res = delete_invoice_payment($pdo, $id);
            send_json_response('success', 'Payment deleted and invoice balance recalculated.', $res);
        } catch (Throwable $e) {
            send_json_response('error', $e->getMessage());
        }
    }
}

// ── Fetch payments with invoice status & balance ──────────────
$payments = $pdo->query("
  SELECT p.*, i.invoice_number, i.grand_total AS inv_grand_total,
         i.paid_amount AS inv_paid_amount, i.balance_due AS inv_balance_due,
         i.payment_status AS inv_payment_status, c.business_name
  FROM payments p
  JOIN invoices i ON p.invoice_id = i.id
  LEFT JOIN clients c ON i.client_id = c.id
  ORDER BY p.payment_date DESC, p.created_at DESC
")->fetchAll();

// Fetch invoices for Record Payment dropdown & Pending Receivables table
$allInvoices = $pdo->query("
  SELECT i.id, i.invoice_number, i.invoice_date, i.due_date, i.grand_total,
         i.paid_amount, i.balance_due, i.payment_status, c.business_name
  FROM invoices i
  LEFT JOIN clients c ON i.client_id = c.id
  WHERE i.status = 'active'
  ORDER BY i.id DESC
")->fetchAll();

$pendingInvoices = array_filter($allInvoices, fn($inv) => in_array($inv['payment_status'], ['unpaid', 'partial'], true));

// Summary stats
$totalCollected = array_sum(array_column($payments, 'amount'));
$thisMonth = array_sum(array_map(fn($p) => date('Y-m', strtotime($p['payment_date'])) === date('Y-m') ? $p['amount'] : 0, $payments));
$byMode = [];
foreach ($payments as $p) {
    $m = strtoupper(trim((string)$p['payment_mode']));
    $byMode[$m] = ($byMode[$m] ?? 0) + (float)$p['amount'];
}
$neftRtgs = ($byMode['NEFT'] ?? 0) + ($byMode['RTGS'] ?? 0) + ($byMode['NEFT / RTGS'] ?? 0);
$upiImps  = ($byMode['UPI'] ?? 0)  + ($byMode['IMPS'] ?? 0) + ($byMode['UPI / IMPS'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Payments | Bhagirathi Admin</title>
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
  <div class="topbar-title">Payment Records</div>
  <div class="topbar-actions">
    <button type="button" class="btn-admin-primary" id="btn-open-add-pay">
      <i class="fas fa-plus"></i> Record Payment
    </button>
  </div>
</div>

<div class="admin-content">

  <!-- KPI Cards -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <div class="kpi-card teal"><div class="kpi-icon teal"><i class="fas fa-coins"></i></div>
        <div><div class="kpi-label">Total Collected</div><div class="kpi-value" style="font-size:1.2rem;"><?= format_currency($totalCollected) ?></div></div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="kpi-card gold"><div class="kpi-icon gold"><i class="fas fa-calendar-check"></i></div>
        <div><div class="kpi-label">This Month</div><div class="kpi-value" style="font-size:1.2rem;"><?= format_currency($thisMonth) ?></div></div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="kpi-card navy"><div class="kpi-icon navy"><i class="fas fa-university"></i></div>
        <div><div class="kpi-label">NEFT / RTGS</div><div class="kpi-value" style="font-size:1.2rem;"><?= format_currency($neftRtgs) ?></div></div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="kpi-card green"><div class="kpi-icon green"><i class="fas fa-mobile-alt"></i></div>
        <div><div class="kpi-label">UPI / IMPS</div><div class="kpi-value" style="font-size:1.2rem;"><?= format_currency($upiImps) ?></div></div></div>
    </div>
  </div>

  <!-- Pending / Unpaid Invoices Quick Strip -->
  <?php if ($pendingInvoices): ?>
  <div class="admin-card mb-4">
    <div class="admin-card-header d-flex justify-content-between align-items-center">
      <h6 class="mb-0"><i class="fas fa-clock text-warning me-1"></i> Pending Invoice Balances (<?= count($pendingInvoices) ?>)</h6>
      <a href="invoices.php" class="btn-action view" style="font-size:.78rem;">All Invoices</a>
    </div>
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table class="admin-table w-100">
          <thead><tr>
            <th>Invoice No.</th><th>Client</th><th>Date</th><th>Total</th><th>Paid</th><th>Balance Due</th><th>Status</th><th>Action</th>
          </tr></thead>
          <tbody>
            <?php foreach ($pendingInvoices as $pi): ?>
            <tr>
              <td><a href="invoice-view.php?id=<?= (int)$pi['id'] ?>" class="fw-semibold text-navy"><?= htmlspecialchars($pi['invoice_number']) ?></a></td>
              <td><?= htmlspecialchars($pi['business_name'] ?? '—') ?></td>
              <td><?= date('d M Y', strtotime($pi['invoice_date'])) ?></td>
              <td><?= format_currency((float)$pi['grand_total']) ?></td>
              <td class="text-success"><?= format_currency((float)$pi['paid_amount']) ?></td>
              <td class="text-danger fw-semibold"><?= format_currency((float)$pi['balance_due']) ?></td>
              <td>
                <span class="badge-status <?= $pi['payment_status']==='partial'?'badge-partial':'badge-unpaid' ?>">
                  <?= strtoupper(str_replace('_', ' ', $pi['payment_status'])) ?>
                </span>
              </td>
              <td>
                <button type="button" class="btn-action edit btn-quick-pay"
                  data-inv-id="<?= (int)$pi['id'] ?>"
                  data-balance="<?= (float)$pi['balance_due'] ?>">
                  <i class="fas fa-rupee-sign me-1"></i>Pay
                </button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- All Payments Table -->
  <div class="admin-card">
    <div class="admin-card-header"><h6><i class="fas fa-history"></i> All Payments</h6></div>
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table id="payTable" class="admin-table w-100">
          <thead><tr>
            <th>Date</th><th>Invoice No.</th><th>Client</th>
            <th>Amount</th><th>Mode</th><th>Transaction Ref</th><th>Invoice Status</th><th>Notes</th><th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($payments as $p): ?>
            <tr>
              <td><?= date('d M Y', strtotime($p['payment_date'])) ?></td>
              <td><a href="invoice-view.php?id=<?= (int)$p['invoice_id'] ?>" class="fw-semibold text-navy"><?= htmlspecialchars($p['invoice_number']) ?></a></td>
              <td><?= htmlspecialchars($p['business_name'] ?? '—') ?></td>
              <td class="fw-semibold text-success"><?= format_currency((float)$p['amount']) ?></td>
              <td><span class="badge-status badge-sent"><?= htmlspecialchars($p['payment_mode']) ?></span></td>
              <td><?= htmlspecialchars($p['transaction_reference'] ?: '—') ?></td>
              <td>
                <span class="badge-status <?= [
                  'unpaid'=>'badge-unpaid','partial'=>'badge-partial','paid'=>'badge-paid'
                ][$p['inv_payment_status']] ?? 'badge-draft' ?>"><?= strtoupper($p['inv_payment_status']) ?></span>
                <?php if ((float)$p['inv_balance_due'] > 0): ?>
                  <div class="text-danger" style="font-size:.72rem;">Due: <?= format_currency((float)$p['inv_balance_due']) ?></div>
                <?php endif; ?>
              </td>
              <td><?= htmlspecialchars($p['notes'] ?: '—') ?></td>
              <td>
                <button type="button" class="btn-action edit btn-edit-pay" data-id="<?= (int)$p['id'] ?>" title="Edit Payment"><i class="fas fa-edit"></i></button>
                <button type="button" class="btn-action delete btn-del-pay" data-id="<?= (int)$p['id'] ?>" title="Delete Payment"><i class="fas fa-trash"></i></button>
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

<!-- Record / Edit Payment Modal -->
<div class="modal fade" id="payModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:500px;">
    <div class="modal-content border-0 rounded-4 shadow-lg">
      <div class="modal-header" style="background:var(--navy);color:white;border-radius:1rem 1rem 0 0;">
        <h5 class="modal-title"><i class="fas fa-rupee-sign me-2"></i><span id="pay-modal-title">Record Payment</span></h5>
        <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <form id="payForm">
          <input type="hidden" name="action" value="save_payment">
          <input type="hidden" name="payment_id" id="p-id" value="0">
          <div class="mb-3">
            <label class="admin-form-label">Invoice <span class="text-danger">*</span></label>
            <select name="invoice_id" id="p-inv" class="admin-form-control" required>
              <option value="">— Select Invoice —</option>
              <?php foreach ($allInvoices as $inv): ?>
              <option value="<?= (int)$inv['id'] ?>"
                data-grand="<?= (float)$inv['grand_total'] ?>"
                data-paid="<?= (float)$inv['paid_amount'] ?>"
                data-balance="<?= (float)$inv['balance_due'] ?>">
                <?= htmlspecialchars($inv['invoice_number']) ?> — <?= htmlspecialchars($inv['business_name'] ?? '') ?> (Due: <?= format_currency((float)$inv['balance_due']) ?>)
              </option>
              <?php endforeach; ?>
            </select>
            <div id="inv-bal-hint" class="mt-1 text-muted" style="font-size:.8rem;"></div>
          </div>
          <div class="row g-3 mb-3">
            <div class="col-6">
              <label class="admin-form-label">Payment Date <span class="text-danger">*</span></label>
              <input type="date" name="payment_date" id="p-date" class="admin-form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-6">
              <label class="admin-form-label">Amount (₹) <span class="text-danger">*</span></label>
              <input type="number" name="amount" id="p-amt" class="admin-form-control" step="0.01" min="0.01" required>
            </div>
          </div>
          <div class="row g-3 mb-3">
            <div class="col-6">
              <label class="admin-form-label">Payment Mode</label>
              <select name="payment_mode" id="p-mode" class="admin-form-control">
                <option value="NEFT">NEFT</option>
                <option value="RTGS">RTGS</option>
                <option value="UPI">UPI</option>
                <option value="IMPS">IMPS</option>
                <option value="Cheque">Cheque</option>
                <option value="Cash">Cash</option>
              </select>
            </div>
            <div class="col-6">
              <label class="admin-form-label">Transaction Ref / UTR</label>
              <input type="text" name="transaction_reference" id="p-ref" class="admin-form-control" placeholder="UTR / Ref No.">
            </div>
          </div>
          <div class="mb-3">
            <label class="admin-form-label">Notes</label>
            <input type="text" name="notes" id="p-notes" class="admin-form-control" placeholder="Optional remarks">
          </div>
          <div id="pay-err" class="mb-2"></div>
          <button type="submit" class="btn-admin-primary w-100 justify-content-center"><i class="fas fa-check me-1"></i>Save Payment</button>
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
  $('#payTable').DataTable({order:[[0,'desc']],pageLength:25});
  $('#sidebarToggle').on('click',function(){ $('.admin-sidebar').toggleClass('open'); });

  function updateInvHint(fillAmount = true) {
    const opt = $('#p-inv option:selected');
    const bal = parseFloat(opt.data('balance'));
    const grand = parseFloat(opt.data('grand'));
    const paid = parseFloat(opt.data('paid'));
    if (!isNaN(bal)) {
      $('#inv-bal-hint').html('Total: <strong>₹' + grand.toFixed(2) + '</strong> | Paid: ₹' + paid.toFixed(2) + ' | <span class="text-danger">Balance Due: ₹' + bal.toFixed(2) + '</span>');
      if (fillAmount && bal > 0) $('#p-amt').val(bal.toFixed(2));
    } else {
      $('#inv-bal-hint').text('');
    }
  }

  $('#p-inv').on('change', () => updateInvHint(true));

  $('#btn-open-add-pay').on('click', function(){
    $('#payForm')[0].reset();
    $('#p-id').val(0);
    $('#p-date').val('<?= date('Y-m-d') ?>');
    $('#pay-modal-title').text('Record Payment');
    $('#inv-bal-hint').text('');
    $('#pay-err').html('');
    bootstrap.Modal.getOrCreateInstance('#payModal').show();
  });

  $(document).on('click', '.btn-quick-pay', function(){
    $('#payForm')[0].reset();
    $('#p-id').val(0);
    $('#p-date').val('<?= date('Y-m-d') ?>');
    $('#p-inv').val($(this).data('inv-id'));
    updateInvHint(true);
    $('#pay-modal-title').text('Record Payment');
    $('#pay-err').html('');
    bootstrap.Modal.getOrCreateInstance('#payModal').show();
  });

  $(document).on('click', '.btn-edit-pay', function(){
    $.post('payments.php', {action:'get_payment', id:$(this).data('id')}, function(res){
      if (res.status === 'success') {
        const d = res.data;
        $('#p-id').val(d.id);
        $('#p-inv').val(d.invoice_id);
        $('#p-date').val(d.payment_date);
        $('#p-amt').val(parseFloat(d.amount).toFixed(2));
        $('#p-mode').val(d.payment_mode);
        $('#p-ref').val(d.transaction_reference || '');
        $('#p-notes').val(d.notes || '');
        updateInvHint(false);
        $('#pay-modal-title').text('Edit Payment');
        $('#pay-err').html('');
        bootstrap.Modal.getOrCreateInstance('#payModal').show();
      } else alert(res.message);
    }, 'json');
  });

  $('#payForm').on('submit', function(e){
    e.preventDefault();
    $.post('payments.php', $(this).serialize(), function(res){
      if (res.status === 'success') location.reload();
      else $('#pay-err').html('<div class="alert alert-danger py-2 mb-0">' + res.message + '</div>');
    }, 'json');
  });

  $(document).on('click', '.btn-del-pay', function(){
    if (!confirm('Delete this payment record? The parent invoice balance will be recalculated.')) return;
    $.post('payments.php', {action:'delete_payment', id:$(this).data('id')}, function(res){
      if (res.status === 'success') location.reload();
      else alert(res.message);
    }, 'json');
  });
});
</script>
</body></html>
