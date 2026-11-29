<?php
require_once 'auth.php';
$pdo = get_pdo();

// ── AJAX handlers ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id   = (int)($_POST['id'] ?? 0);
        $data = [
            sanitize_input($_POST['title']            ?? ''),
            sanitize_input($_POST['icon_class']       ?? 'fas fa-cog'),
            sanitize_input($_POST['short_description']?? ''),
            sanitize_input($_POST['full_description'] ?? ''),
            sanitize_input($_POST['key_deliverables'] ?? ''),
            (int)($_POST['sort_order'] ?? 0),
            sanitize_input($_POST['status'] ?? 'active'),
        ];
        if (!$data[0]) send_json_response('error','Title required');
        if ($id) {
            $pdo->prepare("UPDATE services SET title=?,icon_class=?,short_description=?,full_description=?,key_deliverables=?,sort_order=?,status=? WHERE id=?")->execute([...$data,$id]);
        } else {
            $pdo->prepare("INSERT INTO services (title,icon_class,short_description,full_description,key_deliverables,sort_order,status,created_at) VALUES (?,?,?,?,?,?,?,NOW())")->execute($data);
        }
        send_json_response('success','Service saved');
    }

    if ($action === 'delete') {
        $pdo->prepare("DELETE FROM services WHERE id=?")->execute([(int)$_POST['id']]);
        send_json_response('success','Deleted');
    }

    if ($action === 'toggle') {
        $row = $pdo->prepare("SELECT status FROM services WHERE id=?");
        $row->execute([(int)$_POST['id']]); $r = $row->fetch();
        $newStatus = $r['status']==='active' ? 'inactive' : 'active';
        $pdo->prepare("UPDATE services SET status=? WHERE id=?")->execute([$newStatus,(int)$_POST['id']]);
        send_json_response('success',$newStatus,['status'=>$newStatus]);
    }

    if ($action === 'reorder') {
        $ids = explode(',', sanitize_input($_POST['ids'] ?? ''));
        foreach ($ids as $i => $id) {
            $pdo->prepare("UPDATE services SET sort_order=? WHERE id=?")->execute([$i+1,(int)$id]);
        }
        send_json_response('success','Reordered');
    }

    if ($action === 'get') {
        $row = $pdo->prepare("SELECT * FROM services WHERE id=?");
        $row->execute([(int)$_POST['id']]);
        send_json_response('success','ok',$row->fetch());
    }
}

$services = $pdo->query("SELECT * FROM services ORDER BY sort_order,id")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Services CMS | Bhagirathi Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="assets/css/admin.css" rel="stylesheet">
<style>
.service-row { cursor:grab; }
.service-row:active { cursor:grabbing; opacity:.7; }
</style>
</head>
<body>
<div class="admin-wrapper">
<?php include 'partials/sidebar.php'; ?>
<div class="admin-main">
<div class="admin-topbar">
  <button class="btn-action view me-2 d-lg-none" id="sidebarToggle"><i class="fas fa-bars"></i></button>
  <div class="topbar-title">Services Manager</div>
  <div class="topbar-actions">
    <button class="btn-admin-primary" data-bs-toggle="offcanvas" data-bs-target="#svcOffcanvas"><i class="fas fa-plus"></i> Add Service</button>
  </div>
</div>
<div class="admin-content">
  <div class="admin-card">
    <div class="admin-card-header"><h6><i class="fas fa-cogs"></i> All Services <small class="text-muted fw-normal">(drag rows to reorder)</small></h6></div>
    <div class="admin-card-body p-0">
      <table class="admin-table w-100">
        <thead><tr><th style="width:30px;"></th><th>Icon</th><th>Title</th><th>Short Description</th><th>Sort</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody id="services-tbody">
          <?php foreach ($services as $svc): ?>
          <tr class="service-row" data-id="<?= $svc['id'] ?>">
            <td class="text-center text-muted"><i class="fas fa-grip-vertical"></i></td>
            <td><i class="<?= htmlspecialchars($svc['icon_class']) ?> fa-lg" style="color:var(--teal);"></i></td>
            <td><strong><?= htmlspecialchars($svc['title']) ?></strong></td>
            <td><?= htmlspecialchars(substr($svc['short_description']??'',0,60)) ?>...</td>
            <td><?= $svc['sort_order'] ?></td>
            <td>
              <span class="badge-status <?= $svc['status']==='active'?'badge-paid':'badge-draft' ?> btn-toggle" style="cursor:pointer;" data-id="<?= $svc['id'] ?>">
                <?= ucfirst($svc['status']) ?>
              </span>
            </td>
            <td>
              <button class="btn-action edit btn-edit" data-id="<?= $svc['id'] ?>"><i class="fas fa-edit"></i></button>
              <button class="btn-action delete btn-del" data-id="<?= $svc['id'] ?>" data-name="<?= htmlspecialchars($svc['title']) ?>"><i class="fas fa-trash"></i></button>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (!$services): ?>
          <tr><td colspan="7" class="text-center py-4 text-muted">No services yet. Click "Add Service" to begin.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
