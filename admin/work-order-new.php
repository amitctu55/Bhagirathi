<?php
require_once 'auth.php';
$pdo     = get_pdo();
$company = get_company_settings($pdo);

$editId = (int)($_GET['id'] ?? 0);

// ── State codes ───────────────────────────────────────────────
$stateCodes = [
    '01'=>'Jammu & Kashmir','02'=>'Himachal Pradesh','03'=>'Punjab','04'=>'Chandigarh',
    '05'=>'Uttarakhand','06'=>'Haryana','07'=>'Delhi','08'=>'Rajasthan','09'=>'Uttar Pradesh',
    '10'=>'Bihar','11'=>'Sikkim','12'=>'Arunachal Pradesh','13'=>'Nagaland','14'=>'Manipur',
    '15'=>'Mizoram','16'=>'Tripura','17'=>'Meghalaya','18'=>'Assam','19'=>'West Bengal',
    '20'=>'Jharkhand','21'=>'Odisha','22'=>'Chhattisgarh','23'=>'Madhya Pradesh',
    '24'=>'Gujarat','26'=>'Daman & Diu','27'=>'Maharashtra','28'=>'Andhra Pradesh',
    '29'=>'Karnataka','30'=>'Goa','31'=>'Lakshadweep','32'=>'Kerala','33'=>'Tamil Nadu',
    '34'=>'Puducherry','35'=>'Andaman & Nicobar','36'=>'Telangana',
    '37'=>'Andhra Pradesh (New)','38'=>'Ladakh'
];

