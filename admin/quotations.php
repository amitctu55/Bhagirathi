<?php
require_once 'auth.php';
$pdo = get_pdo();

// ── AJAX handlers ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_status') {
        $id     = (int)$_POST['id'];
        $status = sanitize_input($_POST['status']);
        $allowed = ['draft','sent','accepted','rejected','converted'];
        if (!in_array($status,$allowed)) send_json_response('error','Invalid status');
        $pdo->prepare("UPDATE quotations SET status=?,updated_at=NOW() WHERE id=?")->execute([$status,$id]);
        send_json_response('success','Status updated');
    }

    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $woLookup = $pdo->prepare("SELECT work_order_id FROM quotations WHERE id=?");
        $woLookup->execute([$id]);
        $woId = (int)($woLookup->fetchColumn() ?: 0);

        $pdo->prepare("UPDATE work_orders SET converted_to_quotation_id=NULL WHERE converted_to_quotation_id=?")->execute([$id]);
        $pdo->prepare("UPDATE invoices SET quotation_id=NULL, updated_at=NOW() WHERE quotation_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM quotation_items WHERE quotation_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM quotations WHERE id=?")->execute([$id]);
        if ($woId > 0) {
            sync_work_order_fulfillment($pdo, $woId);
        }
        send_json_response('success','Quotation deleted');
    }

    if ($action === 'convert_to_invoice') {
        $qid  = (int)$_POST['id'];
        $quot = $pdo->prepare("SELECT * FROM quotations WHERE id=?");
        $quot->execute([$qid]);
        $q    = $quot->fetch();
        if (!$q) send_json_response('error','Quotation not found');

        $invNo = generate_invoice_number($pdo);
        $woId  = !empty($q['work_order_id']) ? (int)$q['work_order_id'] : null;
        $stmt  = $pdo->prepare("INSERT INTO invoices (invoice_number,quotation_id,work_order_id,client_id,invoice_date,due_date,subject,place_of_supply,place_of_supply_state_code,subtotal,total_discount,taxable_value,cgst_amount,sgst_amount,igst_amount,round_off,grand_total,paid_amount,balance_due,amount_in_words,notes,terms_conditions,payment_status,status,created_at,updated_at)
            VALUES (?,?,?,?,CURDATE(),DATE_ADD(CURDATE(),INTERVAL 30 DAY),?,?,?,?,?,?,?,?,?,?,?,?,0.00,?,?,?,?,'unpaid','active',NOW(),NOW())");
        $stmt->execute([
            $invNo,$qid,$woId,$q['client_id'],$q['subject'],$q['place_of_supply'],$q['place_of_supply_state_code'],
            $q['subtotal'],$q['total_discount'],$q['taxable_value'],
            $q['cgst_amount'],$q['sgst_amount'],$q['igst_amount'],
            $q['round_off'],$q['grand_total'],$q['grand_total'],$q['amount_in_words'],
            $q['notes'],$q['terms_conditions']
        ]);
        $invId = $pdo->lastInsertId();

        // Copy line items
        $items = $pdo->prepare("SELECT * FROM quotation_items WHERE quotation_id=?");
        $items->execute([$qid]);
        $qItemRows = $items->fetchAll();
        $insertItem = $pdo->prepare("INSERT INTO invoice_items (invoice_id,work_order_item_id,item_name,description,hsn_sac_code,unit,qty,rate,discount_percent,taxable_amount,gst_rate,cgst_amount,sgst_amount,igst_amount,total_amount,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        foreach ($qItemRows as $it) {
            $insertItem->execute([$invId,$it['work_order_item_id']??null,$it['item_name'],$it['description'],$it['hsn_sac_code'],$it['unit'],$it['qty'],$it['rate'],$it['discount_percent'],$it['taxable_amount'],$it['gst_rate'],$it['cgst_amount'],$it['sgst_amount'],$it['igst_amount'],$it['total_amount'],$it['sort_order']]);
        }
        sync_invoice_stock_out($pdo, (int)$invId, $invNo, $qItemRows, (int)($currentAdmin['id'] ?? 0) ?: null);

        $pdo->prepare("UPDATE quotations SET status='converted',converted_to_invoice_id=?,updated_at=NOW() WHERE id=?")->execute([$invId,$qid]);
        if ($woId) {
            sync_work_order_fulfillment($pdo, $woId);
        }
        send_json_response('success','Converted to Invoice #'.$invNo, ['invoice_id'=>$invId]);
    }
}

// ── Fetch quotations ───────────────────────────────────────────
$filter = sanitize_input($_GET['status'] ?? 'all');
$sql = "SELECT q.*, c.business_name, w.work_order_number, i.invoice_number
        FROM quotations q
        LEFT JOIN clients c ON q.client_id=c.id
        LEFT JOIN work_orders w ON q.work_order_id=w.id
        LEFT JOIN invoices i ON q.converted_to_invoice_id=i.id";
$params = [];
if ($filter !== 'all') { $sql .= " WHERE q.status=?"; $params[] = $filter; }
$sql .= " ORDER BY q.created_at DESC";
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$quotations = $stmt->fetchAll();

