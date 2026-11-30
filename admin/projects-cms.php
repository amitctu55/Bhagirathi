<?php
require_once 'auth.php';
$pdo = get_pdo();

// ── AJAX handlers ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id    = (int)($_POST['id'] ?? 0);
        $title = sanitize_input($_POST['title'] ?? '');
        if (!$title) send_json_response('error','Title required');

        $data = [
            $title,
            sanitize_input($_POST['client_name']     ?? ''),
            sanitize_input($_POST['project_scope']   ?? ''),
            sanitize_input($_POST['location']        ?? ''),
            sanitize_input($_POST['start_date']      ?? null) ?: null,
            sanitize_input($_POST['completion_date'] ?? null) ?: null,
            sanitize_input($_POST['status']          ?? 'ongoing'),
            sanitize_input($_POST['description']     ?? ''),
            sanitize_input($_POST['outcomes']        ?? ''),
            (int)($_POST['featured']    ?? 0),
            (int)($_POST['sort_order']  ?? 0),
        ];

        $imagePath = null;
        if (!empty($_FILES['project_image']['name']) && $_FILES['project_image']['error'] === UPLOAD_ERR_OK) {
            $ext = validate_uploaded_image($_FILES['project_image']['tmp_name'], $_FILES['project_image']['name'], (int)$_FILES['project_image']['size']);
            if ($ext) {
                $dir = dirname(__DIR__).'/uploads/projects';
                ensure_upload_dir($dir);
                $fname = 'proj_'.time().'_'.bin2hex(random_bytes(4)).'.'.$ext;
                if (move_uploaded_file($_FILES['project_image']['tmp_name'], $dir.'/'.$fname)) {
                    $imagePath = 'uploads/projects/'.$fname;
                }
            }
        }

        if ($id) {
            $sql = "UPDATE projects SET title=?,client_name=?,project_scope=?,location=?,start_date=?,completion_date=?,status=?,description=?,outcomes=?,featured=?,sort_order=?";
            $params = $data;
            if ($imagePath) { $sql .= ",image_path=?"; $params[] = $imagePath; }
            $pdo->prepare($sql." WHERE id=?")->execute([...$params,$id]);
        } else {
            $data[] = $imagePath;
            $pdo->prepare("INSERT INTO projects (title,client_name,project_scope,location,start_date,completion_date,status,description,outcomes,featured,sort_order,image_path,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())")->execute($data);
        }
        send_json_response('success','Project saved');
    }

    if ($action === 'delete') {
        $pdo->prepare("DELETE FROM projects WHERE id=?")->execute([(int)$_POST['id']]);
        send_json_response('success','Deleted');
    }

    if ($action === 'toggle_featured') {
        $row = $pdo->prepare("SELECT featured FROM projects WHERE id=?");
        $row->execute([(int)$_POST['id']]); $r = $row->fetch();
        $pdo->prepare("UPDATE projects SET featured=? WHERE id=?")->execute([$r['featured']?0:1,(int)$_POST['id']]);
        send_json_response('success','ok');
    }

    if ($action === 'get') {
        $row = $pdo->prepare("SELECT * FROM projects WHERE id=?");
        $row->execute([(int)$_POST['id']]);
        send_json_response('success','ok',$row->fetch());
    }
}