// ── POST: Save or Finalise Work Order ─────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $editId     = (int)($_POST['edit_id'] ?? 0);
    $clientMode = sanitize_input($_POST['client_mode'] ?? 'existing');
    $clientId   = (int)($_POST['client_id'] ?? 0);
    $subject    = sanitize_input($_POST['subject'] ?? '');
    $posCode    = sanitize_input($_POST['place_of_supply_state_code'] ?? ($company['state_code'] ?? '05'));
    $pos        = sanitize_input($_POST['place_of_supply'] ?? ($stateCodes[$posCode] ?? 'Uttarakhand'));
    $notes      = sanitize_input($_POST['notes'] ?? '');
    $terms      = sanitize_input($_POST['terms_conditions'] ?? '');
    $saveStatus = sanitize_input($_POST['save_status'] ?? 'draft');
    if (!in_array($saveStatus, ['draft', 'finalised'], true)) {
        $saveStatus = 'draft';
    }

    $existingStatus = null;
    $existingFinalisedAt = null;
    if ($editId > 0) {
        $chk = $pdo->prepare("SELECT status, finalised_at FROM work_orders WHERE id=?");
        $chk->execute([$editId]);
        $existing = $chk->fetch();
        if ($existing) {
            $existingStatus = $existing['status'];
            $existingFinalisedAt = $existing['finalised_at'];
        }
    }

    // Inline quick client creation if requested
    if ($clientMode === 'new') {
        $newBiz   = sanitize_input($_POST['new_business_name'] ?? '');
        $newPhone = sanitize_input($_POST['new_phone'] ?? '');
        $newEmail = sanitize_input($_POST['new_email'] ?? '');
        $newAddr  = sanitize_input($_POST['new_billing_address'] ?? '');
        $newCity  = sanitize_input($_POST['new_billing_city'] ?? '');
        $newGstin = strtoupper(sanitize_input($_POST['new_gstin'] ?? ''));
        $newState = $stateCodes[$posCode] ?? 'Uttarakhand';

        if ($newBiz !== '' && $newPhone !== '') {
            $pdo->prepare("INSERT INTO clients (business_name,phone,email,billing_address,billing_city,billing_state,billing_state_code,gstin,status,created_at,updated_at)
                           VALUES (?,?,?,?,?,?,?,?,'active',NOW(),NOW())")
                ->execute([$newBiz, $newPhone, $newEmail, $newAddr, $newCity, $newState, $posCode, $newGstin ?: null]);
            $clientId = (int)$pdo->lastInsertId();
        }
    }

    if ($clientId <= 0) {
        $_SESSION['flash_error'] = 'Please select an existing client or enter new client details (Business Name & Phone).';
        redirect(BASE_URL . '/admin/work-order-new.php' . ($editId ? '?id=' . $editId : ''));
    }

    // Parse & validate line items (1-1 piece rate) strictly on server
    $items = [];
    $sellerState = $company['state_code'] ?? '05';
    $isIgst      = $posCode !== $sellerState;
    if (!empty($_POST['items'])) {
        foreach ($_POST['items'] as $row) {
            if (empty($row['name'])) continue;
            $qty     = max(0.0, (float)($row['qty']      ?? 1));
            $rate    = max(0.0, (float)($row['rate']     ?? 0));
            $discP   = min(100.0, max(0.0, (float)($row['discount'] ?? 0)));
            $gstR    = max(0.0, (float)($row['gst_rate'] ?? 18));
            $gross   = $qty * $rate;
            $discA   = $gross * ($discP / 100);
            $taxable = $gross - $discA;
            $items[] = [
                'name'     => sanitize_input($row['name']),
                'desc'     => sanitize_input($row['desc'] ?? ''),
                'hsn'      => sanitize_input($row['hsn']  ?? ''),
                'unit'     => sanitize_input($row['unit'] ?? 'Nos'),
                'qty'      => $qty,
                'rate'     => $rate,
                'discount' => $discP,
                'taxable'  => $taxable,
                'gst_rate' => $gstR,
                'cgst'     => $isIgst ? 0 : ($taxable * $gstR / 100 / 2),
                'sgst'     => $isIgst ? 0 : ($taxable * $gstR / 100 / 2),
                'igst'     => $isIgst ? ($taxable * $gstR / 100) : 0,
                'total'    => $taxable + ($taxable * $gstR / 100),
            ];
        }
    }

    // Always recompute totals on the server (never trust client-submitted totals)
    $srvTot = compute_server_doc_totals($items);
    $sub   = $srvTot['sub'];
    $disc  = $srvTot['disc'];
    $tax   = $srvTot['tax'];
    $cgst  = $srvTot['cgst'];
    $sgst  = $srvTot['sgst'];
    $igst  = $srvTot['igst'];
    $round = $srvTot['round'];
    $grand = $srvTot['grand'];
    $words = $srvTot['words'];

    $date         = sanitize_input($_POST['doc_date'] ?? date('Y-m-d'));
    $deliveryDate = sanitize_input($_POST['delivery_date'] ?? '') ?: null;
    $finalStatus  = $saveStatus;
    if ($editId && in_array($existingStatus, ['quoted', 'invoiced'], true) && $saveStatus === 'finalised') {
        $finalStatus = $existingStatus;
    }
    $finalisedAt  = $existingFinalisedAt ?: (($finalStatus !== 'draft') ? date('Y-m-d H:i:s') : null);

    if ($editId) {
        $pdo->prepare("UPDATE work_orders SET client_id=?,work_order_date=?,delivery_date=?,subject=?,place_of_supply=?,place_of_supply_state_code=?,subtotal=?,total_discount=?,taxable_value=?,cgst_amount=?,sgst_amount=?,igst_amount=?,round_off=?,grand_total=?,amount_in_words=?,notes=?,terms_conditions=?,status=?,finalised_at=?,updated_at=NOW() WHERE id=?")
            ->execute([$clientId,$date,$deliveryDate,$subject,$pos,$posCode,$sub,$disc,$tax,$cgst,$sgst,$igst,$round,$grand,$words,$notes,$terms,$finalStatus,$finalisedAt,$editId]);
        $pdo->prepare("DELETE FROM work_order_items WHERE work_order_id=?")->execute([$editId]);
        $woId = $editId;
    } else {
        $woNo = generate_work_order_number($pdo);
        $pdo->prepare("INSERT INTO work_orders (work_order_number,client_id,work_order_date,delivery_date,subject,place_of_supply,place_of_supply_state_code,subtotal,total_discount,taxable_value,cgst_amount,sgst_amount,igst_amount,round_off,grand_total,amount_in_words,notes,terms_conditions,status,finalised_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())")
            ->execute([$woNo,$clientId,$date,$deliveryDate,$subject,$pos,$posCode,$sub,$disc,$tax,$cgst,$sgst,$igst,$round,$grand,$words,$notes,$terms,$saveStatus,$finalisedAt]);
        $woId = $pdo->lastInsertId();
    }

    $si = $pdo->prepare("INSERT INTO work_order_items (work_order_id,item_name,description,hsn_sac_code,unit,qty,rate,discount_percent,taxable_amount,gst_rate,cgst_amount,sgst_amount,igst_amount,total_amount,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    foreach ($items as $i => $it) {
        $si->execute([$woId,$it['name'],$it['desc'],$it['hsn'],$it['unit'],$it['qty'],$it['rate'],$it['discount'],$it['taxable'],$it['gst_rate'],$it['cgst'],$it['sgst'],$it['igst'],$it['total'],$i+1]);
    }
    sync_work_order_fulfillment($pdo, (int)$woId);

    $_SESSION['flash'] = $saveStatus === 'finalised'
        ? 'Work Order finalised and 1-1 piece rates locked!'
        : 'Work Order saved as Draft.';
    redirect(BASE_URL . '/admin/work-orders.php');
}

