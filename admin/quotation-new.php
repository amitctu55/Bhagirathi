<?php
require_once 'auth.php';
$pdo = get_pdo();
$company = get_company_settings($pdo);

// ── Determine mode: quotation or invoice ───────────────────────
$docType  = sanitize_input($_GET['doc_type'] ?? 'quotation');
$editId   = (int)($_GET['id']   ?? 0);
$invId    = (int)($_GET['inv_id'] ?? 0);
$fromQtn  = (int)($_GET['from_quotation'] ?? 0);
$fromWo   = (int)($_GET['from_work_order'] ?? 0);
if ($invId) { $docType = 'invoice'; $editId = $invId; }

// ── POST: Save document ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $docType   = sanitize_input($_POST['doc_type'] ?? 'quotation');
    $editId    = (int)($_POST['edit_id'] ?? 0);
    $clientId  = (int)$_POST['client_id'];
    $subject   = sanitize_input($_POST['subject'] ?? '');
    $pos       = sanitize_input($_POST['place_of_supply'] ?? '');
    $posCode   = sanitize_input($_POST['place_of_supply_state_code'] ?? '');
    $notes     = sanitize_input($_POST['notes'] ?? '');
    $terms     = sanitize_input($_POST['terms_conditions'] ?? '');
    $status    = sanitize_input($_POST['save_status'] ?? 'draft');

    // Parse & validate line items strictly on server
    $items = [];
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
            $isIgst  = $posCode !== ($company['state_code'] ?? '05');
            $items[] = [
                'name'      => sanitize_input($row['name']),
                'desc'      => sanitize_input($row['desc'] ?? ''),
                'hsn'       => sanitize_input($row['hsn']  ?? ''),
                'unit'      => sanitize_input($row['unit'] ?? 'Nos'),
                'qty'       => $qty,
                'rate'      => $rate,
                'discount'  => $discP,
                'taxable'   => $taxable,
                'gst_rate'  => $gstR,
                'cgst'      => $isIgst ? 0 : ($taxable * $gstR / 100 / 2),
                'sgst'      => $isIgst ? 0 : ($taxable * $gstR / 100 / 2),
                'igst'      => $isIgst ? ($taxable * $gstR / 100) : 0,
                'total'     => $taxable + ($taxable * $gstR / 100),
                'wo_item_id'=> !empty($row['wo_item_id']) ? (int)$row['wo_item_id'] : null,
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

    if ($docType === 'quotation') {
        $date       = sanitize_input($_POST['doc_date']     ?? date('Y-m-d'));
        $validUntil = sanitize_input($_POST['valid_until']  ?? '') ?: null;
        if ($editId) {
            $pdo->prepare("UPDATE quotations SET client_id=?,quotation_date=?,valid_until=?,subject=?,place_of_supply=?,place_of_supply_state_code=?,subtotal=?,total_discount=?,taxable_value=?,cgst_amount=?,sgst_amount=?,igst_amount=?,round_off=?,grand_total=?,amount_in_words=?,notes=?,terms_conditions=?,status=?,updated_at=NOW() WHERE id=?")
                ->execute([$clientId,$date,$validUntil,$subject,$pos,$posCode,$sub,$disc,$tax,$cgst,$sgst,$igst,$round,$grand,$words,$notes,$terms,$status,$editId]);
            $pdo->prepare("DELETE FROM quotation_items WHERE quotation_id=?")->execute([$editId]);
            $qtnId = $editId;
        } else {
            $qtnNo = generate_quotation_number($pdo);
            $fromWoPost = (int)($_POST['from_work_order'] ?? 0) ?: null;
            $pdo->prepare("INSERT INTO quotations (work_order_id,quotation_number,client_id,quotation_date,valid_until,subject,place_of_supply,place_of_supply_state_code,subtotal,total_discount,taxable_value,cgst_amount,sgst_amount,igst_amount,round_off,grand_total,amount_in_words,notes,terms_conditions,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())")
                ->execute([$fromWoPost,$qtnNo,$clientId,$date,$validUntil,$subject,$pos,$posCode,$sub,$disc,$tax,$cgst,$sgst,$igst,$round,$grand,$words,$notes,$terms,$status]);
            $qtnId = $pdo->lastInsertId();
            if ($fromWoPost) {
                $pdo->prepare("UPDATE work_orders SET status='quoted',converted_to_quotation_id=?,updated_at=NOW() WHERE id=?")
                    ->execute([$qtnId, $fromWoPost]);
            }
        }
        // Insert items
        $si = $pdo->prepare("INSERT INTO quotation_items (quotation_id,work_order_item_id,item_name,description,hsn_sac_code,unit,qty,rate,discount_percent,taxable_amount,gst_rate,cgst_amount,sgst_amount,igst_amount,total_amount,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        foreach ($items as $i => $it) {
            $si->execute([$qtnId,$it['wo_item_id'],$it['name'],$it['desc'],$it['hsn'],$it['unit'],$it['qty'],$it['rate'],$it['discount'],$it['taxable'],$it['gst_rate'],$it['cgst'],$it['sgst'],$it['igst'],$it['total'],$i+1]);
        }
        $linkedWoQ = (int)($_POST['from_work_order'] ?? 0);
        if (!$linkedWoQ && $editId) {
            $wqs = $pdo->prepare("SELECT work_order_id FROM quotations WHERE id=?");
            $wqs->execute([$qtnId]);
            $linkedWoQ = (int)($wqs->fetchColumn() ?: 0);
        }
        if ($linkedWoQ > 0) {
            sync_work_order_fulfillment($pdo, $linkedWoQ);
        }
        $_SESSION['flash'] = 'Quotation saved successfully!';
        redirect(BASE_URL.'/admin/quotations.php');

    } else {
        // Invoice
        $date    = sanitize_input($_POST['doc_date']     ?? date('Y-m-d'));
        $dueDate = sanitize_input($_POST['due_date']     ?? '') ?: null;
        $poNo    = sanitize_input($_POST['po_number']    ?? '');
        $eWay    = sanitize_input($_POST['eway_bill']    ?? '');
        $vehNo   = sanitize_input($_POST['vehicle_no']  ?? '');
        if ($editId) {
            $pdo->prepare("UPDATE invoices SET client_id=?,invoice_date=?,due_date=?,subject=?,place_of_supply=?,place_of_supply_state_code=?,po_number=?,eway_bill_number=?,vehicle_number=?,subtotal=?,total_discount=?,taxable_value=?,cgst_amount=?,sgst_amount=?,igst_amount=?,round_off=?,grand_total=?,amount_in_words=?,notes=?,terms_conditions=?,updated_at=NOW() WHERE id=?")
                ->execute([$clientId,$date,$dueDate,$subject,$pos,$posCode,$poNo,$eWay,$vehNo,$sub,$disc,$tax,$cgst,$sgst,$igst,$round,$grand,$words,$notes,$terms,$editId]);
            $pdo->prepare("DELETE FROM invoice_items WHERE invoice_id=?")->execute([$editId]);
            $invId = $editId;
            sync_invoice_payment_status($pdo, $invId);
        } else {
            $invNo = generate_invoice_number($pdo);
            $fromQtnPost = (int)($_POST['from_quotation'] ?? 0) ?: null;
            $fromWoPost  = (int)($_POST['from_work_order'] ?? 0) ?: null;
            if (!$fromWoPost && $fromQtnPost) {
                $wq = $pdo->prepare("SELECT work_order_id FROM quotations WHERE id=?");
                $wq->execute([$fromQtnPost]);
                $fromWoPost = (int)($wq->fetchColumn() ?: 0) ?: null;
            }
            $pdo->prepare("INSERT INTO invoices (invoice_number,quotation_id,work_order_id,client_id,invoice_date,due_date,subject,place_of_supply,place_of_supply_state_code,po_number,eway_bill_number,vehicle_number,subtotal,total_discount,taxable_value,cgst_amount,sgst_amount,igst_amount,round_off,grand_total,paid_amount,balance_due,amount_in_words,notes,terms_conditions,payment_status,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0.00,?,?,?,?,'unpaid','active',NOW(),NOW())")
                ->execute([$invNo,$fromQtnPost,$fromWoPost,$clientId,$date,$dueDate,$subject,$pos,$posCode,$poNo,$eWay,$vehNo,$sub,$disc,$tax,$cgst,$sgst,$igst,$round,$grand,$grand,$words,$notes,$terms]);
            $invId = $pdo->lastInsertId();
            if ($fromQtnPost) {
                $pdo->prepare("UPDATE quotations SET status='converted',converted_to_invoice_id=?,updated_at=NOW() WHERE id=?")
                    ->execute([$invId, $fromQtnPost]);
            }
            if ($fromWoPost) {
                $pdo->prepare("UPDATE work_orders SET status='invoiced',converted_to_invoice_id=?,updated_at=NOW() WHERE id=?")
                    ->execute([$invId, $fromWoPost]);
            }
        }
        $si = $pdo->prepare("INSERT INTO invoice_items (invoice_id,work_order_item_id,item_name,description,hsn_sac_code,unit,qty,rate,discount_percent,taxable_amount,gst_rate,cgst_amount,sgst_amount,igst_amount,total_amount,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        foreach ($items as $i => $it) {
            $si->execute([$invId,$it['wo_item_id'],$it['name'],$it['desc'],$it['hsn'],$it['unit'],$it['qty'],$it['rate'],$it['discount'],$it['taxable'],$it['gst_rate'],$it['cgst'],$it['sgst'],$it['igst'],$it['total'],$i+1]);
        }
        $linkedWoI = (int)($_POST['from_work_order'] ?? 0);
        if (!$linkedWoI && $editId) {
            $wis = $pdo->prepare("SELECT work_order_id FROM invoices WHERE id=?");
            $wis->execute([$invId]);
            $linkedWoI = (int)($wis->fetchColumn() ?: 0);
        }
        if ($linkedWoI > 0) {
            sync_work_order_fulfillment($pdo, $linkedWoI);
        }
        $invNoForStock = $editId ? (string)($pdo->query("SELECT invoice_number FROM invoices WHERE id=".(int)$invId)->fetchColumn() ?: '#'.$invId) : $invNo;
        sync_invoice_stock_out($pdo, (int)$invId, $invNoForStock, $items, (int)($currentAdmin['id'] ?? 0) ?: null);
        $_SESSION['flash'] = 'Invoice saved successfully!';
        redirect(BASE_URL.'/admin/invoices.php');
    }
}