$projects = $pdo->query("SELECT * FROM projects ORDER BY sort_order,id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Projects CMS | Bhagirathi Admin</title>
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
  <div class="topbar-title">Projects Manager</div>
  <div class="topbar-actions">
    <button class="btn-admin-primary" data-bs-toggle="offcanvas" data-bs-target="#projOffcanvas"><i class="fas fa-plus"></i> Add Project</button>
  </div>
</div>
<div class="admin-content">

  <!-- Summary -->
  <?php
    $total     = count($projects);
    $completed = count(array_filter($projects, fn($p)=>$p['status']==='completed'));
    $ongoing   = $total - $completed;
    $featured  = count(array_filter($projects, fn($p)=>$p['featured']));
  ?>
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="kpi-card navy"><div class="kpi-icon navy"><i class="fas fa-hard-hat"></i></div>
      <div><div class="kpi-label">Total</div><div class="kpi-value"><?= $total ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card teal"><div class="kpi-icon teal"><i class="fas fa-check-double"></i></div>
      <div><div class="kpi-label">Completed</div><div class="kpi-value"><?= $completed ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card gold"><div class="kpi-icon gold"><i class="fas fa-tools"></i></div>
      <div><div class="kpi-label">Ongoing</div><div class="kpi-value"><?= $ongoing ?></div></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card green"><div class="kpi-icon green"><i class="fas fa-star"></i></div>
      <div><div class="kpi-label">Featured</div><div class="kpi-value"><?= $featured ?></div></div></div></div>
  </div>

  <div class="admin-card">
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table id="projTable" class="admin-table w-100">
          <thead><tr><th>#</th><th>Thumbnail</th><th>Title</th><th>Client</th><th>Status</th><th>Completion</th><th>Featured</th><th>Actions</th></tr></thead>
          <tbody>
            <?php foreach ($projects as $i=>$proj): ?>
            <tr>
              <td><?= $i+1 ?></td>
              <td>
                <?php if ($proj['image_path']): ?>
                <img src="../<?= htmlspecialchars($proj['image_path']) ?>" style="width:60px;height:40px;object-fit:cover;border-radius:4px;">
                <?php else: ?>
                <div style="width:60px;height:40px;background:linear-gradient(135deg,var(--navy),var(--teal));border-radius:4px;"></div>
                <?php endif; ?>
              </td>
              <td><strong><?= htmlspecialchars($proj['title']) ?></strong><br>
                <small class="text-muted"><?= htmlspecialchars(substr($proj['project_scope']??'',0,40)) ?></small></td>
              <td><?= htmlspecialchars($proj['client_name']??'—') ?></td>
              <td><span class="badge-status <?= $proj['status']==='completed'?'badge-paid':'badge-partial' ?>"><?= ucfirst($proj['status']) ?></span></td>
              <td><?= $proj['completion_date']?date('d M Y',strtotime($proj['completion_date'])):'—' ?></td>
              <td>
                <button class="btn-action <?= $proj['featured']?'edit':'view' ?> btn-feat" data-id="<?= $proj['id'] ?>" title="<?= $proj['featured']?'Featured':'Not Featured' ?>">
                  <i class="fas fa-star"></i>
                </button>
              </td>
              <td>
                <button class="btn-action edit btn-edit" data-id="<?= $proj['id'] ?>"><i class="fas fa-edit"></i></button>
                <button class="btn-action delete btn-del" data-id="<?= $proj['id'] ?>" data-name="<?= htmlspecialchars($proj['title']) ?>"><i class="fas fa-trash"></i></button>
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

<!-- Offcanvas -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="projOffcanvas" style="width:560px;">
  <div class="offcanvas-header" style="background:var(--navy);color:white;">
    <h5 class="offcanvas-title"><i class="fas fa-hard-hat me-2"></i><span id="proj-oc-title">Add Project</span></h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body">
    <form id="projForm" enctype="multipart/form-data">
      <input type="hidden" id="proj-id" name="id"><input type="hidden" name="action" value="save">
      <div class="row g-3">
        <div class="col-12"><label class="admin-form-label">Project Title <span class="text-danger">*</span></label>
          <input type="text" name="title" id="p-title" class="admin-form-control" required></div>
        <div class="col-md-6"><label class="admin-form-label">Client Name</label>
          <input type="text" name="client_name" id="p-client" class="admin-form-control"></div>
        <div class="col-md-6"><label class="admin-form-label">Location</label>
          <input type="text" name="location" id="p-location" class="admin-form-control" placeholder="City, State"></div>
        <div class="col-12"><label class="admin-form-label">Project Scope</label>
          <input type="text" name="project_scope" id="p-scope" class="admin-form-control"></div>
        <div class="col-md-4"><label class="admin-form-label">Start Date</label>
          <input type="date" name="start_date" id="p-start" class="admin-form-control"></div>
        <div class="col-md-4"><label class="admin-form-label">Completion Date</label>
          <input type="date" name="completion_date" id="p-end" class="admin-form-control"></div>
        <div class="col-md-4"><label class="admin-form-label">Status</label>
          <select name="status" id="p-status" class="admin-form-control">
            <option value="ongoing">Ongoing</option><option value="completed">Completed</option>
          </select></div>
        <div class="col-12"><label class="admin-form-label">Description</label>
          <textarea name="description" id="p-desc" class="admin-form-control" rows="3"></textarea></div>
        <div class="col-12"><label class="admin-form-label">Key Outcomes</label>
          <textarea name="outcomes" id="p-outcomes" class="admin-form-control" rows="2"></textarea></div>
        <div class="col-md-8"><label class="admin-form-label">Project Image</label>
          <input type="file" name="project_image" class="admin-form-control" accept=".jpg,.jpeg,.png,.webp">
          <div id="p-img-preview" class="mt-2"></div></div>
        <div class="col-md-4">
          <div class="mb-2"><label class="admin-form-label">Sort Order</label>
            <input type="number" name="sort_order" id="p-sort" class="admin-form-control" value="0"></div>
          <div class="form-check mt-3">
            <input type="checkbox" name="featured" id="p-feat" value="1" class="form-check-input">
            <label for="p-feat" class="form-check-label admin-form-label">Featured on homepage</label>
          </div>
        </div>
      </div>
      <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn-admin-primary flex-fill"><i class="fas fa-save me-1"></i>Save Project</button>
        <button type="button" class="btn-admin-secondary" data-bs-dismiss="offcanvas">Cancel</button>
      </div>
      <div id="proj-msg" class="mt-2"></div>
    </form>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script>
$(function(){
  $('#projTable').DataTable({order:[[0,'asc']],pageLength:25});
  $('#sidebarToggle').on('click',function(){ $('.admin-sidebar').toggleClass('open'); });

  // Image preview
  $('input[name=project_image]').on('change',function(){
    const f=this.files[0];
    if(f){ const url=URL.createObjectURL(f); $('#p-img-preview').html(`<img src="${url}" style="max-height:80px;border-radius:4px;">`); }
  });

  // Edit
  $(document).on('click','.btn-edit',function(){
    $.post('projects-cms.php',{action:'get',id:$(this).data('id')},function(res){
      if(res.status==='success'){
        const d=res.data;
        $('#proj-id').val(d.id); $('#p-title').val(d.title); $('#p-client').val(d.client_name);
        $('#p-location').val(d.location); $('#p-scope').val(d.project_scope);
        $('#p-start').val(d.start_date); $('#p-end').val(d.completion_date);
        $('#p-status').val(d.status); $('#p-desc').val(d.description);
        $('#p-outcomes').val(d.outcomes); $('#p-sort').val(d.sort_order);
        $('#p-feat').prop('checked',d.featured==1);
        if(d.image_path) $('#p-img-preview').html(`<img src="../${d.image_path}" style="max-height:60px;border-radius:4px;">`);
        $('#proj-oc-title').text('Edit Project');
        new bootstrap.Offcanvas('#projOffcanvas').show();
      }
    },'json');
  });

  // Featured toggle
  $(document).on('click','.btn-feat',function(){
    $.post('projects-cms.php',{action:'toggle_featured',id:$(this).data('id')},function(){ location.reload(); },'json');
  });

  // Delete
  $(document).on('click','.btn-del',function(){
    if(!confirm('Delete "'+$(this).data('name')+'"?')) return;
    $.post('projects-cms.php',{action:'delete',id:$(this).data('id')},function(){ location.reload(); },'json');
  });

  // Submit (use FormData for file upload)
  $('#projForm').on('submit',function(e){
    e.preventDefault();
    const fd=new FormData(this);
    $.ajax({url:'projects-cms.php',type:'POST',data:fd,processData:false,contentType:false,success:function(res){
      if(res.status==='success'){ bootstrap.Offcanvas.getInstance('#projOffcanvas')?.hide(); location.reload(); }
      else $('#proj-msg').html('<div class="alert alert-danger">'+res.message+'</div>');
    },dataType:'json'});
  });

  document.getElementById('projOffcanvas').addEventListener('hidden.bs.offcanvas',function(){
    $('#proj-id').val(''); $('#projForm')[0].reset(); $('#p-img-preview').html(''); $('#proj-oc-title').text('Add Project');
  });
});
</script>
</body></html>