// ── Load existing Work Order ──────────────────────────────────
$doc      = null;
$docItems = [];
if ($editId) {
    $stmt = $pdo->prepare("SELECT * FROM work_orders WHERE id=?");
    $stmt->execute([$editId]);
    $doc = $stmt->fetch();
    if (!$doc) {
        $_SESSION['flash'] = 'Work Order not found.';
        redirect(BASE_URL . '/admin/work-orders.php');
    }
    $qi = $pdo->prepare("SELECT * FROM work_order_items WHERE work_order_id=? ORDER BY sort_order");
    $qi->execute([$editId]);
    $docItems = $qi->fetchAll();
}

$isLocked = false;
$clients  = $pdo->query("SELECT * FROM clients WHERE status='active' ORDER BY business_name")->fetchAll();
$catalog  = $pdo->query("SELECT * FROM items_catalog WHERE status='active' ORDER BY item_name")->fetchAll();
$autoNumber = $editId ? ($doc['work_order_number'] ?? '') : generate_work_order_number($pdo);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $editId ? ($isLocked ? 'View' : 'Edit') : 'New' ?> Work Order | Bhagirathi Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="assets/css/admin.css" rel="stylesheet">
<style>
.sticky-panel { position: sticky; top: calc(var(--header-h) + 1rem); }
.line-items-table input, .line-items-table select { font-size:.85rem; }
</style>
</head>
<body>
<div class="admin-wrapper">
<?php include 'partials/sidebar.php'; ?>
<div class="admin-main">
<div class="admin-topbar">
  <button class="btn-action view me-2 d-lg-none" id="sidebarToggle"><i class="fas fa-bars"></i></button>
  <div class="topbar-title">
    <?= $editId ? ($isLocked ? 'View' : 'Edit') : 'New' ?> Work Order
    <?php if ($doc): ?>
      <span class="badge-status ms-2 <?= [
        'draft'     => 'badge-draft',
        'finalised' => 'badge-sent',
        'quoted'    => 'badge-paid',
        'invoiced'  => 'badge-converted',
      ][$doc['status']] ?? 'badge-draft' ?>"><?= ucfirst($doc['status']) ?></span>
    <?php endif; ?>
  </div>
  <div class="topbar-actions d-flex gap-2">
    <?php if ($editId): ?>
      <a href="work-order-view.php?id=<?= $editId ?>" class="btn-admin-primary"><i class="fas fa-file-alt me-1"></i>View / PDF</a>
    <?php endif; ?>
    <a href="work-orders.php" class="btn-admin-secondary"><i class="fas fa-arrow-left me-1"></i>Back</a>
  </div>
</div>

