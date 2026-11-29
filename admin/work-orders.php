<?php
require_once 'auth.php';
$pdo = get_pdo();

// ── AJAX handlers ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'finalise') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT status, work_order_number FROM work_orders WHERE id=?");
        $stmt->execute([$id]);
        $wo = $stmt->fetch();
        if (!$wo) send_json_response('error', 'Work Order not found');
        if ($wo['status'] !== 'draft') send_json_response('error', 'Only Draft work orders can be finalised');

        $pdo->prepare("UPDATE work_orders SET status='finalised', finalised_at=NOW(), updated_at=NOW() WHERE id=?")
            ->execute([$id]);
        send_json_response('success', 'Work Order ' . $wo['work_order_number'] . ' finalised and piece rates locked.');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT status FROM work_orders WHERE id=?");
        $stmt->execute([$id]);
        $wo = $stmt->fetch();
        if (!$wo) send_json_response('error', 'Work Order not found');
        if ($wo['status'] !== 'draft') send_json_response('error', 'Only Draft work orders can be deleted.');

        $pdo->prepare("DELETE FROM work_order_items WHERE work_order_id=?")->execute([$id]);
        $pdo->prepare("DELETE FROM work_orders WHERE id=?")->execute([$id]);
        send_json_response('success', 'Work Order deleted');
    }
}

// ── Fetch work orders ─────────────────────────────────────────
$filter = sanitize_input($_GET['status'] ?? 'all');
$allowedFilters = ['all', 'draft', 'finalised', 'quoted', 'invoiced'];
if (!in_array($filter, $allowedFilters, true)) $filter = 'all';

$sql = "SELECT w.*, c.business_name, q.quotation_number, i.invoice_number
        FROM work_orders w
        LEFT JOIN clients c ON w.client_id = c.id
        LEFT JOIN quotations q ON w.converted_to_quotation_id = q.id
        LEFT JOIN invoices i ON w.converted_to_invoice_id = i.id";
$params = [];
if ($filter !== 'all') {
    $sql .= " WHERE w.status = ?";
    $params[] = $filter;
}
$sql .= " ORDER BY w.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$workOrders = $stmt->fetchAll();

