<?php
require_once 'auth.php';
$pdo = get_pdo();

// ── Fetch payments with joins ──────────────────────────────────
$payments = $pdo->query("
  SELECT p.*, i.invoice_number, c.business_name
  FROM payments p
  JOIN invoices i ON p.invoice_id = i.id
  JOIN clients  c ON i.client_id  = c.id
  ORDER BY p.payment_date DESC, p.created_at DESC
")->fetchAll();

// Summary stats
$totalCollected = array_sum(array_column($payments,'amount'));
$thisMonth = array_sum(array_map(fn($p) => date('Y-m',strtotime($p['payment_date'])) === date('Y-m') ? $p['amount'] : 0, $payments));
$byMode = [];
foreach ($payments as $p) { $byMode[$p['payment_mode']] = ($byMode[$p['payment_mode']] ?? 0) + $p['amount']; }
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
        <div><div class="kpi-label">NEFT / RTGS</div><div class="kpi-value" style="font-size:1.2rem;"><?= format_currency(($byMode['NEFT']??0)+($byMode['RTGS']??0)) ?></div></div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="kpi-card green"><div class="kpi-icon green"><i class="fas fa-mobile-alt"></i></div>
        <div><div class="kpi-label">UPI / IMPS</div><div class="kpi-value" style="font-size:1.2rem;"><?= format_currency(($byMode['UPI']??0)+($byMode['IMPS']??0)) ?></div></div></div>
    </div>
  </div>

  <div class="admin-card">
    <div class="admin-card-header"><h6><i class="fas fa-history"></i> All Payments</h6></div>
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table id="payTable" class="admin-table w-100">
          <thead><tr>
            <th>Date</th><th>Invoice No.</th><th>Client</th>
            <th>Amount</th><th>Mode</th><th>Transaction Ref</th><th>Notes</th>
          </tr></thead>
          <tbody>
            <?php foreach ($payments as $p): ?>
            <tr>
              <td><?= date('d M Y',strtotime($p['payment_date'])) ?></td>
              <td><strong><?= htmlspecialchars($p['invoice_number']) ?></strong></td>
              <td><?= htmlspecialchars($p['business_name']) ?></td>
              <td class="fw-semibold text-success"><?= format_currency($p['amount']) ?></td>
              <td><span class="badge-status badge-sent"><?= htmlspecialchars($p['payment_mode']) ?></span></td>
              <td><?= htmlspecialchars($p['transaction_reference']??'—') ?></td>
              <td><?= htmlspecialchars($p['notes']??'—') ?></td>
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
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script>
$(function(){
  $('#payTable').DataTable({order:[[0,'desc']],pageLength:25});
  $('#sidebarToggle').on('click',function(){ $('.admin-sidebar').toggleClass('open'); });
});
</script>
</body></html>
