<?php
require_once 'auth.php';
$pdo = get_pdo();

// ── Filters ───────────────────────────────────────────────────
$fy    = get_financial_year();
[$fyS] = explode('-', $fy);
$from  = sanitize_input($_GET['from'] ?? ($fyS . '-04-01'));
$to    = sanitize_input($_GET['to']   ?? date('Y-m-d'));
$clientFilter = (int)($_GET['client_id'] ?? 0);
$gstinFilter  = strtoupper(trim(sanitize_input($_GET['gstin'] ?? '')));

$whereSql = "i.invoice_date BETWEEN ? AND ? AND i.status='active'";
$whereParams = [$from, $to];
if ($clientFilter > 0) {
    $whereSql .= " AND i.client_id = ?";
    $whereParams[] = $clientFilter;
}
if ($gstinFilter !== '') {
    $whereSql .= " AND UPPER(COALESCE(c.gstin,'')) LIKE ?";
    $whereParams[] = '%' . $gstinFilter . '%';
}

// ── CSV Export (Monthly or Invoice-wise) ───────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $rows = $pdo->prepare("
        SELECT DATE_FORMAT(i.invoice_date,'%Y-%m') as month,
               COALESCE(SUM(i.taxable_value),0) as taxable,
               COALESCE(SUM(i.cgst_amount),0)   as cgst,
               COALESCE(SUM(i.sgst_amount),0)   as sgst,
               COALESCE(SUM(i.igst_amount),0)   as igst,
               COALESCE(SUM(i.cgst_amount+i.sgst_amount+i.igst_amount),0) as total_tax,
               COALESCE(SUM(i.grand_total),0) as grand_total
        FROM invoices i
        LEFT JOIN clients c ON i.client_id = c.id
        WHERE $whereSql
        GROUP BY month ORDER BY month");
    $rows->execute($whereParams);
    $data = $rows->fetchAll();

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="gst-monthly-summary-'.date('Ymd').'.csv"');
    $f = fopen('php://output','w');
    fputcsv($f,['Month','Taxable Value','CGST','SGST','IGST','Total Tax','Grand Total']);
    foreach ($data as $row) {
        fputcsv($f,[$row['month'],
            number_format($row['taxable'],2,'.',''), number_format($row['cgst'],2,'.',''),
            number_format($row['sgst'],2,'.',''),    number_format($row['igst'],2,'.',''),
            number_format($row['total_tax'],2,'.',''),number_format($row['grand_total'],2,'.','')]);
    }
    fclose($f); exit;
}

