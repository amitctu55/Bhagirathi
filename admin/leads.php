<?php
require_once 'auth.php';
$pdo = get_pdo();

// ── AJAX handlers ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_status') {
        $id = (int)$_POST['id'];
        $status = sanitize_input($_POST['status']);
        if (!in_array($status,['new','contacted','quoted','closed'])) send_json_response('error','Invalid status');
        $pdo->prepare("UPDATE inquiries SET status=? WHERE id=?")->execute([$status,$id]);
        send_json_response('success','Status updated');
    }

    if ($action === 'convert_client') {
        $id  = (int)$_POST['id'];
        $row = $pdo->prepare("SELECT * FROM inquiries WHERE id=?");
        $row->execute([$id]); $lead = $row->fetch();
        if (!$lead) send_json_response('error','Lead not found');
        $stmt = $pdo->prepare("INSERT INTO clients (business_name,contact_person,phone,email,billing_city,client_type,created_at,updated_at) VALUES (?,?,?,?,?,?,NOW(),NOW())");
        $stmt->execute([$lead['company_name']??$lead['name'],$lead['name'],$lead['phone'],$lead['email'],'','B2C']);
        $clientId = $pdo->lastInsertId();
        $pdo->prepare("UPDATE inquiries SET status='closed',converted_to_client_id=? WHERE id=?")->execute([$clientId,$id]);
        send_json_response('success','Converted to client', ['client_id'=>$clientId]);
    }

    if ($action === 'get') {
        $id = (int)$_POST['id'];
        $row = $pdo->prepare("SELECT * FROM inquiries WHERE id=?");
        $row->execute([$id]);
        send_json_response('success','ok', $row->fetch());
    }
}

// ── Fetch leads ────────────────────────────────────────────────
$filter = sanitize_input($_GET['status'] ?? 'all');
$sql = "SELECT * FROM inquiries";
$params = [];
if ($filter !== 'all') { $sql .= " WHERE status=?"; $params[] = $filter; }
$sql .= " ORDER BY created_at DESC";
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$leads = $stmt->fetchAll();

