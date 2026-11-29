<?php
require_once 'auth.php';
$pdo     = get_pdo();
$company = get_company_settings($pdo);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    $_SESSION['flash'] = 'Invalid work order ID.';
    redirect(BASE_URL . '/admin/work-orders.php');
}

$stmt = $pdo->prepare("
    SELECT w.*,
           c.business_name, c.contact_person, c.phone AS client_phone, c.email AS client_email,
           c.billing_address, c.billing_city, c.billing_state, c.billing_state_code, c.billing_pincode,
           c.gstin AS client_gstin,
           q.quotation_number,
           i.invoice_number
    FROM work_orders w
    LEFT JOIN clients c ON w.client_id = c.id
    LEFT JOIN quotations q ON w.converted_to_quotation_id = q.id
    LEFT JOIN invoices i ON w.converted_to_invoice_id = i.id
    WHERE w.id = ?
");
$stmt->execute([$id]);
$wo = $stmt->fetch();

if (!$wo) {
    $_SESSION['flash'] = 'Work Order not found.';
    redirect(BASE_URL . '/admin/work-orders.php');
}

$ledger = get_work_order_ledger($pdo, $id);
$items  = $ledger['items'];

$sellerStateCode = trim((string)($company['state_code'] ?? '09'));
$buyerStateCode  = trim((string)($wo['place_of_supply_state_code'] ?? $wo['billing_state_code'] ?? $sellerStateCode));
$isInterstate    = ($buyerStateCode !== '' && $buyerStateCode !== $sellerStateCode);

$logoExists  = !empty($company['logo_path']) && file_exists(__DIR__ . '/../' . ltrim($company['logo_path'], '/'));
$sigExists   = !empty($company['signature_path']) && file_exists(__DIR__ . '/../' . ltrim($company['signature_path'], '/'));
$stampExists = !empty($company['stamp_path']) && file_exists(__DIR__ . '/../' . ltrim($company['stamp_path'], '/'));

$safeFilename = preg_replace('/[\/\\\\]+/', '-', $wo['work_order_number']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Work Order <?= htmlspecialchars($wo['work_order_number']) ?> | Bhagirathi Enterprises</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="assets/css/admin.css" rel="stylesheet">
<style>
.doc-toolbar {
  background: #fff;
  border-bottom: 1px solid #e2e8f0;
  padding: 12px 24px;
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
}
.doc-paper-wrap {
  padding: 24px 16px 48px;
}
.doc-sheet {
  max-width: 820px;
  margin: 0 auto;
  background: #ffffff;
  border: 1px solid #cbd5e1;
  box-shadow: 0 10px 30px rgba(11, 34, 57, 0.08);
  color: #1e293b;
  font-family: 'Inter', Arial, sans-serif;
  font-size: 12.5px;
  line-height: 1.45;
}
.doc-header {
  background: linear-gradient(135deg, #0B2239 0%, #103254 100%);
  color: #ffffff;
  padding: 24px 28px;
  border-bottom: 4px solid #D4AF37;
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 20px;
}
.doc-brand {
  display: flex;
  align-items: flex-start;
  gap: 14px;
}
.doc-logo-box {
  width: 58px;
  height: 58px;
  border-radius: 8px;
  background: rgba(255,255,255,0.1);
  border: 1px solid rgba(212,175,55,0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  flex-shrink: 0;
}
.doc-logo-box img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  background: #fff;
  padding: 4px;
}
.doc-logo-fallback {
  font-family: 'Playfair Display', Georgia, serif;
  font-weight: 700;
  font-size: 22px;
  color: #D4AF37;
}
.doc-company-name {
  font-family: 'Playfair Display', Georgia, serif;
  font-size: 22px;
  font-weight: 700;
  margin: 0 0 2px;
  letter-spacing: 0.3px;
}
.doc-tagline {
  font-size: 11px;
  color: #cbd5e1;
  margin-bottom: 6px;
}
.doc-company-meta {
  font-size: 11px;
  color: #e2e8f0;
  line-height: 1.5;
}
.doc-title-box {
  text-align: right;
  min-width: 220px;
}
.doc-title {
  font-size: 20px;
  font-weight: 800;
  letter-spacing: 1.2px;
  color: #D4AF37;
  text-transform: uppercase;
  margin-bottom: 6px;
}
.doc-meta-table {
  width: 100%;
  font-size: 11.5px;
  color: #f8fafc;
}
.doc-meta-table td {
  padding: 2px 0;
}
.doc-meta-table td:first-child {
  color: #94a3b8;
  padding-right: 10px;
}
.doc-meta-table td:last-child {
  font-weight: 600;
  text-align: right;
}
.doc-party-grid {
  display: grid;
  grid-template-columns: 1.25fr 1fr;
  border-bottom: 1px solid #e2e8f0;
}
.doc-party-cell {
  padding: 16px 24px;
}
.doc-party-cell:first-child {
  border-right: 1px solid #e2e8f0;
  background: #f8fafc;
}
.doc-section-label {
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: #0D8A72;
  margin-bottom: 6px;
}
.doc-subject-bar {
  padding: 10px 24px;
  background: #FAF9F6;
  border-bottom: 1px solid #e2e8f0;
  font-size: 12px;
}
.doc-table {
  width: 100%;
  border-collapse: collapse;
}
.doc-table thead th {
  background: #0B2239;
  color: #ffffff;
  font-size: 10.5px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  padding: 9px 8px;
  border: 1px solid #0B2239;
}
.doc-table tbody td {
  padding: 9px 8px;
  border-bottom: 1px solid #e2e8f0;
  border-right: 1px solid #f1f5f9;
  vertical-align: top;
  font-size: 12px;
}
.doc-table tbody tr:nth-child(even) {
  background: #fcfcfd;
}
.doc-summary-grid {
  display: grid;
  grid-template-columns: 1.2fr 1fr;
  border-top: 2px solid #0B2239;
}
.doc-summary-left {
  padding: 16px 24px;
  border-right: 1px solid #e2e8f0;
}
.doc-summary-right {
  padding: 14px 24px;
  background: #f8fafc;
}
.doc-words-box {
  background: rgba(13, 138, 114, 0.06);
  border: 1px dashed rgba(13, 138, 114, 0.4);
  border-radius: 4px;
  padding: 8px 12px;
  font-size: 11.5px;
  color: #0B2239;
  margin-bottom: 12px;
}
.doc-tot-row {
  display: flex;
  justify-content: space-between;
  padding: 4px 0;
  font-size: 12px;
  border-bottom: 1px solid #e2e8f0;
}
.doc-tot-row.grand {
  border-bottom: none;
  border-top: 2px solid #0B2239;
  margin-top: 6px;
  padding-top: 8px;
  font-size: 15px;
  font-weight: 700;
  color: #0B2239;
}
.doc-tot-row.grand span:last-child {
  color: #0D8A72;
}
.doc-terms-bank {
  display: grid;
  grid-template-columns: 1fr 1fr;
  border-top: 1px solid #e2e8f0;
  padding: 14px 24px;
  gap: 20px;
  font-size: 11px;
  color: #475569;
}
.doc-signatory-bar {
  display: flex;
  justify-content: space-between;
  align-items: flex-end;
  padding: 18px 24px 22px;
  border-top: 1px solid #e2e8f0;
}
.doc-sign-box {
  width: 220px;
  text-align: center;
}
.doc-sign-space {
  height: 54px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}
.doc-sign-space img {
  max-height: 48px;
  max-width: 110px;
  object-fit: contain;
}
.doc-sign-line {
  border-top: 1px solid #0B2239;
  padding-top: 4px;
  font-size: 11.5px;
  font-weight: 600;
  color: #0B2239;
}
.doc-footer-note {
  background: #f1f5f9;
  text-align: center;
  padding: 8px 16px;
  font-size: 10.5px;
  color: #64748b;
  border-top: 1px solid #e2e8f0;
}

@media print {
  body { background: #fff !important; }
  .admin-sidebar, .admin-sidebar-overlay, .doc-toolbar, .no-print { display: none !important; }
  .admin-main { margin-left: 0 !important; padding: 0 !important; width: 100% !important; }
  .doc-paper-wrap { padding: 0 !important; }
  .doc-sheet { box-shadow: none !important; border: none !important; max-width: 100% !important; }
}
</style>
</head>
<body>
<div class="admin-wrapper">
<?php include 'partials/sidebar.php'; ?>
<div class="admin-main">

  <!-- Action Toolbar -->
  <div class="doc-toolbar">
    <div class="d-flex align-items-center gap-2">
      <button class="btn-action view d-lg-none" id="sidebarToggle"><i class="fas fa-bars"></i></button>
      <a href="work-orders.php" class="btn-admin-secondary"><i class="fas fa-arrow-left me-1"></i>Back</a>
      <span class="fw-semibold text-navy ms-1"><?= htmlspecialchars($wo['work_order_number']) ?></span>
      <span class="badge-status <?= [
        'draft'=>'badge-draft','finalised'=>'badge-sent','quoted'=>'badge-paid','invoiced'=>'badge-converted'
      ][$wo['status']] ?? 'badge-draft' ?>"><?= ucfirst($wo['status']) ?></span>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a href="work-order-new.php?id=<?= (int)$wo['id'] ?>" class="btn-action edit"><i class="fas fa-edit me-1"></i>Edit Work Order</a>
      <button type="button" onclick="window.print()" class="btn-action view"><i class="fas fa-print me-1"></i>Print</button>
      <button type="button" id="btn-download-wo-pdf" class="btn-action pdf"><i class="fas fa-download me-1"></i>Download PDF</button>
      <?php if ($wo['status'] !== 'draft'): ?>
        <a href="quotation-new.php?from_work_order=<?= (int)$wo['id'] ?>" class="btn-admin-secondary"><i class="fas fa-plus me-1"></i>New Quotation</a>
        <a href="quotation-new.php?doc_type=invoice&from_work_order=<?= (int)$wo['id'] ?>" class="btn-admin-primary"><i class="fas fa-plus me-1"></i>New Tax Invoice</a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Formal Work Order Sheet -->
  <div class="doc-paper-wrap">
    <div class="doc-sheet" id="work-order-sheet">

      <!-- Header -->
      <div class="doc-header">
        <div class="doc-brand">
          <div class="doc-logo-box">
            <?php if ($logoExists): ?>
              <img src="../<?= htmlspecialchars(ltrim($company['logo_path'], '/')) ?>" alt="Logo">
            <?php else: ?>
              <span class="doc-logo-fallback">BE</span>
            <?php endif; ?>
          </div>
          <div>
            <h1 class="doc-company-name"><?= htmlspecialchars($company['company_name'] ?? 'Bhagirathi Enterprises') ?></h1>
            <?php if (!empty($company['tagline'])): ?>
              <div class="doc-tagline"><?= htmlspecialchars($company['tagline']) ?></div>
            <?php endif; ?>
            <div class="doc-company-meta">
              <?= htmlspecialchars(trim(($company['address'] ?? '') . ', ' . ($company['city'] ?? '') . ', ' . ($company['state'] ?? '') . ' - ' . ($company['pincode'] ?? ''), ', -')) ?><br>
              <?php if (!empty($company['gstin'])): ?><strong>GSTIN:</strong> <?= htmlspecialchars($company['gstin']) ?> | <?php endif; ?>
              <?php if (!empty($company['pan'])): ?><strong>PAN:</strong> <?= htmlspecialchars($company['pan']) ?> | <?php endif; ?>
              <strong>State:</strong> <?= htmlspecialchars(($company['state_code'] ?? '09') . ' — ' . ($company['state'] ?? 'Uttar Pradesh')) ?><br>
              <?php if (!empty($company['phone'])): ?><strong>Ph:</strong> <?= htmlspecialchars($company['phone']) ?> <?php endif; ?>
              <?php if (!empty($company['email'])): ?>| <strong>Email:</strong> <?= htmlspecialchars($company['email']) ?><?php endif; ?>
            </div>
          </div>
        </div>

        <div class="doc-title-box">
          <div class="doc-title">Work Order</div>
          <table class="doc-meta-table">
            <tr><td>Work Order No:</td><td><?= htmlspecialchars($wo['work_order_number']) ?></td></tr>
            <tr><td>Order Date:</td><td><?= date('d M Y', strtotime($wo['work_order_date'])) ?></td></tr>
            <tr><td>Target Delivery:</td><td><?= $wo['delivery_date'] ? date('d M Y', strtotime($wo['delivery_date'])) : '—' ?></td></tr>
            <?php if (!empty($wo['quotation_number'])): ?>
            <tr><td>Quotation Ref:</td><td><?= htmlspecialchars($wo['quotation_number']) ?></td></tr>
            <?php endif; ?>
            <?php if (!empty($wo['invoice_number'])): ?>
            <tr><td>Invoice Ref:</td><td><?= htmlspecialchars($wo['invoice_number']) ?></td></tr>
            <?php endif; ?>
          </table>
        </div>
      </div>

      <!-- Party & Supply Grid -->
      <div class="doc-party-grid">
        <div class="doc-party-cell">
          <div class="doc-section-label">Client / Party Details</div>
          <div class="fw-bold" style="font-size:14px;color:#0B2239;"><?= htmlspecialchars($wo['business_name'] ?? '—') ?></div>
          <?php if (!empty($wo['contact_person'])): ?>
            <div>Attn: <?= htmlspecialchars($wo['contact_person']) ?></div>
          <?php endif; ?>
          <div class="mt-1">
            <?= htmlspecialchars(trim(($wo['billing_address'] ?? '') . ', ' . ($wo['billing_city'] ?? '') . ', ' . ($wo['billing_state'] ?? '') . ' - ' . ($wo['billing_pincode'] ?? ''), ', -')) ?>
          </div>
          <div class="mt-1">
            <?php if (!empty($wo['client_phone'])): ?><strong>Ph:</strong> <?= htmlspecialchars($wo['client_phone']) ?><?php endif; ?>
            <?php if (!empty($wo['client_email'])): ?> | <strong>Email:</strong> <?= htmlspecialchars($wo['client_email']) ?><?php endif; ?>
          </div>
          <div><strong>Client GSTIN:</strong> <?= !empty($wo['client_gstin']) ? htmlspecialchars($wo['client_gstin']) : 'Unregistered' ?></div>
        </div>

        <div class="doc-party-cell">
          <div class="doc-section-label">Order &amp; Tax Details</div>
          <div><strong>Place of Supply:</strong> <?= htmlspecialchars(($buyerStateCode ? $buyerStateCode . ' — ' : '') . ($wo['place_of_supply'] ?? $wo['billing_state'] ?? '—')) ?></div>
          <div><strong>Tax Regime:</strong> <?= $isInterstate ? 'Inter-State (IGST)' : 'Intra-State (CGST + SGST)' ?></div>
          <div><strong>Status:</strong> <?= ucfirst($wo['status']) ?></div>
          <?php if (!empty($company['msme_number'])): ?>
            <div><strong>MSME / Udyam:</strong> <?= htmlspecialchars($company['msme_number']) ?></div>
          <?php endif; ?>
        </div>
      </div>

      <?php if (!empty($wo['subject'])): ?>
      <div class="doc-subject-bar">
        <strong style="color:#0B2239;">Subject:</strong> <?= htmlspecialchars($wo['subject']) ?>
      </div>
      <?php endif; ?>

      <!-- Work List / Item List Table -->
      <table class="doc-table">
        <thead>
          <tr>
            <th style="width:34px;text-align:center;">#</th>
            <th>Work / Item Description</th>
            <th style="width:76px;text-align:center;">HSN/SAC</th>
            <th style="width:78px;text-align:right;">Qty</th>
            <th style="width:88px;text-align:right;">Piece Rate (₹)</th>
            <th style="width:54px;text-align:right;">Disc%</th>
            <th style="width:90px;text-align:right;">Taxable</th>
            <th style="width:52px;text-align:right;">GST%</th>
            <th style="width:84px;text-align:right;"><?= $isInterstate ? 'IGST' : 'CGST+SGST' ?></th>
            <th style="width:94px;text-align:right;">Total (₹)</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($items): foreach ($items as $idx => $it):
            $gstAmt = $isInterstate ? (float)$it['igst_amount'] : ((float)$it['cgst_amount'] + (float)$it['sgst_amount']);
          ?>
          <tr>
            <td style="text-align:center;"><?= $idx + 1 ?></td>
            <td>
              <div class="fw-semibold" style="color:#0B2239;"><?= htmlspecialchars($it['item_name']) ?></div>
              <?php if (!empty($it['description'])): ?>
                <div class="text-muted" style="font-size:11px;"><?= nl2br(htmlspecialchars($it['description'])) ?></div>
              <?php endif; ?>
            </td>
            <td style="text-align:center;"><?= htmlspecialchars($it['hsn_sac_code'] ?: '—') ?></td>
            <td style="text-align:right;"><?= rtrim(rtrim(number_format((float)$it['qty'], 3), '0'), '.') ?> <?= htmlspecialchars($it['unit']) ?></td>
            <td style="text-align:right;"><?= number_format((float)$it['rate'], 2) ?></td>
            <td style="text-align:right;"><?= number_format((float)$it['discount_percent'], 2) ?>%</td>
            <td style="text-align:right;"><?= number_format((float)$it['taxable_amount'], 2) ?></td>
            <td style="text-align:right;"><?= rtrim(rtrim(number_format((float)$it['gst_rate'], 2), '0'), '.') ?>%</td>
            <td style="text-align:right;"><?= number_format($gstAmt, 2) ?></td>
            <td style="text-align:right;font-weight:600;"><?= number_format((float)$it['total_amount'], 2) ?></td>
          </tr>
          <?php endforeach; else: ?>
          <tr><td colspan="10" class="text-center text-muted py-4">No work items recorded.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>

      <!-- Summary & Totals -->
      <div class="doc-summary-grid">
        <div class="doc-summary-left">
          <div class="doc-section-label">Amount Chargeable (In Words)</div>
          <div class="doc-words-box">
            <strong><?= htmlspecialchars($wo['amount_in_words'] ?: 'Rupees Zero Only') ?></strong>
          </div>
          <?php if (!empty($wo['notes'])): ?>
            <div class="doc-section-label mt-2">Order Specifications / Notes</div>
            <div style="font-size:11.5px;color:#475569;"><?= nl2br(htmlspecialchars($wo['notes'])) ?></div>
          <?php endif; ?>
        </div>

        <div class="doc-summary-right">
          <div class="doc-tot-row"><span>Subtotal</span><span><?= format_currency((float)$wo['subtotal']) ?></span></div>
          <div class="doc-tot-row"><span>Total Discount</span><span>- <?= format_currency((float)$wo['total_discount']) ?></span></div>
          <div class="doc-tot-row"><strong>Taxable Value</strong><strong><?= format_currency((float)$wo['taxable_value']) ?></strong></div>
          <?php if ($isInterstate): ?>
            <div class="doc-tot-row"><span>IGST</span><span><?= format_currency((float)$wo['igst_amount']) ?></span></div>
          <?php else: ?>
            <div class="doc-tot-row"><span>CGST</span><span><?= format_currency((float)$wo['cgst_amount']) ?></span></div>
            <div class="doc-tot-row"><span>SGST</span><span><?= format_currency((float)$wo['sgst_amount']) ?></span></div>
          <?php endif; ?>
          <div class="doc-tot-row">
            <span>Round Off</span>
            <span><?= ((float)$wo['round_off'] >= 0 ? '+' : '') . format_currency((float)$wo['round_off']) ?></span>
          </div>
          <div class="doc-tot-row grand">
            <span>Grand Total</span>
            <span><?= format_currency((float)$wo['grand_total']) ?></span>
          </div>
        </div>
      </div>

      <!-- Terms & Bank Details -->
      <div class="doc-terms-bank">
        <div>
          <div class="doc-section-label">Terms &amp; Conditions</div>
          <div><?= nl2br(htmlspecialchars($wo['terms_conditions'] ?: ($company['terms_conditions'] ?? '1. Work to be executed as per approved specifications.'))) ?></div>
        </div>
        <div>
          <div class="doc-section-label">Official Bank Details</div>
          <?php if (!empty($company['bank_name'])): ?>
            <div><strong>Bank:</strong> <?= htmlspecialchars($company['bank_name']) ?></div>
            <div><strong>A/C No:</strong> <?= htmlspecialchars($company['account_number'] ?? '—') ?></div>
            <div><strong>IFSC:</strong> <?= htmlspecialchars($company['ifsc'] ?? '—') ?></div>
            <div><strong>Branch:</strong> <?= htmlspecialchars($company['branch'] ?? '—') ?></div>
            <?php if (!empty($company['upi_id'])): ?>
              <div><strong>UPI ID:</strong> <?= htmlspecialchars($company['upi_id']) ?></div>
            <?php endif; ?>
          <?php else: ?>
            <div class="text-muted">Update bank details in Company Profile.</div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Signatory -->
      <div class="doc-signatory-bar">
        <div class="doc-sign-box">
          <div class="doc-sign-space"></div>
          <div class="doc-sign-line">Client / Party Acceptance</div>
        </div>
        <div class="doc-sign-box">
          <div class="doc-sign-space">
            <?php if ($stampExists): ?>
              <img src="../<?= htmlspecialchars(ltrim($company['stamp_path'], '/')) ?>" alt="Stamp">
            <?php endif; ?>
            <?php if ($sigExists): ?>
              <img src="../<?= htmlspecialchars(ltrim($company['signature_path'], '/')) ?>" alt="Signature">
            <?php endif; ?>
          </div>
          <div class="doc-sign-line">For <?= htmlspecialchars($company['company_name'] ?? 'Bhagirathi Enterprises') ?><br><span style="font-weight:400;font-size:10px;color:#64748b;">Authorised Signatory</span></div>
        </div>
      </div>

      <div class="doc-footer-note">
        This is a computer-generated Work Order from <?= htmlspecialchars($company['company_name'] ?? 'Bhagirathi Enterprises') ?>.
      </div>
    </div>

    <!-- Fulfillment & Linked Documents Ledger (Screen Only) -->
    <div class="mx-auto mt-4 no-print" style="max-width:820px;">
      <div class="admin-card mb-3">
        <div class="admin-card-header d-flex justify-content-between align-items-center">
          <h6 class="mb-0"><i class="fas fa-balance-scale me-1"></i> Quantity Fulfillment Ledger</h6>
          <span style="font-size:.82rem;" class="text-muted">
            Ordered: <strong><?= rtrim(rtrim(number_format($ledger['totals']['ordered'], 2), '0'), '.') ?></strong> |
            Quoted: <strong><?= rtrim(rtrim(number_format($ledger['totals']['quoted'], 2), '0'), '.') ?></strong> |
            Invoiced: <strong class="text-teal"><?= rtrim(rtrim(number_format($ledger['totals']['invoiced'], 2), '0'), '.') ?></strong> |
            Remaining: <strong class="text-danger"><?= rtrim(rtrim(number_format($ledger['totals']['remaining_uninvoiced'], 2), '0'), '.') ?></strong>
          </span>
        </div>
        <div class="admin-card-body p-0">
          <div class="table-responsive">
            <table class="admin-table w-100">
              <thead><tr>
                <th>Item</th><th class="text-end">Ordered</th><th class="text-end">Quoted</th><th class="text-end">Unquoted Rem.</th><th class="text-end">Invoiced</th><th class="text-end">Pending Inv.</th>
              </tr></thead>
              <tbody>
                <?php foreach ($ledger['items'] as $li): ?>
                <tr>
                  <td class="fw-semibold"><?= htmlspecialchars($li['item_name']) ?></td>
                  <td class="text-end"><?= rtrim(rtrim(number_format($li['ordered_qty'], 2), '0'), '.') ?> <?= htmlspecialchars($li['unit']) ?></td>
                  <td class="text-end"><?= rtrim(rtrim(number_format($li['quoted_qty'], 2), '0'), '.') ?></td>
                  <td class="text-end"><?= rtrim(rtrim(number_format($li['remaining_unquoted'], 2), '0'), '.') ?></td>
                  <td class="text-end text-teal fw-semibold"><?= rtrim(rtrim(number_format($li['invoiced_qty'], 2), '0'), '.') ?></td>
                  <td class="text-end <?= $li['remaining_uninvoiced']>0?'text-danger fw-semibold':'' ?>"><?= rtrim(rtrim(number_format($li['remaining_uninvoiced'], 2), '0'), '.') ?></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="row g-3">
        <div class="col-md-6">
          <div class="admin-card h-100">
            <div class="admin-card-header d-flex justify-content-between align-items-center">
              <h6 class="mb-0"><i class="fas fa-file-alt me-1"></i> Linked Quotations (<?= count($ledger['quotations']) ?>)</h6>
              <?php if ($wo['status'] !== 'draft'): ?>
                <a href="quotation-new.php?from_work_order=<?= (int)$wo['id'] ?>" class="btn-action edit"><i class="fas fa-plus me-1"></i>New</a>
              <?php endif; ?>
            </div>
            <div class="admin-card-body">
              <?php if ($ledger['quotations']): foreach ($ledger['quotations'] as $lq): ?>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                  <div>
                    <a href="quotation-view.php?id=<?= (int)$lq['id'] ?>" class="fw-semibold text-teal"><?= htmlspecialchars($lq['quotation_number']) ?></a>
                    <div class="text-muted" style="font-size:.78rem;"><?= date('d M Y', strtotime($lq['quotation_date'])) ?> • <?= ucfirst($lq['status']) ?></div>
                  </div>
                  <strong><?= format_currency((float)$lq['grand_total']) ?></strong>
                </div>
              <?php endforeach; else: ?>
                <div class="text-muted" style="font-size:.85rem;">No quotations created yet.</div>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <div class="col-md-6">
          <div class="admin-card h-100">
            <div class="admin-card-header d-flex justify-content-between align-items-center">
              <h6 class="mb-0"><i class="fas fa-file-invoice-dollar me-1"></i> Linked Tax Invoices (<?= count($ledger['invoices']) ?>)</h6>
              <?php if ($wo['status'] !== 'draft'): ?>
                <a href="quotation-new.php?doc_type=invoice&from_work_order=<?= (int)$wo['id'] ?>" class="btn-action pdf"><i class="fas fa-plus me-1"></i>New</a>
              <?php endif; ?>
            </div>
            <div class="admin-card-body">
              <?php if ($ledger['invoices']): foreach ($ledger['invoices'] as $li): ?>
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                  <div>
                    <a href="invoice-view.php?id=<?= (int)$li['id'] ?>" class="fw-semibold text-navy"><?= htmlspecialchars($li['invoice_number']) ?></a>
                    <div class="text-muted" style="font-size:.78rem;"><?= date('d M Y', strtotime($li['invoice_date'])) ?> • <?= ucfirst($li['payment_status']) ?></div>
                  </div>
                  <strong><?= format_currency((float)$li['grand_total']) ?></strong>
                </div>
              <?php endforeach; else: ?>
                <div class="text-muted" style="font-size:.85rem;">No tax invoices created yet.</div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
document.getElementById('sidebarToggle')?.addEventListener('click', () => {
  document.querySelector('.admin-sidebar')?.classList.toggle('open');
});

document.getElementById('btn-download-wo-pdf')?.addEventListener('click', () => {
  const sheet = document.getElementById('work-order-sheet');
  if (!sheet || !window.html2pdf) { window.print(); return; }
  html2pdf().set({
    margin:      [6, 6, 6, 6],
    filename:    <?= json_encode($safeFilename . '.pdf') ?>,
    image:       { type: 'jpeg', quality: 0.98 },
    html2canvas: { scale: 2, useCORS: true, scrollX: 0, scrollY: 0, backgroundColor: '#ffffff' },
    jsPDF:       { unit: 'mm', format: 'a4', orientation: 'portrait' }
  }).from(sheet).save();
});
</script>
</body>
</html>