$counts = [];
foreach (['all','draft','sent','accepted','rejected','converted'] as $s) {
    $c = $pdo->prepare("SELECT COUNT(*) FROM quotations".($s!=='all'?" WHERE status=?":""));
    $c->execute($s!=='all'?[$s]:[]);
    $counts[$s] = $c->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Quotations | Bhagirathi Admin</title>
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
  <div class="topbar-title">Quotations</div>
  <div class="topbar-actions d-flex gap-2">
    <a href="work-orders.php" class="btn-admin-secondary"><i class="fas fa-clipboard-list me-1"></i>Work Orders</a>
    <a href="quotation-new.php" class="btn-admin-primary"><i class="fas fa-plus"></i> New Quotation</a>
  </div>
</div>
<div class="admin-content">
  <?php if (isset($_SESSION['flash'])): ?>
    <div class="alert alert-success alert-dismissible fade show"><?= $_SESSION['flash'] ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php unset($_SESSION['flash']); ?>
  <?php endif; ?>

  <!-- Filter Tabs -->
  <div class="admin-card mb-4">
    <div class="admin-card-body py-2">
      <div class="d-flex flex-wrap gap-2">
        <?php foreach (['all'=>'All','draft'=>'Draft','sent'=>'Sent','accepted'=>'Accepted','rejected'=>'Rejected','converted'=>'Converted'] as $key=>$label): ?>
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
        <table id="quotTable" class="admin-table w-100">
          <thead><tr>
            <th>Quotation No.</th><th>Client</th><th>Date</th><th>Valid Until</th>
            <th>Subject</th><th>Grand Total</th><th>Linked Docs</th><th>Status</th><th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($quotations as $q): ?>
            <tr>
              <td><strong class="text-navy"><?= htmlspecialchars($q['quotation_number']) ?></strong></td>
              <td><?= htmlspecialchars($q['business_name']??'—') ?></td>
              <td><?= date('d M Y', strtotime($q['quotation_date'])) ?></td>
              <td><?= $q['valid_until']?date('d M Y',strtotime($q['valid_until'])):'—' ?></td>
              <td><?= htmlspecialchars(substr($q['subject']??'',0,40)) ?></td>
              <td class="fw-semibold"><?= format_currency($q['grand_total']) ?></td>
              <td style="font-size:.78rem;">
                <?php if (!empty($q['work_order_id'])): ?>
                  <div><a href="work-order-new.php?id=<?= (int)$q['work_order_id'] ?>" class="text-navy fw-semibold"><i class="fas fa-clipboard-list me-1"></i><?= htmlspecialchars($q['work_order_number'] ?: 'WO #'.$q['work_order_id']) ?></a></div>
                <?php endif; ?>
                <?php if (!empty($q['converted_to_invoice_id'])): ?>
                  <div><a href="invoice-view.php?id=<?= (int)$q['converted_to_invoice_id'] ?>" class="text-teal fw-semibold"><i class="fas fa-file-invoice-dollar me-1"></i><?= htmlspecialchars($q['invoice_number'] ?: 'INV #'.$q['converted_to_invoice_id']) ?></a></div>
                <?php endif; ?>
                <?php if (empty($q['work_order_id']) && empty($q['converted_to_invoice_id'])): ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge-status <?= [
                  'draft'=>'badge-draft','sent'=>'badge-sent','accepted'=>'badge-paid',
                  'rejected'=>'badge-unpaid','converted'=>'badge-converted'
                ][$q['status']] ?? 'badge-draft' ?>"><?= ucfirst($q['status']) ?></span>
              </td>
              <td>
                <a href="quotation-view.php?id=<?= $q['id'] ?>" class="btn-action view" title="View Formatted Quotation"><i class="fas fa-eye"></i></a>
                <a href="quotation-new.php?id=<?= $q['id'] ?>" class="btn-action edit" title="Edit Quotation"><i class="fas fa-edit"></i></a>
                <?php if (in_array($q['status'],['sent','accepted']) && !$q['converted_to_invoice_id']): ?>
                <button class="btn-action pdf btn-convert" data-id="<?= $q['id'] ?>" title="Convert to Invoice">
                  <i class="fas fa-magic"></i>
                </button>
                <?php endif; ?>
                <button class="btn-action delete btn-delete" data-id="<?= $q['id'] ?>" data-no="<?= htmlspecialchars($q['quotation_number']) ?>">
                  <i class="fas fa-trash"></i>
                </button>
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
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script>
$(function(){
  $('#quotTable').DataTable({order:[[0,'desc']],pageLength:25});
  $('#sidebarToggle').on('click',function(){ $('.admin-sidebar').toggleClass('open'); });

  $(document).on('click','.btn-convert',function(){
    if(!confirm('Convert this quotation to a Tax Invoice?')) return;
    $.post('quotations.php',{action:'convert_to_invoice',id:$(this).data('id')},function(res){
      if(res.status==='success'){ alert(res.message); location.href='invoices.php'; }
      else alert(res.message);
    },'json');
  });

  $(document).on('click','.btn-delete',function(){
    if(!confirm('Delete quotation '+$(this).data('no')+'? This cannot be undone.')) return;
    $.post('quotations.php',{action:'delete',id:$(this).data('id')},function(res){
      if(res.status==='success') location.reload();
    },'json');
  });
});
</script>
</body></html>