$counts = [];
foreach (['all','new','contacted','quoted','closed'] as $s) {
    $c = $pdo->prepare("SELECT COUNT(*) FROM inquiries".($s!=='all'?" WHERE status=?":""));
    $c->execute($s!=='all'?[$s]:[]);
    $counts[$s] = $c->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Leads & Inquiries | Bhagirathi Admin</title>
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
  <div class="topbar-title">Leads & Inquiries Inbox</div>
</div>
<div class="admin-content">

  <!-- KPI strip -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="kpi-card gold"><div class="kpi-icon gold"><i class="fas fa-star"></i></div>
      <div><div class="kpi-label">New</div><div class="kpi-value"><?= $counts['new'] ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card teal"><div class="kpi-icon teal"><i class="fas fa-phone"></i></div>
      <div><div class="kpi-label">Contacted</div><div class="kpi-value"><?= $counts['contacted'] ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card navy"><div class="kpi-icon navy"><i class="fas fa-file-alt"></i></div>
      <div><div class="kpi-label">Quoted</div><div class="kpi-value"><?= $counts['quoted'] ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card green"><div class="kpi-icon green"><i class="fas fa-check"></i></div>
      <div><div class="kpi-label">Closed</div><div class="kpi-value"><?= $counts['closed'] ?></div></div></div></div>
  </div>

  <!-- Filter tabs -->
  <div class="admin-card mb-4">
    <div class="admin-card-body py-2">
      <div class="d-flex flex-wrap gap-2">
        <?php foreach (['all'=>'All','new'=>'New','contacted'=>'Contacted','quoted'=>'Quoted','closed'=>'Closed'] as $k=>$l): ?>
        <a href="?status=<?= $k ?>" class="btn-action <?= $filter===$k?'edit':'view' ?>">
          <?= $l ?> <span class="badge bg-secondary ms-1"><?= $counts[$k] ?></span>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="admin-card">
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table id="leadsTable" class="admin-table w-100">
          <thead><tr>
            <th>Name</th><th>Company</th><th>Phone</th><th>Email</th>
            <th>Service</th><th>Source</th><th>Status</th><th>Date</th><th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($leads as $lead): ?>
            <tr>
              <td><strong><?= htmlspecialchars($lead['name']) ?></strong></td>
              <td><?= htmlspecialchars($lead['company_name']??'—') ?></td>
              <td><a href="tel:<?= htmlspecialchars($lead['phone']) ?>" class="text-teal"><?= htmlspecialchars($lead['phone']) ?></a></td>
              <td><?= htmlspecialchars($lead['email']??'—') ?></td>
              <td><?= htmlspecialchars(substr($lead['service_required']??'—',0,30)) ?></td>
              <td><span class="badge-status <?= $lead['source']==='quote-modal'?'badge-converted':'badge-sent' ?>"><?= htmlspecialchars($lead['source']??'web') ?></span></td>
              <td>
                <select class="admin-form-control status-select" data-id="<?= $lead['id'] ?>" style="font-size:.78rem;padding:.25rem .5rem;">
                  <?php foreach (['new','contacted','quoted','closed'] as $s): ?>
                  <option value="<?= $s ?>" <?= $lead['status']===$s?'selected':'' ?>><?= ucfirst($s) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><?= date('d M Y', strtotime($lead['created_at'])) ?></td>
              <td>
                <button class="btn-action view btn-view-lead" data-id="<?= $lead['id'] ?>" title="View"><i class="fas fa-eye"></i></button>
                <?php if (!$lead['converted_to_client_id']): ?>
                <button class="btn-action edit btn-convert-lead" data-id="<?= $lead['id'] ?>" title="Convert to Client"><i class="fas fa-user-plus"></i></button>
                <?php endif; ?>
                <a href="quotation-new.php?prefill_lead=<?= $lead['id'] ?>" class="btn-action pdf" title="Create Quotation"><i class="fas fa-file-alt"></i></a>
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

<!-- View Lead Modal -->
<div class="modal fade" id="leadModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:520px;">
    <div class="modal-content border-0 rounded-4 shadow-lg">
      <div class="modal-header" style="background:var(--navy);color:white;border-radius:1rem 1rem 0 0;">
        <h5 class="modal-title"><i class="fas fa-inbox me-2"></i>Lead Details</h5>
        <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4" id="leadModalBody">Loading…</div>
    </div>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script>
$(function(){
  $('#leadsTable').DataTable({order:[[7,'desc']],pageLength:25});
  $('#sidebarToggle').on('click',function(){ $('.admin-sidebar').toggleClass('open'); });

  // Status change
  $(document).on('change','.status-select',function(){
    $.post('leads.php',{action:'update_status',id:$(this).data('id'),status:$(this).val()},function(res){
      if(res.status!=='success') alert(res.message);
    },'json');
  });

  // View lead
  $(document).on('click','.btn-view-lead',function(){
    $.post('leads.php',{action:'get',id:$(this).data('id')},function(res){
      if(res.status==='success'){
        const d=res.data;
        $('#leadModalBody').html(`
          <div class="row g-3">
            <div class="col-6"><strong>Name:</strong><br>${d.name}</div>
            <div class="col-6"><strong>Company:</strong><br>${d.company_name||'—'}</div>
            <div class="col-6"><strong>Phone:</strong><br><a href="tel:${d.phone}">${d.phone}</a></div>
            <div class="col-6"><strong>Email:</strong><br>${d.email||'—'}</div>
            <div class="col-12"><strong>Service Required:</strong><br>${d.service_required||'—'}</div>
            <div class="col-12"><strong>Message:</strong><br><div class="p-2 rounded" style="background:#F8FAFC;">${d.message||'—'}</div></div>
            <div class="col-6"><strong>Source:</strong><br>${d.source||'—'}</div>
            <div class="col-6"><strong>Date:</strong><br>${d.created_at}</div>
          </div>`);
        new bootstrap.Modal('#leadModal').show();
      }
    },'json');
  });

  // Convert to client
  $(document).on('click','.btn-convert-lead',function(){
    if(!confirm('Convert this lead to a Client record?')) return;
    $.post('leads.php',{action:'convert_client',id:$(this).data('id')},function(res){
      if(res.status==='success'){ alert(res.message+' — redirecting to Clients...'); location.href='clients.php'; }
      else alert(res.message);
    },'json');
  });
});
</script>
</body></html>