// ── Load existing doc for editing ──────────────────────────────
$doc      = null;
$docItems = [];
if ($editId && $docType === 'quotation') {
    $doc = $pdo->prepare("SELECT * FROM quotations WHERE id=?");
    $doc->execute([$editId]); $doc = $doc->fetch();
    $qi = $pdo->prepare("SELECT * FROM quotation_items WHERE quotation_id=? ORDER BY sort_order");
    $qi->execute([$editId]); $docItems = $qi->fetchAll();
}
if ($editId && $docType === 'invoice') {
    $doc = $pdo->prepare("SELECT * FROM invoices WHERE id=?");
    $doc->execute([$editId]); $doc = $doc->fetch();
    $qi = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order");
    $qi->execute([$editId]); $docItems = $qi->fetchAll();
}
// Pre-fill from quotation
if ($fromQtn) {
    $doc = $pdo->prepare("SELECT * FROM quotations WHERE id=?");
    $doc->execute([$fromQtn]); $doc = $doc->fetch();
    $qi  = $pdo->prepare("SELECT * FROM quotation_items WHERE quotation_id=? ORDER BY sort_order");
    $qi->execute([$fromQtn]); $docItems = $qi->fetchAll();
    $docType = 'invoice';
    $doc['invoice_number'] = generate_invoice_number($pdo);
    $doc['from_quotation'] = $fromQtn;
    $doc['from_work_order'] = $doc['work_order_id'] ?? 0;
    unset($doc['id']);
}
// Pre-fill from finalised work order (using remaining unquoted/uninvoiced quantities)
$woLedger = null;
if ($fromWo) {
    $doc = $pdo->prepare("SELECT * FROM work_orders WHERE id=?");
    $doc->execute([$fromWo]); $doc = $doc->fetch();
    $woLedger = get_work_order_ledger($pdo, $fromWo);
    $docItems = [];
    foreach ($woLedger['items'] as $li) {
        $remQty = ($docType === 'invoice') ? $li['remaining_uninvoiced'] : $li['remaining_unquoted'];
        $li['work_order_item_id'] = $li['id'];
        $li['qty'] = ($remQty > 0) ? $remQty : $li['ordered_qty'];
        $docItems[] = $li;
    }
    if ($docType === 'invoice') {
        $doc['invoice_number'] = generate_invoice_number($pdo);
    } else {
        $docType = 'quotation';
        $doc['quotation_number'] = generate_quotation_number($pdo);
    }
    $doc['from_work_order'] = $fromWo;
    unset($doc['id']);
}

