<?php
require_once 'auth.php';
$pdo     = get_pdo();
$company = get_company_settings($pdo);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    $_SESSION['flash'] = 'Invalid quotation ID.';
    redirect(BASE_URL . '/admin/quotations.php');
}

$stmt = $pdo->prepare("
    SELECT q.*,
           c.business_name, c.contact_person, c.phone AS client_phone, c.email AS client_email,
           c.billing_address, c.billing_city, c.billing_state, c.billing_state_code, c.billing_pincode,
           c.gstin AS client_gstin,
           w.work_order_number
    FROM quotations q
    LEFT JOIN clients c ON q.client_id = c.id
    LEFT JOIN work_orders w ON q.work_order_id = w.id
    WHERE q.id = ?
");
$stmt->execute([$id]);
$q = $stmt->fetch();

if (!$q) {
    $_SESSION['flash'] = 'Quotation not found.';
    redirect(BASE_URL . '/admin/quotations.php');
}

$itemsStmt = $pdo->prepare("SELECT * FROM quotation_items WHERE quotation_id = ? ORDER BY sort_order ASC, id ASC");
$itemsStmt->execute([$id]);
$items = $itemsStmt->fetchAll();

$sellerStateCode = trim((string)($company['state_code'] ?? '09'));
$buyerStateCode  = trim((string)($q['place_of_supply_state_code'] ?? $q['billing_state_code'] ?? $sellerStateCode));
$isInterstate    = ($buyerStateCode !== '' && $buyerStateCode !== $sellerStateCode);

$logoExists = !empty($company['logo_path']) && file_exists(__DIR__ . '/../' . ltrim($company['logo_path'], '/'));
$sigExists  = !empty($company['signature_path']) && file_exists(__DIR__ . '/../' . ltrim($company['signature_path'], '/'));
$stampExists = !empty($company['stamp_path']) && file_exists(__DIR__ . '/../' . ltrim($company['stamp_path'], '/'));

$safeFilename = preg_replace('/[\/\\\\]+/', '-', $q['quotation_number']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Quotation <?= htmlspecialchars($q['quotation_number']) ?> | Bhagirathi Enterprises</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="assets/css/admin.css" rel="stylesheet">
<style>
.qtn-toolbar {
  background: #fff;
  border-bottom: 1px solid #e2e8f0;
  padding: 12px 24px;
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
}
.qtn-paper-wrap {
  padding: 24px 16px 48px;
}
.qtn-sheet {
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
.qtn-header {
  background: linear-gradient(135deg, #0B2239 0%, #103254 100%);
  color: #ffffff;
  padding: 24px 28px;
  border-bottom: 4px solid #D4AF37;
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 20px;
}
.qtn-brand {
  display: flex;
  align-items: flex-start;
  gap: 14px;
}
.qtn-logo-box {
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
.qtn-logo-box img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  background: #fff;
  padding: 4px;
}
.qtn-logo-fallback {
  font-family: 'Playfair Display', Georgia, serif;
  font-weight: 700;
  font-size: 22px;
  color: #D4AF37;
}
.qtn-company-name {
  font-family: 'Playfair Display', Georgia, serif;
  font-size: 22px;
  font-weight: 700;
  margin: 0 0 2px;
  letter-spacing: 0.3px;
}
.qtn-tagline {
  font-size: 11px;
  color: #cbd5e1;
  margin-bottom: 6px;
}
.qtn-company-meta {
  font-size: 11px;
  color: #e2e8f0;
  line-height: 1.5;
}
.qtn-doc-title-box {
  text-align: right;
  min-width: 210px;
}
.qtn-doc-title {
  font-size: 22px;
  font-weight: 800;
  letter-spacing: 1.5px;
  color: #D4AF37;
  text-transform: uppercase;
  margin-bottom: 6px;
}
.qtn-meta-table {
  width: 100%;
  font-size: 11.5px;
  color: #f8fafc;
}
.qtn-meta-table td {
  padding: 2px 0;
}
.qtn-meta-table td:first-child {
  color: #94a3b8;
  padding-right: 10px;
}
.qtn-meta-table td:last-child {
  font-weight: 600;
  text-align: right;
}
.qtn-party-grid {
  display: grid;
  grid-template-columns: 1.25fr 1fr;
  border-bottom: 1px solid #e2e8f0;
}
.qtn-party-cell {
  padding: 16px 24px;
}
.qtn-party-cell:first-child {
  border-right: 1px solid #e2e8f0;
  background: #f8fafc;
}
.qtn-section-label {
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: #0D8A72;
  margin-bottom: 6px;
}
.qtn-subject-bar {
  padding: 10px 24px;
  background: #FAF9F6;
  border-bottom: 1px solid #e2e8f0;
  font-size: 12px;
}
.qtn-table {
  width: 100%;
  border-collapse: collapse;
}
.qtn-table thead th {
  background: #0B2239;
  color: #ffffff;
  font-size: 10.5px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  padding: 9px 8px;
  border: 1px solid #0B2239;
}
.qtn-table tbody td {
  padding: 9px 8px;
  border-bottom: 1px solid #e2e8f0;
  border-right: 1px solid #f1f5f9;
  vertical-align: top;
  font-size: 12px;
}
.qtn-table tbody tr:nth-child(even) {
  background: #fcfcfd;
}
.qtn-summary-grid {
  display: grid;
  grid-template-columns: 1.2fr 1fr;
  border-top: 2px solid #0B2239;
}
.qtn-summary-left {
  padding: 16px 24px;
  border-right: 1px solid #e2e8f0;
}
.qtn-summary-right {
  padding: 14px 24px;
  background: #f8fafc;
}
.qtn-words-box {
  background: rgba(13, 138, 114, 0.06);
  border: 1px dashed rgba(13, 138, 114, 0.4);
  border-radius: 4px;
  padding: 8px 12px;
  font-size: 11.5px;
  color: #0B2239;
  margin-bottom: 12px;
}
.qtn-tot-row {
  display: flex;
  justify-content: space-between;
  padding: 4px 0;
  font-size: 12px;
  border-bottom: 1px solid #e2e8f0;
}
.qtn-tot-row.grand {
  border-bottom: none;
  border-top: 2px solid #0B2239;
  margin-top: 6px;
  padding-top: 8px;
  font-size: 15px;
  font-weight: 700;
  color: #0B2239;
}
.qtn-tot-row.grand span:last-child {
  color: #0D8A72;
}
.qtn-terms-bank {
  display: grid;
  grid-template-columns: 1fr 1fr;
  border-top: 1px solid #e2e8f0;
  padding: 14px 24px;
  gap: 20px;
  font-size: 11px;
  color: #475569;
}
.qtn-signatory-bar {
  display: flex;
  justify-content: space-between;
  align-items: flex-end;
  padding: 18px 24px 22px;
  border-top: 1px solid #e2e8f0;
}
.qtn-sign-box {
  width: 220px;
  text-align: center;
}
.qtn-sign-space {
  height: 54px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}
.qtn-sign-space img {
  max-height: 48px;
  max-width: 110px;
  object-fit: contain;
}
.qtn-sign-line {
  border-top: 1px solid #0B2239;
  padding-top: 4px;
  font-size: 11.5px;
  font-weight: 600;
  color: #0B2239;
}
.qtn-footer-note {
  background: #f1f5f9;
  text-align: center;
  padding: 8px 16px;
  font-size: 10.5px;
  color: #64748b;
  border-top: 1px solid #e2e8f0;
}

@media print {
  body { background: #fff !important; }
  .admin-sidebar, .admin-sidebar-overlay, .qtn-toolbar { display: none !important; }
  .admin-main { margin-left: 0 !important; padding: 0 !important; width: 100% !important; }
  .qtn-paper-wrap { padding: 0 !important; }
  .qtn-sheet { box-shadow: none !important; border: none !important; max-width: 100% !important; }
}
</style>
</head>
<body>
<div class="admin-wrapper">
<?php include 'partials/sidebar.php'; ?>
<div class="admin-main">

  <!-- Action Toolbar -->
  <div class="qtn-toolbar">
    <div class="d-flex align-items-center gap-2">
      <button class="btn-action view d-lg-none" id="sidebarToggle"><i class="fas fa-bars"></i></button>
      <a href="quotations.php" class="btn-admin-secondary"><i class="fas fa-arrow-left me-1"></i>Back</a>
      <span class="fw-semibold text-navy ms-1"><?= htmlspecialchars($q['quotation_number']) ?></span>
      <span class="badge-status <?= [
        'draft'=>'badge-draft','sent'=>'badge-sent','accepted'=>'badge-paid',
        'rejected'=>'badge-unpaid','converted'=>'badge-converted'
      ][$q['status']] ?? 'badge-draft' ?>"><?= ucfirst($q['status']) ?></span>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a href="quotation-new.php?id=<?= (int)$q['id'] ?>" class="btn-action edit"><i class="fas fa-edit me-1"></i>Edit Quotation</a>
      <button type="button" onclick="window.print()" class="btn-action view"><i class="fas fa-print me-1"></i>Print</button>
      <button type="button" id="btn-download-qtn-pdf" class="btn-action pdf"><i class="fas fa-download me-1"></i>Download PDF</button>
      <?php if (!$q['converted_to_invoice_id']): ?>
      <a href="quotation-new.php?from_quotation=<?= (int)$q['id'] ?>" class="btn-admin-primary"><i class="fas fa-file-invoice-dollar me-1"></i>Convert to Tax Invoice</a>
      <?php else: ?>
      <a href="quotation-new.php?inv_id=<?= (int)$q['converted_to_invoice_id'] ?>" class="btn-admin-primary"><i class="fas fa-external-link-alt me-1"></i>View Invoice</a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Formal Quotation Sheet -->
  <div class="qtn-paper-wrap">
    <div class="qtn-sheet" id="quotation-sheet">

      <!-- Header -->
      <div class="qtn-header">
        <div class="qtn-brand">
          <div class="qtn-logo-box">
            <?php if ($logoExists): ?>
              <img src="../<?= htmlspecialchars(ltrim($company['logo_path'], '/')) ?>" alt="Logo">
            <?php else: ?>
              <span class="qtn-logo-fallback">BE</span>
            <?php endif; ?>
          </div>
          <div>
            <h1 class="qtn-company-name"><?= htmlspecialchars($company['company_name'] ?? 'Bhagirathi Enterprises') ?></h1>
            <?php if (!empty($company['tagline'])): ?>
              <div class="qtn-tagline"><?= htmlspecialchars($company['tagline']) ?></div>
            <?php endif; ?>
            <div class="qtn-company-meta">
              <?= htmlspecialchars(trim(($company['address'] ?? '') . ', ' . ($company['city'] ?? '') . ', ' . ($company['state'] ?? '') . ' - ' . ($company['pincode'] ?? ''), ', -')) ?><br>
              <?php if (!empty($company['gstin'])): ?><strong>GSTIN:</strong> <?= htmlspecialchars($company['gstin']) ?> | <?php endif; ?>
              <?php if (!empty($company['pan'])): ?><strong>PAN:</strong> <?= htmlspecialchars($company['pan']) ?> | <?php endif; ?>
              <strong>State:</strong> <?= htmlspecialchars(($company['state_code'] ?? '09') . ' — ' . ($company['state'] ?? 'Uttar Pradesh')) ?><br>
              <?php if (!empty($company['phone'])): ?><strong>Ph:</strong> <?= htmlspecialchars($company['phone']) ?> <?php endif; ?>
              <?php if (!empty($company['email'])): ?>| <strong>Email:</strong> <?= htmlspecialchars($company['email']) ?><?php endif; ?>
            </div>
          </div>
        </div>

        <div class="qtn-doc-title-box">
          <div class="qtn-doc-title">Quotation</div>
          <table class="qtn-meta-table">
            <tr><td>Quotation No:</td><td><?= htmlspecialchars($q['quotation_number']) ?></td></tr>
            <tr><td>Date:</td><td><?= date('d M Y', strtotime($q['quotation_date'])) ?></td></tr>
            <tr><td>Valid Until:</td><td><?= $q['valid_until'] ? date('d M Y', strtotime($q['valid_until'])) : '—' ?></td></tr>
            <?php if (!empty($q['work_order_number'])): ?>
            <tr><td>Work Order:</td><td><?= htmlspecialchars($q['work_order_number']) ?></td></tr>
            <?php endif; ?>
          </table>
        </div>
      </div>

      <!-- Party & Supply Grid -->
      <div class="qtn-party-grid">
        <div class="qtn-party-cell">
          <div class="qtn-section-label">Quotation For (Bill To)</div>
          <div class="fw-bold" style="font-size:14px;color:#0B2239;"><?= htmlspecialchars($q['business_name'] ?? '—') ?></div>
          <?php if (!empty($q['contact_person'])): ?>
            <div>Attn: <?= htmlspecialchars($q['contact_person']) ?></div>
          <?php endif; ?>
          <div class="mt-1">
            <?= htmlspecialchars(trim(($q['billing_address'] ?? '') . ', ' . ($q['billing_city'] ?? '') . ', ' . ($q['billing_state'] ?? '') . ' - ' . ($q['billing_pincode'] ?? ''), ', -')) ?>
          </div>
          <div class="mt-1">
            <?php if (!empty($q['client_phone'])): ?><strong>Ph:</strong> <?= htmlspecialchars($q['client_phone']) ?><?php endif; ?>
            <?php if (!empty($q['client_email'])): ?> | <strong>Email:</strong> <?= htmlspecialchars($q['client_email']) ?><?php endif; ?>
          </div>
          <div><strong>Client GSTIN:</strong> <?= !empty($q['client_gstin']) ? htmlspecialchars($q['client_gstin']) : 'Unregistered' ?></div>
        </div>

        <div class="qtn-party-cell">
          <div class="qtn-section-label">Supply &amp; Tax Details</div>
          <div><strong>Place of Supply:</strong> <?= htmlspecialchars(($buyerStateCode ? $buyerStateCode . ' — ' : '') . ($q['place_of_supply'] ?? $q['billing_state'] ?? '—')) ?></div>
          <div><strong>Tax Regime:</strong> <?= $isInterstate ? 'Inter-State (IGST)' : 'Intra-State (CGST + SGST)' ?></div>
          <div><strong>Currency:</strong> INR (₹)</div>
          <?php if (!empty($company['msme_number'])): ?>
            <div><strong>MSME / Udyam:</strong> <?= htmlspecialchars($company['msme_number']) ?></div>
          <?php endif; ?>
        </div>
      </div>

      <?php if (!empty($q['subject'])): ?>
      <div class="qtn-subject-bar">
        <strong style="color:#0B2239;">Subject:</strong> <?= htmlspecialchars($q['subject']) ?>
      </div>
      <?php endif; ?>

      <!-- Line Items Table -->
      <table class="qtn-table">
        <thead>
          <tr>
            <th style="width:34px;text-align:center;">#</th>
            <th>Item &amp; Description</th>
            <th style="width:76px;text-align:center;">HSN/SAC</th>
            <th style="width:78px;text-align:right;">Qty</th>
            <th style="width:88px;text-align:right;">Rate (₹)</th>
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
          <tr><td colspan="10" class="text-center text-muted py-4">No line items recorded.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>

      <!-- Summary & Totals -->
      <div class="qtn-summary-grid">
        <div class="qtn-summary-left">
          <div class="qtn-section-label">Amount Chargeable (In Words)</div>
          <div class="qtn-words-box">
            <strong><?= htmlspecialchars($q['amount_in_words'] ?: 'Rupees Zero Only') ?></strong>
          </div>
          <?php if (!empty($q['notes'])): ?>
            <div class="qtn-section-label mt-2">Notes</div>
            <div style="font-size:11.5px;color:#475569;"><?= nl2br(htmlspecialchars($q['notes'])) ?></div>
          <?php endif; ?>
        </div>

        <div class="qtn-summary-right">
          <div class="qtn-tot-row"><span>Subtotal</span><span><?= format_currency((float)$q['subtotal']) ?></span></div>
          <div class="qtn-tot-row"><span>Total Discount</span><span>- <?= format_currency((float)$q['total_discount']) ?></span></div>
          <div class="qtn-tot-row"><strong>Taxable Value</strong><strong><?= format_currency((float)$q['taxable_value']) ?></strong></div>
          <?php if ($isInterstate): ?>
            <div class="qtn-tot-row"><span>IGST</span><span><?= format_currency((float)$q['igst_amount']) ?></span></div>
          <?php else: ?>
            <div class="qtn-tot-row"><span>CGST</span><span><?= format_currency((float)$q['cgst_amount']) ?></span></div>
            <div class="qtn-tot-row"><span>SGST</span><span><?= format_currency((float)$q['sgst_amount']) ?></span></div>
          <?php endif; ?>
          <div class="qtn-tot-row">
            <span>Round Off</span>
            <span><?= ((float)$q['round_off'] >= 0 ? '+' : '') . format_currency((float)$q['round_off']) ?></span>
          </div>
          <div class="qtn-tot-row grand">
            <span>Grand Total</span>
            <span><?= format_currency((float)$q['grand_total']) ?></span>
          </div>
        </div>
      </div>

      <!-- Terms & Bank Details -->
      <div class="qtn-terms-bank">
        <div>
          <div class="qtn-section-label">Terms &amp; Conditions</div>
          <div><?= nl2br(htmlspecialchars($q['terms_conditions'] ?: ($company['terms_conditions'] ?? '1. Validity as mentioned above.'))) ?></div>
        </div>
        <div>
          <div class="qtn-section-label">Official Bank Details</div>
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
      <div class="qtn-signatory-bar">
        <div class="qtn-sign-box">
          <div class="qtn-sign-space"></div>
          <div class="qtn-sign-line">Customer Acceptance / Seal</div>
        </div>
        <div class="qtn-sign-box">
          <div class="qtn-sign-space">
            <?php if ($stampExists): ?>
              <img src="../<?= htmlspecialchars(ltrim($company['stamp_path'], '/')) ?>" alt="Stamp">
            <?php endif; ?>
            <?php if ($sigExists): ?>
              <img src="../<?= htmlspecialchars(ltrim($company['signature_path'], '/')) ?>" alt="Signature">
            <?php endif; ?>
          </div>
          <div class="qtn-sign-line">For <?= htmlspecialchars($company['company_name'] ?? 'Bhagirathi Enterprises') ?><br><span style="font-weight:400;font-size:10px;color:#64748b;">Authorised Signatory</span></div>
        </div>
      </div>

      <div class="qtn-footer-note">
        This is a computer-generated Quotation from <?= htmlspecialchars($company['company_name'] ?? 'Bhagirathi Enterprises') ?>.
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

document.getElementById('btn-download-qtn-pdf')?.addEventListener('click', () => {
  const sheet = document.getElementById('quotation-sheet');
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