$counts = [];
foreach ($allowedFilters as $s) {
    $c = $pdo->prepare("SELECT COUNT(*) FROM work_orders" . ($s !== 'all' ? " WHERE status=?" : ""));
    $c->execute($s !== 'all' ? [$s] : []);
    $counts[$s] = (int)$c->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Work Orders | Bhagirathi Admin</title>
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
  <div class="topbar-title">Work Orders <small class="text-muted ms-2 fw-normal" style="font-size:.8rem;">1-1 Piece Rate &amp; Order Workflow</small></div>
  <div class="topbar-actions">
    <a href="work-order-new.php" class="btn-admin-primary"><i class="fas fa-plus"></i> New Work Order</a>
  </div>
</div>

<div class="admin-content">
  <?php if (isset($_SESSION['flash'])): ?>
    <div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars($_SESSION['flash']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php unset($_SESSION['flash']); ?>
  <?php endif; ?>

  <!-- Filter Tabs -->
  <div class="admin-card mb-4">
    <div class="admin-card-body py-2">
      <div class="d-flex flex-wrap gap-2">
        <?php foreach (['all'=>'All','draft'=>'Draft','finalised'=>'Finalised','quoted'=>'Quoted','invoiced'=>'Invoiced'] as $key=>$label): ?>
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
        <table id="woTable" class="admin-table w-100">
          <thead><tr>
            <th>Work Order No.</th>
            <th>Client</th>
            <th>Date</th>
            <th>Delivery Date</th>
            <th>Subject</th>
            <th>Grand Total</th>
            <th>Status</th>
            <th>Linked Docs</th>
            <th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($workOrders as $w): ?>
            <tr>
              <td><strong class="text-navy"><?= htmlspecialchars($w['work_order_number']) ?></strong></td>
              <td><?= htmlspecialchars($w['business_name'] ?? '—') ?></td>
              <td><?= date('d M Y', strtotime($w['work_order_date'])) ?></td>
              <td><?= $w['delivery_date'] ? date('d M Y', strtotime($w['delivery_date'])) : '—' ?></td>
              <td><?= htmlspecialchars(substr($w['subject'] ?? '', 0, 40)) ?></td>
              <td class="fw-semibold"><?= format_currency($w['grand_total']) ?></td>
              <td>
                <span class="badge-status <?= [
                  'draft'     => 'badge-draft',
                  'finalised' => 'badge-sent',
                  'quoted'    => 'badge-paid',
                  'invoiced'  => 'badge-converted',
                ][$w['status']] ?? 'badge-draft' ?>"><?= ucfirst($w['status']) ?></span>
              </td>
              <td style="font-size:.78rem;">
                <?php if ($w['converted_to_quotation_id']): ?>
                  <div><a href="quotation-new.php?id=<?= (int)$w['converted_to_quotation_id'] ?>" class="text-teal fw-semibold"><?= htmlspecialchars($w['quotation_number'] ?: 'Quotation #'.$w['converted_to_quotation_id']) ?></a></div>
                <?php endif; ?>
                <?php if ($w['converted_to_invoice_id']): ?>
                  <div><a href="quotation-new.php?inv_id=<?= (int)$w['converted_to_invoice_id'] ?>" class="text-navy fw-semibold"><?= htmlspecialchars($w['invoice_number'] ?: 'Invoice #'.$w['converted_to_invoice_id']) ?></a></div>
                <?php endif; ?>
                <?php if (!$w['converted_to_quotation_id'] && !$w['converted_to_invoice_id']): ?>
                  <span class="text-muted">—</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="d-flex flex-wrap gap-1">
                  <a href="work-order-new.php?id=<?= (int)$w['id'] ?>" class="btn-action view" title="<?= $w['status']==='draft'?'View / Edit':'View Work Order' ?>">
                    <i class="fas fa-eye"></i>
                  </a>
                  <?php if ($w['status'] === 'draft'): ?>
                    <a href="work-order-new.php?id=<?= (int)$w['id'] ?>" class="btn-action edit" title="Edit Draft">
                      <i class="fas fa-edit"></i>
                    </a>
                    <button type="button" class="btn-action pdf btn-finalise" data-id="<?= (int)$w['id'] ?>" data-no="<?= htmlspecialchars($w['work_order_number']) ?>" title="Finalise Work Order">
                      <i class="fas fa-lock"></i>
                    </button>
                    <button type="button" class="btn-action delete btn-delete" data-id="<?= (int)$w['id'] ?>" data-no="<?= htmlspecialchars($w['work_order_number']) ?>" title="Delete Draft">
                      <i class="fas fa-trash"></i>
                    </button>
                  <?php endif; ?>
                  <?php if ($w['status'] === 'finalised' && !$w['converted_to_quotation_id']): ?>
                    <a href="quotation-new.php?from_work_order=<?= (int)$w['id'] ?>" class="btn-action edit" title="Create Quotation">
                      <i class="fas fa-file-alt"></i>
                    </a>
                  <?php endif; ?>
                  <?php if (in_array($w['status'], ['finalised', 'quoted'], true) && !$w['converted_to_invoice_id']): ?>
                    <a href="quotation-new.php?doc_type=invoice&from_work_order=<?= (int)$w['id'] ?>" class="btn-action pdf" title="Create Tax Invoice">
                      <i class="fas fa-file-invoice-dollar"></i>
                    </a>
                  <?php endif; ?>
                </div>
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
  $('#woTable').DataTable({order:[[0,'desc']],pageLength:25});
  $('#sidebarToggle').on('click',function(){ $('.admin-sidebar').toggleClass('open'); });

  $(document).on('click','.btn-finalise',function(){
    const no = $(this).data('no');
    if(!confirm('Finalise Work Order ' + no + '? This will lock the 1-1 piece rates so it can be converted to a Quotation or Tax Invoice.')) return;
    $.post('work-orders.php',{action:'finalise',id:$(this).data('id')},function(res){
      if(res.status==='success'){ alert(res.message); location.reload(); }
      else alert(res.message);
    },'json');
  });

  $(document).on('click','.btn-delete',function(){
    if(!confirm('Delete Draft Work Order ' + $(this).data('no') + '? This cannot be undone.')) return;
    $.post('work-orders.php',{action:'delete',id:$(this).data('id')},function(res){
      if(res.status==='success') location.reload();
      else alert(res.message);
    },'json');
  });
});
</script>
</body></html>