</div>
</div>

<!-- Offcanvas -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="svcOffcanvas" style="width:520px;">
  <div class="offcanvas-header" style="background:var(--navy);color:white;">
    <h5 class="offcanvas-title"><i class="fas fa-cog me-2"></i><span id="svc-title">Add Service</span></h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body">
    <form id="svcForm">
      <input type="hidden" id="svc-id" name="id"><input type="hidden" name="action" value="save">
      <div class="mb-3"><label class="admin-form-label">Title <span class="text-danger">*</span></label>
        <input type="text" name="title" id="f-title" class="admin-form-control" required></div>
      <div class="row g-3 mb-3">
        <div class="col-7"><label class="admin-form-label">Icon Class (Font Awesome)</label>
          <input type="text" name="icon_class" id="f-icon" class="admin-form-control" placeholder="fas fa-hard-hat">
          <small class="text-muted">Preview: <i id="icon-preview" class="fas fa-cog ms-1"></i></small></div>
        <div class="col-3"><label class="admin-form-label">Sort Order</label>
          <input type="number" name="sort_order" id="f-sort" class="admin-form-control" value="0"></div>
        <div class="col-2"><label class="admin-form-label">Status</label>
          <select name="status" id="f-status" class="admin-form-control">
            <option value="active">Active</option><option value="inactive">Inactive</option>
          </select></div>
      </div>
      <div class="mb-3"><label class="admin-form-label">Short Description</label>
        <input type="text" name="short_description" id="f-short" class="admin-form-control" placeholder="One-line summary"></div>
      <div class="mb-3"><label class="admin-form-label">Full Description</label>
        <textarea name="full_description" id="f-full" class="admin-form-control" rows="3"></textarea></div>
      <div class="mb-3"><label class="admin-form-label">Key Deliverables (one per line)</label>
        <textarea name="key_deliverables" id="f-deliv" class="admin-form-control" rows="4" placeholder="Site survey & feasibility&#10;Material procurement&#10;Project reporting"></textarea></div>
      <div class="d-flex gap-2">
        <button type="submit" class="btn-admin-primary flex-fill"><i class="fas fa-save me-1"></i>Save</button>
        <button type="button" class="btn-admin-secondary" data-bs-dismiss="offcanvas">Cancel</button>
      </div>
      <div id="svc-msg" class="mt-2"></div>
    </form>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
<script>
$(function(){
  $('#sidebarToggle').on('click',function(){ $('.admin-sidebar').toggleClass('open'); });

  // Icon preview
  $('#f-icon').on('input',function(){ $('#icon-preview').attr('class',$(this).val()||'fas fa-cog'); });

  // Sortable
  Sortable.create(document.getElementById('services-tbody'),{
    animation:150,
    onEnd() {
      const ids=[...document.querySelectorAll('.service-row')].map(r=>r.dataset.id).join(',');
      $.post('services-cms.php',{action:'reorder',ids});
    }
  });

  // Edit
  $(document).on('click','.btn-edit',function(){
    $.post('services-cms.php',{action:'get',id:$(this).data('id')},function(res){
      if(res.status==='success'){
        const d=res.data;
        $('#svc-id').val(d.id);
        $('#f-title').val(d.title); $('#f-icon').val(d.icon_class);
        $('#f-short').val(d.short_description); $('#f-full').val(d.full_description);
        $('#f-deliv').val(d.key_deliverables); $('#f-sort').val(d.sort_order);
        $('#f-status').val(d.status); $('#icon-preview').attr('class',d.icon_class);
        $('#svc-title').text('Edit Service');
        new bootstrap.Offcanvas('#svcOffcanvas').show();
      }
    },'json');
  });

  // Toggle status
  $(document).on('click','.btn-toggle',function(){
    $.post('services-cms.php',{action:'toggle',id:$(this).data('id')},function(res){
      location.reload();
    },'json');
  });

  // Delete
  $(document).on('click','.btn-del',function(){
    if(!confirm('Delete "'+$(this).data('name')+'"?')) return;
    $.post('services-cms.php',{action:'delete',id:$(this).data('id')},function(res){ location.reload(); },'json');
  });

  // Form submit
  $('#svcForm').on('submit',function(e){
    e.preventDefault();
    $.post('services-cms.php',$(this).serialize(),function(res){
      if(res.status==='success'){ bootstrap.Offcanvas.getInstance('#svcOffcanvas')?.hide(); location.reload(); }
      else $('#svc-msg').html('<div class="alert alert-danger mt-2">'+res.message+'</div>');
    },'json');
  });

  // Reset on hidden
  document.getElementById('svcOffcanvas').addEventListener('hidden.bs.offcanvas',function(){
    $('#svc-id').val(''); $('#svcForm')[0].reset(); $('#svc-title').text('Add Service');
  });
});
</script>
</body></html>