<div class="admin-content">
  <?php if (isset($_SESSION['flash_error'])): ?>
    <div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars($_SESSION['flash_error']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php unset($_SESSION['flash_error']); ?>
  <?php endif; ?>

  <?php if ($isLocked): ?>
    <div class="alert alert-info d-flex justify-content-between align-items-center">
      <div>
        <i class="fas fa-lock me-2"></i>
        <strong>Piece Rates Locked:</strong> Finalised<?= $doc['finalised_at'] ? ' on ' . date('d M Y, h:i A', strtotime($doc['finalised_at'])) : '' ?>.
        Rates cannot be edited so downstream Quotations and Tax Invoices stay consistent.
      </div>
    </div>
  <?php endif; ?>

<form method="POST" id="billingForm">
  <input type="hidden" name="edit_id" value="<?= $editId ?>">
  <input type="hidden" name="h_subtotal" id="h-subtotal">
  <input type="hidden" name="h_discount" id="h-discount">
  <input type="hidden" name="h_taxable"  id="h-taxable">
  <input type="hidden" name="h_cgst"     id="h-cgst">
  <input type="hidden" name="h_sgst"     id="h-sgst">
  <input type="hidden" name="h_igst"     id="h-igst">
  <input type="hidden" name="h_roundoff" id="h-roundoff">
  <input type="hidden" name="h_grand"    id="h-grand">
  <input type="hidden" name="h_words"    id="h-words">
  <input type="hidden" id="h-doc-number" value="<?= htmlspecialchars($autoNumber) ?>">
  <input type="hidden" id="h-doc-type"   value="Work Order">
  <input type="hidden" id="seller-state-code" value="<?= htmlspecialchars($company['state_code'] ?? '05') ?>">

  <datalist id="item-catalog-list">
    <?php foreach ($catalog as $cat): ?>
    <option value="<?= htmlspecialchars($cat['item_name']) ?>"></option>
    <?php endforeach; ?>
  </datalist>

  <div class="row g-4">
    <!-- LEFT COLUMN -->
    <div class="col-lg-8">

      <!-- Document Header -->
      <div class="form-section">
        <div class="form-section-title"><i class="fas fa-clipboard-list"></i> Work Order Details</div>
        <div class="row g-3">
          <div class="col-md-4">
            <label class="admin-form-label">Work Order No.</label>
            <input type="text" class="admin-form-control" value="<?= htmlspecialchars($autoNumber) ?>" readonly style="background:#F8FAFC;font-weight:600;color:var(--navy);">
          </div>
          <div class="col-md-4">
            <label class="admin-form-label">Order Date <span class="text-danger">*</span></label>
            <input type="date" name="doc_date" id="doc-date" class="admin-form-control"
              value="<?= htmlspecialchars($doc['work_order_date'] ?? date('Y-m-d')) ?>" <?= $isLocked?'disabled':'' ?> required>
          </div>
          <div class="col-md-4">
            <label class="admin-form-label">Target Delivery Date</label>
            <input type="date" name="delivery_date" class="admin-form-control"
              value="<?= htmlspecialchars($doc['delivery_date'] ?? date('Y-m-d', strtotime('+15 days'))) ?>" <?= $isLocked?'disabled':'' ?>>
          </div>
          <div class="col-md-8">
            <label class="admin-form-label">Subject / Order Title</label>
            <input type="text" name="subject" class="admin-form-control"
              value="<?= htmlspecialchars($doc['subject'] ?? '') ?>" placeholder="e.g. Custom Momento & Trophy Production" <?= $isLocked?'disabled':'' ?>>
          </div>
          <div class="col-md-4">
            <label class="admin-form-label">Place of Supply</label>
            <select name="place_of_supply_state_code" id="pos-state-code" class="admin-form-control" <?= $isLocked?'disabled':'' ?>>
              <?php foreach ($stateCodes as $code=>$name): ?>
              <option value="<?= $code ?>" <?= ($doc['place_of_supply_state_code'] ?? $company['state_code'] ?? '05') === $code ? 'selected' : '' ?>>
                <?= $code ?> — <?= $name ?>
              </option>
              <?php endforeach; ?>
            </select>
            <input type="hidden" name="place_of_supply" id="pos-name" value="<?= htmlspecialchars($doc['place_of_supply'] ?? $company['state'] ?? 'Uttarakhand') ?>">
          </div>
        </div>
      </div>

      <!-- Client Selection / Quick Entry -->
      <div class="form-section">
        <div class="form-section-title d-flex justify-content-between align-items-center">
          <span><i class="fas fa-user"></i> Client Details</span>
          <?php if (!$isLocked): ?>
          <div class="btn-group btn-group-sm" role="group">
            <input type="radio" class="btn-check" name="client_mode" id="cm-existing" value="existing" checked>
            <label class="btn btn-outline-secondary" for="cm-existing">Existing Client</label>
            <input type="radio" class="btn-check" name="client_mode" id="cm-new" value="new">
            <label class="btn btn-outline-secondary" for="cm-new">+ New Client</label>
          </div>
          <?php else: ?>
            <input type="hidden" name="client_mode" value="existing">
          <?php endif; ?>
        </div>

        <div id="existing-client-pane">
          <select name="client_id" id="client-select" class="admin-form-control" <?= $isLocked?'disabled':'' ?>>
            <option value="">— Select Client —</option>
            <?php foreach ($clients as $cl): ?>
            <option value="<?= $cl['id'] ?>"
              data-state-code="<?= htmlspecialchars($cl['billing_state_code']) ?>"
              data-phone="<?= htmlspecialchars($cl['phone']) ?>"
              data-email="<?= htmlspecialchars($cl['email']) ?>"
              data-gstin="<?= htmlspecialchars($cl['gstin'] ?? '') ?>"
              data-address="<?= htmlspecialchars($cl['billing_address'] . ', ' . $cl['billing_city']) ?>"
              <?= ($doc['client_id'] ?? 0) == $cl['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($cl['business_name']) ?> (<?= htmlspecialchars($cl['phone']) ?>)
            </option>
            <?php endforeach; ?>
          </select>
          <input type="hidden" id="client-phone" value="">
          <input type="hidden" id="client-email" value="">
          <div id="client-info-box" class="mt-2 p-3 rounded-2 d-none" style="background:#F0FDF4;border:1px solid rgba(13,138,114,.2);font-size:.85rem;"></div>
        </div>

        <?php if (!$isLocked): ?>
        <div id="new-client-pane" class="d-none mt-2">
          <div class="row g-2">
            <div class="col-md-6">
              <label class="admin-form-label">Client / Business Name <span class="text-danger">*</span></label>
              <input type="text" name="new_business_name" class="admin-form-control" placeholder="e.g. Himalayan Traders">
            </div>
            <div class="col-md-6">
              <label class="admin-form-label">Phone <span class="text-danger">*</span></label>
              <input type="text" name="new_phone" class="admin-form-control" placeholder="10-digit mobile">
            </div>
            <div class="col-md-6">
              <label class="admin-form-label">Email</label>
              <input type="email" name="new_email" class="admin-form-control" placeholder="client@example.com">
            </div>
            <div class="col-md-6">
              <label class="admin-form-label">GSTIN (Optional)</label>
              <input type="text" name="new_gstin" class="admin-form-control text-uppercase" maxlength="15" placeholder="15-char GSTIN">
            </div>
            <div class="col-md-8">
              <label class="admin-form-label">Billing Address</label>
              <input type="text" name="new_billing_address" class="admin-form-control" placeholder="Street / Area">
            </div>
            <div class="col-md-4">
              <label class="admin-form-label">City</label>
              <input type="text" name="new_billing_city" class="admin-form-control" placeholder="City">
            </div>
          </div>
          <small class="text-muted d-block mt-1">Place of Supply state above will be used for this client's GST calculation.</small>
        </div>
        <?php endif; ?>
      </div>

      <!-- Line Items (Work List / Item List) -->
      <div class="form-section">
        <div class="form-section-title"><i class="fas fa-list"></i> Work List / Item List</div>
        <div class="table-responsive">
          <table class="line-items-table w-100" style="min-width:900px;">
            <thead><tr>
              <th style="width:30px;">#</th>
              <th style="min-width:180px;">Item / Service</th>
              <th style="width:90px;">HSN/SAC</th>
              <th style="width:70px;">Unit</th>
              <th style="width:70px;">Pieces/Qty</th>
              <th style="width:105px;">1-1 Piece Rate (₹)</th>
              <th style="width:70px;">Disc%</th>
              <th style="width:100px;">Taxable</th>
              <th style="width:70px;">GST%</th>
              <th style="width:95px;">GST Amt</th>
              <th style="width:100px;">Total</th>
              <th style="width:30px;"></th>
            </tr></thead>
            <tbody id="line-items-body"></tbody>
          </table>
        </div>
        <?php if (!$isLocked): ?>
        <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
          <button type="button" id="add-row-btn" class="btn-admin-secondary">
            <i class="fas fa-plus me-1"></i>Add Row
          </button>
          <select id="catalog-quick-select" class="admin-form-control" style="max-width:340px;">
            <option value="">— Add from Item Catalog —</option>
            <?php foreach ($catalog as $idx => $cat): ?>
            <option value="<?= $idx ?>">
              <?= htmlspecialchars($cat['item_name']) ?> — ₹<?= number_format((float)$cat['default_rate'], 2) ?> (<?= (float)$cat['gst_rate'] ?>% GST)
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>
      </div>

      <!-- Notes & Terms -->
      <div class="form-section">
        <div class="form-section-title"><i class="fas fa-sticky-note"></i> Specifications, Notes &amp; Terms</div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="admin-form-label">Order Specifications / Notes</label>
            <textarea name="notes" class="admin-form-control" rows="3" placeholder="Size, material, finishing, or delivery notes..." <?= $isLocked?'disabled':'' ?>><?= htmlspecialchars($doc['notes'] ?? '') ?></textarea>
          </div>
          <div class="col-md-6">
            <label class="admin-form-label">Terms &amp; Conditions</label>
            <textarea name="terms_conditions" class="admin-form-control" rows="3" <?= $isLocked?'disabled':'' ?>><?= htmlspecialchars($doc['terms_conditions'] ?? $company['terms_conditions'] ?? '1. Payment due within 30 days of invoice date.') ?></textarea>
          </div>
        </div>
      </div>

    </div><!-- /col-lg-8 -->

    <!-- RIGHT COLUMN (sticky) -->
    <div class="col-lg-4">
      <div class="sticky-panel">

        <!-- GST Totals Panel -->
        <div class="admin-card mb-3">
          <div class="admin-card-header"><h6><i class="fas fa-calculator"></i> GST Calculation</h6></div>
          <div class="admin-card-body">
            <div class="gst-totals-panel">
              <div class="gst-row"><label>Subtotal</label><span id="tot-subtotal">₹0.00</span></div>
              <div class="gst-row"><label>Total Discount</label><span id="tot-discount">₹0.00</span></div>
              <div class="gst-row"><label><strong>Taxable Value</strong></label><span id="tot-taxable"><strong>₹0.00</strong></span></div>
              <div class="gst-row gst-intra-row"><label>CGST</label><span id="tot-cgst">₹0.00</span></div>
              <div class="gst-row gst-intra-row"><label>SGST</label><span id="tot-sgst">₹0.00</span></div>
              <div class="gst-row gst-inter-row" style="display:none;"><label>IGST</label><span id="tot-igst">₹0.00</span></div>
              <div class="gst-row"><label>Round Off</label><span id="tot-roundoff">+₹0.00</span></div>
              <div class="gst-row total"><label>Grand Total</label><span class="amount" id="tot-grand">₹0.00</span></div>
            </div>
            <div class="amount-words mt-2" id="tot-words">Rupees Zero Only</div>
            <div class="mt-2 p-2 rounded text-center" id="gst-type-badge" style="font-size:.78rem;font-weight:700;background:rgba(13,138,114,.1);color:var(--teal);">
              Intra-State (CGST + SGST)
            </div>
          </div>
        </div>

        <!-- Doc Info -->
        <div class="admin-card mb-3">
          <div class="admin-card-body" style="font-size:.8rem;">
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">Company GSTIN</span>
              <strong><?= htmlspecialchars($company['gstin'] ?? '—') ?></strong>
            </div>
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">State Code</span>
              <strong><?= htmlspecialchars($company['state_code'] ?? '05') ?> (<?= htmlspecialchars($company['state'] ?? 'Uttarakhand') ?>)</strong>
            </div>
            <div class="d-flex justify-content-between">
              <span class="text-muted">Financial Year</span>
              <strong><?= htmlspecialchars($company['financial_year'] ?? '2026-27') ?></strong>
            </div>
          </div>
        </div>

        <!-- Action Buttons -->
        <div class="admin-card">
          <div class="admin-card-body d-grid gap-2">
            <button type="submit" name="save_status" value="draft" class="btn-admin-secondary">
              <i class="fas fa-save me-1"></i>Save Draft
            </button>
            <button type="submit" name="save_status" value="finalised" class="btn-admin-primary">
              <i class="fas fa-check-circle me-1"></i><?= ($doc && $doc['status'] !== 'draft') ? 'Save Changes' : 'Finalise Work Order' ?>
            </button>
            <?php if ($doc && $doc['status'] !== 'draft'): ?>
              <?php if ($doc['status'] === 'finalised' && !$doc['converted_to_quotation_id']): ?>
                <a href="quotation-new.php?from_work_order=<?= (int)$doc['id'] ?>" class="btn-admin-primary justify-content-center">
                  <i class="fas fa-file-alt me-1"></i>Create Quotation
                </a>
              <?php endif; ?>
              <?php if (in_array($doc['status'], ['finalised', 'quoted'], true) && !$doc['converted_to_invoice_id']): ?>
                <a href="quotation-new.php?doc_type=invoice&from_work_order=<?= (int)$doc['id'] ?>" class="btn-gold w-100 justify-content-center">
                  <i class="fas fa-file-invoice-dollar me-1"></i>Create Tax Invoice
                </a>
              <?php endif; ?>
              <?php if ($doc['converted_to_quotation_id']): ?>
                <a href="quotation-view.php?id=<?= (int)$doc['converted_to_quotation_id'] ?>" class="btn-action view w-100 justify-content-center">
                  <i class="fas fa-external-link-alt me-1"></i>Open Linked Quotation
                </a>
              <?php endif; ?>
              <?php if ($doc['converted_to_invoice_id']): ?>
                <a href="invoice-view.php?id=<?= (int)$doc['converted_to_invoice_id'] ?>" class="btn-action view w-100 justify-content-center">
                  <i class="fas fa-external-link-alt me-1"></i>Open Linked Tax Invoice
                </a>
              <?php endif; ?>
            <?php endif; ?>
            <hr class="my-1">
            <button type="button" id="btn-preview-pdf" class="btn-action view w-100 justify-content-center"><i class="fas fa-eye me-1"></i>Preview PDF</button>
            <button type="button" id="btn-download-pdf" class="btn-action pdf w-100 justify-content-center"><i class="fas fa-download me-1"></i>Download PDF</button>
            <button type="button" id="btn-whatsapp-share" class="w-100 justify-content-center" style="background:#25D366;color:white;border:none;padding:.5rem;border-radius:6px;font-weight:600;cursor:pointer;"><i class="fab fa-whatsapp me-1"></i>Share WhatsApp</button>
            <button type="button" id="btn-email-share" class="btn-action view w-100 justify-content-center"><i class="fas fa-envelope me-1"></i>Share Email</button>
          </div>
        </div>

      </div><!-- /sticky-panel -->
    </div><!-- /col-lg-4 -->
  </div><!-- /row -->
</form>
</div><!-- /admin-content -->
</div><!-- /admin-main -->
</div><!-- /admin-wrapper -->

<!-- PDF Preview Modal -->
<div class="modal fade" id="pdfPreviewModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header" style="background:var(--navy);color:white;">
        <h5 class="modal-title"><i class="fas fa-eye me-2"></i>PDF Preview</h5>
        <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body bg-light p-4" id="pdf-preview-area"></div>
    </div>
  </div>
</div>

<script>
window.ITEM_CATALOG = <?= json_encode(array_map(fn($c)=>[
    'item_name'    => $c['item_name'],
    'hsn_sac_code' => $c['hsn_sac_code'],
    'default_rate' => $c['default_rate'],
    'gst_rate'     => $c['gst_rate'],
    'unit'         => $c['unit'],
], $catalog)) ?>;

window.PREFILL_ITEMS = <?= json_encode(array_map(fn($it)=>[
    'name'     => $it['item_name'],
    'hsn'      => $it['hsn_sac_code'],
    'unit'     => $it['unit'],
    'qty'      => $it['qty'],
    'rate'     => $it['rate'],
    'discount' => $it['discount_percent'],
    'gst_rate' => $it['gst_rate'],
], $docItems)) ?>;

window.CLIENT_MAP = {};
<?php foreach ($clients as $cl): ?>
window.CLIENT_MAP[<?= $cl['id'] ?>] = {
    stateCode: <?= json_encode($cl['billing_state_code']) ?>,
    phone:     <?= json_encode($cl['phone']) ?>,
    email:     <?= json_encode($cl['email']) ?>,
    gstin:     <?= json_encode($cl['gstin'] ?? '') ?>,
    address:   <?= json_encode($cl['billing_address'] . ', ' . $cl['billing_city']) ?>
};
<?php endforeach; ?>
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script src="assets/js/gst-billing.js?v=<?= filemtime(__DIR__ . '/assets/js/gst-billing.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const clientSel = document.getElementById('client-select');
  const infoBox   = document.getElementById('client-info-box');
  const posCode   = document.getElementById('pos-state-code');
  const posName   = document.getElementById('pos-name');
  const gstBadge  = document.getElementById('gst-type-badge');
  const isLocked  = <?= $isLocked ? 'true' : 'false' ?>;

  // Toggle Existing vs New Client
  document.querySelectorAll('input[name="client_mode"]').forEach(r => {
    r.addEventListener('change', () => {
      const isNew = document.getElementById('cm-new')?.checked;
      document.getElementById('existing-client-pane')?.classList.toggle('d-none', isNew);
      document.getElementById('new-client-pane')?.classList.toggle('d-none', !isNew);
    });
  });

  const updateClientInfo = (syncPos = true) => {
    const id = clientSel.value;
    const c  = window.CLIENT_MAP[id];
    if (c) {
      document.getElementById('client-phone').value = c.phone;
      document.getElementById('client-email').value = c.email;
      infoBox.innerHTML = `<strong>${clientSel.selectedOptions[0]?.text}</strong><br>${c.address}<br>GSTIN: ${c.gstin||'Unregistered'} | Phone: ${c.phone}`;
      infoBox.classList.remove('d-none');
      if (syncPos && c.stateCode) {
        posCode.value = c.stateCode;
        posName.value = posCode.selectedOptions[0]?.text.split('—')[1]?.trim() || '';
      }
    } else {
      infoBox.classList.add('d-none');
    }
    updateGSTBadge();
  };

  const updateGSTBadge = () => {
    const seller = document.getElementById('seller-state-code')?.value || '05';
    const buyer  = posCode.value;
    const isInter = buyer && buyer !== seller;
    gstBadge.textContent = isInter ? 'Inter-State (IGST)' : 'Intra-State (CGST + SGST)';
    gstBadge.style.background = isInter ? 'rgba(212,175,55,.12)' : 'rgba(13,138,114,.1)';
    gstBadge.style.color = isInter ? 'var(--gold)' : 'var(--teal)';
  };

  clientSel?.addEventListener('change', () => { updateClientInfo(true); GSTBilling.recalcAll(); });
  posCode?.addEventListener('change', () => {
    posName.value = posCode.selectedOptions[0]?.text.split('—')[1]?.trim() || '';
    updateGSTBadge();
    GSTBilling.recalcAll();
  });

  if (window.PREFILL_ITEMS?.length) {
    window.PREFILL_ITEMS.forEach(it => GSTBilling.addRow(it));
  }

  document.getElementById('catalog-quick-select')?.addEventListener('change', (e) => {
    const idx = e.target.value;
    if (idx === '') return;
    const cat = window.ITEM_CATALOG[parseInt(idx, 10)];
    if (cat) {
      const firstRow = document.querySelector('#line-items-body .line-item-row');
      const isFirstEmpty = firstRow &&
        !firstRow.querySelector('.item-name-input')?.value.trim() &&
        !firstRow.querySelector('.item-rate')?.value;
      if (isFirstEmpty) {
        firstRow.querySelector('.item-name-input').value = cat.item_name || '';
        firstRow.querySelector('.item-hsn-input').value  = cat.hsn_sac_code || '';
        firstRow.querySelector('.item-unit').value       = cat.unit || 'Nos';
        firstRow.querySelector('.item-rate').value       = parseFloat(cat.default_rate || 0).toFixed(2);
        firstRow.querySelector('.item-gst-rate').value   = String(parseFloat(cat.gst_rate ?? 18));
        GSTBilling.recalcAll();
      } else {
        GSTBilling.addRow({
          name:     cat.item_name || '',
          hsn:      cat.hsn_sac_code || '',
          unit:     cat.unit || 'Nos',
          qty:      1,
          rate:     parseFloat(cat.default_rate || 0),
          discount: 0,
          gst_rate: cat.gst_rate ?? 18
        });
      }
    }
    e.target.value = '';
  });

  if (isLocked) {
    document.querySelectorAll('#line-items-body input, #line-items-body select').forEach(el => {
      el.disabled = true;
    });
    document.querySelectorAll('#line-items-body .btn-remove-row').forEach(btn => {
      btn.style.display = 'none';
    });
  }

  if (clientSel?.value) updateClientInfo(<?= $editId ? 'false' : 'true' ?>);
  updateGSTBadge();
  GSTBilling.recalcAll();

  document.getElementById('sidebarToggle')?.addEventListener('click', () => {
    document.querySelector('.admin-sidebar')?.classList.toggle('open');
  });
});
</script>
</body></html>