if (isset($_GET['export']) && $_GET['export'] === 'invoices_csv') {
    $invStmt = $pdo->prepare("
        SELECT i.invoice_number, i.invoice_date, c.business_name, c.gstin,
               i.place_of_supply, i.place_of_supply_state_code,
               i.taxable_value, i.cgst_amount, i.sgst_amount, i.igst_amount,
               (i.cgst_amount+i.sgst_amount+i.igst_amount) AS total_tax,
               i.grand_total, i.payment_status
        FROM invoices i
        LEFT JOIN clients c ON i.client_id = c.id
        WHERE $whereSql
        ORDER BY i.invoice_date DESC, i.id DESC");
    $invStmt->execute($whereParams);

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="gst-invoice-register-'.date('Ymd').'.csv"');
    $f = fopen('php://output', 'w');
    fputcsv($f, ['Invoice No.','Date','Client Name','Client GSTIN','Place of Supply','Taxable Amount','CGST','SGST','IGST','Total Tax','Invoice Total','Payment Status']);
    foreach ($invStmt->fetchAll() as $r) {
        $pos = ($r['place_of_supply_state_code'] ? $r['place_of_supply_state_code'].' - ' : '') . ($r['place_of_supply'] ?? '');
        fputcsv($f, [
            $r['invoice_number'], $r['invoice_date'], $r['business_name'] ?? '',
            $r['gstin'] ?: 'Unregistered', $pos,
            number_format((float)$r['taxable_value'],2,'.',''),
            number_format((float)$r['cgst_amount'],2,'.',''),
            number_format((float)$r['sgst_amount'],2,'.',''),
            number_format((float)$r['igst_amount'],2,'.',''),
            number_format((float)$r['total_tax'],2,'.',''),
            number_format((float)$r['grand_total'],2,'.',''),
            strtoupper($r['payment_status'])
        ]);
    }
    fclose($f); exit;
}

// ── Fetch report data ──────────────────────────────────────────
$clientsList = $pdo->query("SELECT id, business_name, gstin FROM clients WHERE status='active' ORDER BY business_name")->fetchAll();

$monthly = $pdo->prepare("
    SELECT DATE_FORMAT(i.invoice_date,'%b %Y') as label,
           DATE_FORMAT(i.invoice_date,'%Y-%m') as ym,
           SUM(i.taxable_value) as taxable, SUM(i.cgst_amount) as cgst,
           SUM(i.sgst_amount) as sgst, SUM(i.igst_amount) as igst,
           SUM(i.cgst_amount+i.sgst_amount+i.igst_amount) as total_tax,
           SUM(i.grand_total) as grand_total,
           COUNT(*) as inv_count
    FROM invoices i
    LEFT JOIN clients c ON i.client_id = c.id
    WHERE $whereSql
    GROUP BY ym,label ORDER BY ym");
$monthly->execute($whereParams);
$rows = $monthly->fetchAll();

$invRegStmt = $pdo->prepare("
    SELECT i.*, c.business_name, c.gstin AS client_gstin,
           (i.cgst_amount+i.sgst_amount+i.igst_amount) AS total_tax
    FROM invoices i
    LEFT JOIN clients c ON i.client_id = c.id
    WHERE $whereSql
    ORDER BY i.invoice_date DESC, i.id DESC");
$invRegStmt->execute($whereParams);
$invoiceRegister = $invRegStmt->fetchAll();

$totals = ['taxable'=>0,'cgst'=>0,'sgst'=>0,'igst'=>0,'total_tax'=>0,'grand'=>0];
foreach ($rows as $r) {
    $totals['taxable']   += $r['taxable'];
    $totals['cgst']      += $r['cgst'];
    $totals['sgst']      += $r['sgst'];
    $totals['igst']      += $r['igst'];
    $totals['total_tax'] += $r['total_tax'];
    $totals['grand']     += $r['grand_total'];
}

// B2B vs B2C
$b2b = $pdo->prepare("SELECT COUNT(*) as cnt, COALESCE(SUM(i.taxable_value),0) as taxable, COALESCE(SUM(i.grand_total),0) as total FROM invoices i LEFT JOIN clients c ON i.client_id=c.id WHERE c.client_type='B2B' AND $whereSql");
$b2b->execute($whereParams); $b2bData = $b2b->fetch();
$b2c = $pdo->prepare("SELECT COUNT(*) as cnt, COALESCE(SUM(i.taxable_value),0) as taxable, COALESCE(SUM(i.grand_total),0) as total FROM invoices i LEFT JOIN clients c ON i.client_id=c.id WHERE (c.client_type='B2C' OR c.client_type IS NULL) AND $whereSql");
$b2c->execute($whereParams); $b2cData = $b2c->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>GST Reports | Bhagirathi Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="assets/css/admin.css" rel="stylesheet">
</head>
<body>
<div class="admin-wrapper">
<?php include 'partials/sidebar.php'; ?>
<div class="admin-main">
<div class="admin-topbar">
  <button class="btn-action view me-2 d-lg-none" id="sidebarToggle"><i class="fas fa-bars"></i></button>
  <div class="topbar-title">GST Summary Report — FY <?= $fy ?></div>
  <div class="topbar-actions d-flex flex-wrap gap-2">
    <a href="?export=csv&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&client_id=<?= $clientFilter ?>&gstin=<?= urlencode($gstinFilter) ?>" class="btn-admin-secondary"><i class="fas fa-download me-1"></i>Monthly CSV</a>
    <a href="?export=invoices_csv&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>&client_id=<?= $clientFilter ?>&gstin=<?= urlencode($gstinFilter) ?>" class="btn-admin-primary"><i class="fas fa-file-csv me-1"></i>Invoice Register CSV</a>
    <button type="button" onclick="window.print()" class="btn-action view"><i class="fas fa-print me-1"></i>Print</button>
  </div>
</div>
<div class="admin-content">

  <!-- Date & Client Filter -->
  <div class="admin-card mb-4">
    <div class="admin-card-body">
      <form method="GET" class="row g-3 align-items-end">
        <div class="col-md-2">
          <label class="admin-form-label">From Date</label>
          <input type="date" name="from" class="admin-form-control" value="<?= htmlspecialchars($from) ?>">
        </div>
        <div class="col-md-2">
          <label class="admin-form-label">To Date</label>
          <input type="date" name="to" class="admin-form-control" value="<?= htmlspecialchars($to) ?>">
        </div>
        <div class="col-md-3">
          <label class="admin-form-label">Client</label>
          <select name="client_id" class="admin-form-control">
            <option value="0">All Clients</option>
            <?php foreach ($clientsList as $cl): ?>
              <option value="<?= (int)$cl['id'] ?>" <?= $clientFilter===(int)$cl['id']?'selected':'' ?>>
                <?= htmlspecialchars($cl['business_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <label class="admin-form-label">GSTIN Filter</label>
          <input type="text" name="gstin" class="admin-form-control text-uppercase" value="<?= htmlspecialchars($gstinFilter) ?>" placeholder="e.g. 09AA...">
        </div>
        <div class="col-md-3 d-flex gap-2">
          <button type="submit" class="btn-admin-primary flex-fill"><i class="fas fa-filter me-1"></i>Apply</button>
          <a href="reports.php" class="btn-admin-secondary">Reset</a>
        </div>
        <div class="col-12 d-flex flex-wrap gap-2 pt-1">
          <?php
          $q1s=$fyS.'-04-01'; $q1e=$fyS.'-06-30';
          $q2s=$fyS.'-07-01'; $q2e=$fyS.'-09-30';
          $q3s=$fyS.'-10-01'; $q3e=$fyS.'-12-31';
          $q4s=($fyS+1).'-01-01'; $q4e=($fyS+1).'-03-31';
          ?>
          <span class="text-muted align-self-center" style="font-size:.8rem;">Quick FY <?= $fy ?>:</span>
          <a href="?from=<?=$q1s?>&to=<?=$q1e?>" class="btn-action view">Q1 (Apr–Jun)</a>
          <a href="?from=<?=$q2s?>&to=<?=$q2e?>" class="btn-action view">Q2 (Jul–Sep)</a>
          <a href="?from=<?=$q3s?>&to=<?=$q3e?>" class="btn-action view">Q3 (Oct–Dec)</a>
          <a href="?from=<?=$q4s?>&to=<?=$q4e?>" class="btn-action view">Q4 (Jan–Mar)</a>
        </div>
      </form>
    </div>
  </div>

  <!-- Summary Totals -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md"><div class="kpi-card navy"><div class="kpi-icon navy"><i class="fas fa-calculator"></i></div>
      <div><div class="kpi-label">Taxable Value</div><div class="kpi-value" style="font-size:1.1rem;"><?= format_currency($totals['taxable']) ?></div></div></div></div>
    <div class="col-6 col-md"><div class="kpi-card teal"><div class="kpi-icon teal"><i class="fas fa-percent"></i></div>
      <div><div class="kpi-label">CGST</div><div class="kpi-value" style="font-size:1.1rem;"><?= format_currency($totals['cgst']) ?></div></div></div></div>
    <div class="col-6 col-md"><div class="kpi-card teal"><div class="kpi-icon teal"><i class="fas fa-percent"></i></div>
      <div><div class="kpi-label">SGST</div><div class="kpi-value" style="font-size:1.1rem;"><?= format_currency($totals['sgst']) ?></div></div></div></div>
    <div class="col-6 col-md"><div class="kpi-card gold"><div class="kpi-icon gold"><i class="fas fa-percent"></i></div>
      <div><div class="kpi-label">IGST</div><div class="kpi-value" style="font-size:1.1rem;"><?= format_currency($totals['igst']) ?></div></div></div></div>
    <div class="col-6 col-md"><div class="kpi-card green"><div class="kpi-icon green"><i class="fas fa-rupee-sign"></i></div>
      <div><div class="kpi-label">Grand Total</div><div class="kpi-value" style="font-size:1.1rem;"><?= format_currency($totals['grand']) ?></div></div></div></div>
  </div>

  <!-- Chart + B2B/B2C -->
  <div class="row g-4 mb-4">
    <div class="col-lg-8">
      <div class="admin-card h-100">
        <div class="admin-card-header"><h6><i class="fas fa-chart-bar"></i> Monthly GST Collection</h6></div>
        <div class="admin-card-body"><canvas id="gstChart" height="280"></canvas></div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="admin-card h-100">
        <div class="admin-card-header"><h6><i class="fas fa-layer-group"></i> B2B vs B2C Breakdown</h6></div>
        <div class="admin-card-body">
          <div class="mb-4 p-3 rounded-3" style="background:rgba(13,138,114,.06);border:1px solid rgba(13,138,114,.2);">
            <div class="fw-bold text-teal mb-1">B2B (Registered)</div>
            <div class="fs-5 fw-bold"><?= format_currency($b2bData['total']) ?></div>
            <small class="text-muted"><?= $b2bData['cnt'] ?> invoices | Taxable: <?= format_currency($b2bData['taxable']) ?></small>
          </div>
          <div class="p-3 rounded-3" style="background:rgba(212,175,55,.08);border:1px solid rgba(212,175,55,.2);">
            <div class="fw-bold text-gold mb-1" style="color:var(--gold)!important;">B2C (Unregistered)</div>
            <div class="fs-5 fw-bold"><?= format_currency($b2cData['total']) ?></div>
            <small class="text-muted"><?= $b2cData['cnt'] ?> invoices | Taxable: <?= format_currency($b2cData['taxable']) ?></small>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Monthly Table -->
  <div class="admin-card">
    <div class="admin-card-header"><h6><i class="fas fa-table"></i> GSTR-1 Style Monthly Summary</h6></div>
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table class="admin-table w-100">
          <thead><tr>
            <th>Month</th><th>Invoices</th><th>Taxable Value</th>
            <th>CGST</th><th>SGST</th><th>IGST</th><th>Total Tax</th><th>Grand Total</th>
          </tr></thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
            <tr>
              <td><strong><?= $r['label'] ?></strong></td>
              <td><?= $r['inv_count'] ?></td>
              <td><?= format_currency($r['taxable']) ?></td>
              <td><?= format_currency($r['cgst']) ?></td>
              <td><?= format_currency($r['sgst']) ?></td>
              <td><?= format_currency($r['igst']) ?></td>
              <td class="fw-semibold"><?= format_currency($r['total_tax']) ?></td>
              <td class="fw-bold" style="color:var(--navy);"><?= format_currency($r['grand_total']) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
            <tr><td colspan="8" class="text-center text-muted py-4">No invoices found for selected period.</td></tr>
            <?php endif; ?>
          </tbody>
          <tfoot style="background:#F8FAFC;">
            <tr>
              <td colspan="2" class="fw-bold" style="padding:.75rem 1rem;">TOTAL</td>
              <td class="fw-bold"><?= format_currency($totals['taxable']) ?></td>
              <td class="fw-bold"><?= format_currency($totals['cgst']) ?></td>
              <td class="fw-bold"><?= format_currency($totals['sgst']) ?></td>
              <td class="fw-bold"><?= format_currency($totals['igst']) ?></td>
              <td class="fw-bold"><?= format_currency($totals['total_tax']) ?></td>
              <td class="fw-bold" style="color:var(--navy);"><?= format_currency($totals['grand']) ?></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
    <!-- Invoice-wise GST Register -->
  <div class="admin-card mt-4">
    <div class="admin-card-header d-flex justify-content-between align-items-center">
      <h6 class="mb-0"><i class="fas fa-file-invoice-dollar"></i> Invoice-wise GST Register (<?= count($invoiceRegister) ?>)</h6>
    </div>
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table class="admin-table w-100">
          <thead><tr>
            <th>Invoice No.</th><th>Date</th><th>Client Name</th><th>Client GSTIN</th>
            <th>Place of Supply</th><th>Taxable</th><th>CGST</th><th>SGST</th><th>IGST</th>
            <th>Total Tax</th><th>Invoice Total</th><th>Payment</th>
          </tr></thead>
          <tbody>
            <?php foreach ($invoiceRegister as $ir): ?>
            <tr>
              <td><a href="invoice-view.php?id=<?= (int)$ir['id'] ?>" class="fw-semibold text-navy"><?= htmlspecialchars($ir['invoice_number']) ?></a></td>
              <td><?= date('d M Y', strtotime($ir['invoice_date'])) ?></td>
              <td><?= htmlspecialchars($ir['business_name'] ?? '—') ?></td>
              <td><code><?= htmlspecialchars($ir['client_gstin'] ?: 'Unregistered') ?></code></td>
              <td><?= htmlspecialchars(($ir['place_of_supply_state_code'] ? $ir['place_of_supply_state_code'].' — ' : '') . ($ir['place_of_supply'] ?? '—')) ?></td>
              <td><?= format_currency((float)$ir['taxable_value']) ?></td>
              <td><?= format_currency((float)$ir['cgst_amount']) ?></td>
              <td><?= format_currency((float)$ir['sgst_amount']) ?></td>
              <td><?= format_currency((float)$ir['igst_amount']) ?></td>
              <td class="fw-semibold"><?= format_currency((float)$ir['total_tax']) ?></td>
              <td class="fw-bold text-navy"><?= format_currency((float)$ir['grand_total']) ?></td>
              <td>
                <span class="badge-status <?= [
                  'unpaid'=>'badge-unpaid','partial'=>'badge-partial','paid'=>'badge-paid'
                ][$ir['payment_status']] ?? 'badge-draft' ?>"><?= strtoupper($ir['payment_status']) ?></span>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$invoiceRegister): ?>
            <tr><td colspan="12" class="text-center text-muted py-4">No invoices match the selected filters.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
</div>
</div>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
$('#sidebarToggle').on('click',function(){ $('.admin-sidebar').toggleClass('open'); });

const labels = <?= json_encode(array_column($rows,'label')) ?>;
const taxable = <?= json_encode(array_map(fn($r)=>(float)$r['taxable'],$rows)) ?>;
const cgst    = <?= json_encode(array_map(fn($r)=>(float)$r['cgst'],$rows)) ?>;
const sgst    = <?= json_encode(array_map(fn($r)=>(float)$r['sgst'],$rows)) ?>;
const igst    = <?= json_encode(array_map(fn($r)=>(float)$r['igst'],$rows)) ?>;

new Chart(document.getElementById('gstChart'),{
  type:'bar',
  data:{
    labels,
    datasets:[
      {label:'CGST',data:cgst,backgroundColor:'rgba(13,138,114,.7)'},
      {label:'SGST',data:sgst,backgroundColor:'rgba(13,138,114,.4)'},
      {label:'IGST',data:igst,backgroundColor:'rgba(212,175,55,.7)'},
    ]
  },
  options:{
    responsive:true,maintainAspectRatio:false,
    plugins:{legend:{position:'top'}},
    scales:{x:{stacked:true},y:{stacked:true,ticks:{callback:v=>'₹'+v.toLocaleString('en-IN')}}}
  }
});
</script>
</body></html>