// ── Load clients + catalog ─────────────────────────────────────
$clients = $pdo->query("SELECT * FROM clients WHERE status='active' ORDER BY business_name")->fetchAll();
$catalog = $pdo->query("SELECT * FROM items_catalog WHERE status='active' ORDER BY item_name")->fetchAll();

// Number generation
$autoNumber = $editId ? ($doc[$docType==='quotation'?'quotation_number':'invoice_number'] ?? '') :
    ($docType === 'quotation' ? generate_quotation_number($pdo) : generate_invoice_number($pdo));

// State codes
$stateCodes = ['01'=>'Jammu & Kashmir','02'=>'Himachal Pradesh','03'=>'Punjab','04'=>'Chandigarh','05'=>'Uttarakhand','06'=>'Haryana','07'=>'Delhi','08'=>'Rajasthan','09'=>'Uttar Pradesh','10'=>'Bihar','11'=>'Sikkim','12'=>'Arunachal Pradesh','13'=>'Nagaland','14'=>'Manipur','15'=>'Mizoram','16'=>'Tripura','17'=>'Meghalaya','18'=>'Assam','19'=>'West Bengal','20'=>'Jharkhand','21'=>'Odisha','22'=>'Chhattisgarh','23'=>'Madhya Pradesh','24'=>'Gujarat','26'=>'Daman & Diu','27'=>'Maharashtra','28'=>'Andhra Pradesh','29'=>'Karnataka','30'=>'Goa','31'=>'Lakshadweep','32'=>'Kerala','33'=>'Tamil Nadu','34'=>'Puducherry','35'=>'Andaman & Nicobar','36'=>'Telangana','37'=>'Andhra Pradesh (New)','38'=>'Ladakh'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $docType==='quotation'?'Quotation':'Invoice' ?> Builder | Bhagirathi Admin</title>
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
  <div class="topbar-title"><?= $editId?'Edit':'New' ?> <?= ucfirst($docType) ?>
    <?php if ($docType==='invoice'): ?>
      <small class="text-muted ms-2 fw-normal" style="font-size:.8rem;">Tax Invoice</small>
    <?php endif; ?>
  </div>
  <div class="topbar-actions d-flex gap-2">
    <?php if ($editId && $docType === 'quotation'): ?>
      <a href="quotation-view.php?id=<?= $editId ?>" class="btn-admin-primary"><i class="fas fa-file-invoice me-1"></i>View Quotation</a>
    <?php elseif ($editId && $docType === 'invoice'): ?>
      <a href="invoice-view.php?id=<?= $editId ?>" class="btn-admin-primary"><i class="fas fa-file-invoice-dollar me-1"></i>View Tax Invoice</a>
    <?php endif; ?>
    <a href="<?= $docType==='quotation'?'quotations':'invoices' ?>.php" class="btn-admin-secondary"><i class="fas fa-arrow-left me-1"></i>Back</a>
  </div>
</div>

<div class="admin-content">
<?php if ($woLedger && $doc): ?>
  <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
      <i class="fas fa-clipboard-list me-2"></i>
      <strong>Linked to Work Order <?= htmlspecialchars($doc['work_order_number'] ?? '#'.$fromWo) ?>:</strong>
      Ordered: <strong><?= rtrim(rtrim(number_format($woLedger['totals']['ordered'], 2), '0'), '.') ?></strong> |
      Already Quoted: <strong><?= rtrim(rtrim(number_format($woLedger['totals']['quoted'], 2), '0'), '.') ?></strong> |
      Already Invoiced: <strong><?= rtrim(rtrim(number_format($woLedger['totals']['invoiced'], 2), '0'), '.') ?></strong> |
      Remaining <?= $docType==='invoice'?'to Invoice':'to Quote' ?>:
      <strong class="text-danger"><?= rtrim(rtrim(number_format($docType==='invoice'?$woLedger['totals']['remaining_uninvoiced']:$woLedger['totals']['remaining_unquoted'], 2), '0'), '.') ?></strong>
    </div>
    <a href="work-order-view.php?id=<?= (int)$fromWo ?>" class="btn-action view"><i class="fas fa-eye me-1"></i>View Ledger</a>
  </div>
<?php endif; ?>
<form method="POST" id="billingForm">
  <input type="hidden" name="doc_type" value="<?= $docType ?>">
  <input type="hidden" name="edit_id"  value="<?= $editId ?>">
  <input type="hidden" name="from_quotation" value="<?= (int)($doc['from_quotation'] ?? $fromQtn) ?>">
  <input type="hidden" name="from_work_order" value="<?= (int)($doc['from_work_order'] ?? $fromWo) ?>">
  <!-- Hidden totals -->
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
  <input type="hidden" id="h-doc-type"   value="<?= $docType ?>">
  <input type="hidden" id="seller-state-code" value="<?= htmlspecialchars($company['state_code']??'05') ?>">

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
        <div class="form-section-title"><i class="fas fa-file"></i> Document Details</div>
        <div class="row g-3">
          <div class="col-md-4">
            <label class="admin-form-label"><?= $docType==='quotation'?'Quotation':'Invoice' ?> No.</label>
            <input type="text" class="admin-form-control" value="<?= htmlspecialchars($autoNumber) ?>" readonly style="background:#F8FAFC;font-weight:600;color:var(--navy);">
          </div>
          <div class="col-md-4">
            <label class="admin-form-label">Date <span class="text-danger">*</span></label>
            <input type="date" name="doc_date" id="doc-date" class="admin-form-control"
              value="<?= htmlspecialchars($doc['quotation_date']??$doc['invoice_date']??date('Y-m-d')) ?>" required>
          </div>
          <?php if ($docType==='quotation'): ?>
          <div class="col-md-4">
            <label class="admin-form-label">Valid Until</label>
            <input type="date" name="valid_until" class="admin-form-control"
              value="<?= htmlspecialchars($doc['valid_until']??date('Y-m-d',strtotime('+30 days'))) ?>">
          </div>
          <?php else: ?>
          <div class="col-md-4">
            <label class="admin-form-label">Due Date</label>
            <input type="date" name="due_date" class="admin-form-control"
              value="<?= htmlspecialchars($doc['due_date']??date('Y-m-d',strtotime('+30 days'))) ?>">
          </div>
          <?php endif; ?>
          <div class="col-md-8">
            <label class="admin-form-label">Subject</label>
            <input type="text" name="subject" class="admin-form-control"
              value="<?= htmlspecialchars($doc['subject']??'') ?>" placeholder="e.g. Supply of Construction Materials">
          </div>
          <div class="col-md-4">
            <label class="admin-form-label">Place of Supply</label>
            <select name="place_of_supply_state_code" id="pos-state-code" class="admin-form-control">
              <?php foreach ($stateCodes as $code=>$name): ?>
              <option value="<?= $code ?>" <?= ($doc['place_of_supply_state_code']??$company['state_code']??'05')===$code?'selected':'' ?>>
                <?= $code ?> — <?= $name ?>
              </option>
              <?php endforeach; ?>
            </select>
            <input type="hidden" name="place_of_supply" id="pos-name" value="<?= htmlspecialchars($doc['place_of_supply']??$company['state']??'Uttarakhand') ?>">
          </div>
          <?php if ($docType==='invoice'): ?>
          <div class="col-md-4">
            <label class="admin-form-label">PO Number</label>
            <input type="text" name="po_number" class="admin-form-control" value="<?= htmlspecialchars($doc['po_number']??'') ?>">
          </div>
          <div class="col-md-4">
            <label class="admin-form-label">E-Way Bill No.</label>
            <input type="text" name="eway_bill" class="admin-form-control" value="<?= htmlspecialchars($doc['eway_bill_number']??'') ?>">
          </div>
          <div class="col-md-4">
            <label class="admin-form-label">Vehicle No.</label>
            <input type="text" name="vehicle_no" class="admin-form-control" value="<?= htmlspecialchars($doc['vehicle_number']??'') ?>" placeholder="UK07AB1234">
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Client Selection -->
      <div class="form-section">
        <div class="form-section-title"><i class="fas fa-user"></i> Bill To (Client)</div>
        <select name="client_id" id="client-select" class="admin-form-control" required>
          <option value="">— Select Client —</option>
          <?php foreach ($clients as $cl): ?>
          <option value="<?= $cl['id'] ?>"
            data-state-code="<?= htmlspecialchars($cl['billing_state_code']) ?>"
            data-phone="<?= htmlspecialchars($cl['phone']) ?>"
            data-email="<?= htmlspecialchars($cl['email']) ?>"
            data-gstin="<?= htmlspecialchars($cl['gstin']??'') ?>"
            data-address="<?= htmlspecialchars($cl['billing_address'].', '.$cl['billing_city']) ?>"
            <?= ($doc['client_id']??0)==$cl['id']?'selected':'' ?>>
            <?= htmlspecialchars($cl['business_name']) ?> (<?= htmlspecialchars($cl['phone']) ?>)
          </option>
          <?php endforeach; ?>
        </select>
        <input type="hidden" id="client-phone" value="">
        <input type="hidden" id="client-email" value="">
        <div id="client-info-box" class="mt-2 p-3 rounded-2 d-none" style="background:#F0FDF4;border:1px solid rgba(13,138,114,.2);font-size:.85rem;"></div>
        <div class="mt-2">
          <a href="clients.php" target="_blank" class="text-teal" style="font-size:.82rem;"><i class="fas fa-plus me-1"></i>Add New Client</a>
        </div>
      </div>

      <!-- Line Items -->
      <div class="form-section">
        <div class="form-section-title"><i class="fas fa-list"></i> Line Items</div>
        <div class="table-responsive">
          <table class="line-items-table w-100" style="min-width:900px;">
            <thead><tr>
              <th style="width:30px;">#</th>
              <th style="min-width:180px;">Item / Description</th>
              <th style="width:90px;">HSN/SAC</th>
              <th style="width:70px;">Unit</th>
              <th style="width:70px;">Qty</th>
              <th style="width:100px;">Rate (₹)</th>
              <th style="width:70px;">Disc%</th>
              <th style="width:100px;">Taxable</th>
              <th style="width:70px;">GST%</th>
              <th style="width:95px;">GST Amt</th>
              <th style="width:100px;">Total</th>
              <th style="width:30px;"></th>
            </tr></thead>
            <tbody id="line-items-body">
              <?php if ($docItems): foreach ($docItems as $idx=>$it): ?>
              <!-- Pre-filled rows injected by JS below -->
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
        <button type="button" id="add-row-btn" class="btn-admin-secondary mt-3">
          <i class="fas fa-plus me-1"></i>Add Row
        </button>
      </div>

      <!-- Notes & Terms -->
      <div class="form-section">
        <div class="form-section-title"><i class="fas fa-sticky-note"></i> Notes & Terms</div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="admin-form-label">Notes</label>
            <textarea name="notes" class="admin-form-control" rows="3" placeholder="Additional notes for client..."><?= htmlspecialchars($doc['notes']??'') ?></textarea>
          </div>
          <div class="col-md-6">
            <label class="admin-form-label">Terms & Conditions</label>
            <textarea name="terms_conditions" class="admin-form-control" rows="3"><?= htmlspecialchars($doc['terms_conditions']??$company['terms_conditions']??'1. Payment due within 30 days of invoice date.') ?></textarea>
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

            <!-- GST type indicator -->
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
              <strong><?= htmlspecialchars($company['gstin']??'—') ?></strong>
            </div>
            <div class="d-flex justify-content-between mb-1">
              <span class="text-muted">State Code</span>
              <strong><?= htmlspecialchars($company['state_code']??'05') ?> (<?= htmlspecialchars($company['state']??'Uttarakhand') ?>)</strong>
            </div>
            <div class="d-flex justify-content-between">
              <span class="text-muted">Financial Year</span>
              <strong><?= htmlspecialchars($company['financial_year']??'2026-27') ?></strong>
            </div>
          </div>
        </div>

        <!-- Action Buttons -->
        <div class="admin-card">
          <div class="admin-card-body d-grid gap-2">
            <button type="submit" name="save_status" value="draft" class="btn-admin-secondary"><i class="fas fa-save me-1"></i>Save Draft</button>
            <button type="submit" name="save_status" value="sent" class="btn-admin-primary"><i class="fas fa-paper-plane me-1"></i>Save & Mark Sent</button>
            <hr class="my-1">
            <button type="button" id="btn-preview-pdf" class="btn-action view w-100 justify-content-center"><i class="fas fa-eye me-1"></i>Preview PDF</button>
            <button type="button" id="btn-download-pdf" class="btn-action pdf w-100 justify-content-center"><i class="fas fa-download me-1"></i>Download PDF</button>
            <button type="button" id="btn-whatsapp-share" class="w-100 justify-content-center" style="background:#25D366;color:white;border:none;padding:.5rem;border-radius:6px;font-weight:600;cursor:pointer;"><i class="fab fa-whatsapp me-1"></i>Share WhatsApp</button>
            <button type="button" id="btn-email-share" class="btn-action view w-100 justify-content-center"><i class="fas fa-envelope me-1"></i>Share Email</button>
            <?php if ($docType==='quotation' && $editId && in_array($doc['status']??'',['sent','accepted'])): ?>
            <hr class="my-1">
            <a href="quotation-new.php?from_quotation=<?= $editId ?>" class="btn-gold w-100 justify-content-center"><i class="fas fa-magic me-1"></i>Convert to Invoice</a>
            <?php endif; ?>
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

<!-- Item catalog JSON for JS -->
<script>
window.ITEM_CATALOG = <?= json_encode(array_map(fn($c)=>[
    'item_name'   => $c['item_name'],
    'hsn_sac_code'=> $c['hsn_sac_code'],
    'default_rate'=> $c['default_rate'],
    'gst_rate'    => $c['gst_rate'],
    'unit'        => $c['unit'],
], $catalog)) ?>;

// Pre-existing items (for edit mode)
window.PREFILL_ITEMS = <?= json_encode(array_map(fn($it)=>[
    'wo_item_id' => $it['work_order_item_id'] ?? null,
    'name'       => $it['item_name'],
    'hsn'        => $it['hsn_sac_code'],
    'unit'       => $it['unit'],
    'qty'        => $it['qty'],
    'rate'       => $it['rate'],
    'discount'   => $it['discount_percent'],
    'gst_rate'   => $it['gst_rate'],
], $docItems)) ?>;

// Client data map
window.CLIENT_MAP = {};
<?php foreach ($clients as $cl): ?>
window.CLIENT_MAP[<?= $cl['id'] ?>] = {
    stateCode: <?= json_encode($cl['billing_state_code']) ?>,
    phone:     <?= json_encode($cl['phone']) ?>,
    email:     <?= json_encode($cl['email']) ?>,
    gstin:     <?= json_encode($cl['gstin']??'') ?>,
    address:   <?= json_encode($cl['billing_address'].', '.$cl['billing_city']) ?>
};
<?php endforeach; ?>
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script src="assets/js/gst-billing.js?v=<?= filemtime(__DIR__.'/assets/js/gst-billing.js') ?>"></script>
<script>
// ── Extend GSTBilling for client info box ──────────────────────
document.addEventListener('DOMContentLoaded', () => {
  const clientSel = document.getElementById('client-select');
  const infoBox   = document.getElementById('client-info-box');
  const posCode   = document.getElementById('pos-state-code');
  const posName   = document.getElementById('pos-name');
  const gstBadge  = document.getElementById('gst-type-badge');

  const updateClientInfo = (syncPos = true) => {
    const id = clientSel.value;
    const c  = window.CLIENT_MAP[id];
    if (c) {
      document.getElementById('client-phone').value = c.phone;
      document.getElementById('client-email').value = c.email;
      infoBox.innerHTML = `<strong>${clientSel.selectedOptions[0]?.text}</strong><br>${c.address}<br>GSTIN: ${c.gstin||'Unregistered'} | Phone: ${c.phone}`;
      infoBox.classList.remove('d-none');
      // Update place of supply when client is changed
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

  clientSel.addEventListener('change', () => { updateClientInfo(true); GSTBilling.recalcAll(); });
  posCode.addEventListener('change', () => {
    posName.value = posCode.selectedOptions[0]?.text.split('—')[1]?.trim() || '';
    updateGSTBadge();
    GSTBilling.recalcAll();
  });

  // Load pre-fill items
  if (window.PREFILL_ITEMS?.length) {
    window.PREFILL_ITEMS.forEach(it => {
      GSTBilling.addRow(it);
    });
  }

  if (clientSel.value) updateClientInfo(<?= $editId || $fromQtn || $fromWo ? 'false' : 'true' ?>);
  updateGSTBadge();
  GSTBilling.recalcAll();
  document.getElementById('sidebarToggle')?.addEventListener('click', () => {
    document.querySelector('.admin-sidebar')?.classList.toggle('open');
  });
});
</script>
</body></html>
