<?php
require_once 'auth.php';
$pdo = get_pdo();

// ── AJAX handlers ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'upload') {
        $category = sanitize_input($_POST['category'] ?? 'operations');
        $title    = sanitize_input($_POST['title']    ?? '');
        $caption  = sanitize_input($_POST['caption']  ?? '');
        $sort     = (int)($_POST['sort_order'] ?? 0);
        $uploaded = 0;

        if (!empty($_FILES['gallery_images']['name'][0])) {
            $files = $_FILES['gallery_images'];
            $count = count($files['name']);
            for ($i = 0; $i < $count; $i++) {
                if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
                $ext = validate_uploaded_image($files['tmp_name'][$i], $files['name'][$i], (int)$files['size'][$i]);
                if (!$ext) continue;
                $dir = dirname(__DIR__).'/uploads/gallery';
                ensure_upload_dir($dir);
                $fname = 'gallery_'.time().'_'.$i.'_'.bin2hex(random_bytes(4)).'.'.$ext;
                if (move_uploaded_file($files['tmp_name'][$i], $dir.'/'.$fname)) {
                    $pdo->prepare("INSERT INTO gallery (title,image_path,category,caption,sort_order,status,created_at) VALUES (?,?,?,?,?,'active',NOW())")
                        ->execute([$title ?: pathinfo($files['name'][$i],PATHINFO_FILENAME), 'uploads/gallery/'.$fname, $category, $caption, $sort]);
                    $uploaded++;
                }
            }
        }
        send_json_response('success',$uploaded.' image(s) uploaded', ['count'=>$uploaded]);
    }

    if ($action === 'delete') {
        $id  = (int)$_POST['id'];
        $row = $pdo->prepare("SELECT image_path FROM gallery WHERE id=?");
        $row->execute([$id]); $r = $row->fetch();
        if ($r && $r['image_path'] && file_exists(dirname(__DIR__).'/'.$r['image_path'])) {
            @unlink(dirname(__DIR__).'/'.$r['image_path']);
        }
        $pdo->prepare("DELETE FROM gallery WHERE id=?")->execute([$id]);
        send_json_response('success','Deleted');
    }

    if ($action === 'update_cat') {
        $pdo->prepare("UPDATE gallery SET category=? WHERE id=?")->execute([sanitize_input($_POST['category']),(int)$_POST['id']]);
        send_json_response('success','Updated');
    }
}

// ── Fetch gallery ──────────────────────────────────────────────
$catFilter  = sanitize_input($_GET['cat'] ?? 'all');
$gallerySQL = "SELECT * FROM gallery";
$params     = [];
if ($catFilter !== 'all') { $gallerySQL .= " WHERE category=?"; $params[] = $catFilter; }
$gallerySQL .= " ORDER BY sort_order, created_at DESC";
$stmt = $pdo->prepare($gallerySQL); $stmt->execute($params);
$gallery = $stmt->fetchAll();

$cats = ['operations'=>'Operations','completed-sites'=>'Completed Sites','events'=>'Events','team-infrastructure'=>'Team & Infrastructure'];
$countAll = $pdo->query("SELECT COUNT(*) FROM gallery")->fetchColumn();
$countByCat = [];
foreach (array_keys($cats) as $c) {
    $countByCat[$c] = $pdo->prepare("SELECT COUNT(*) FROM gallery WHERE category=?")->execute([$c]) ? $pdo->query("SELECT COUNT(*) FROM gallery WHERE category='$c'")->fetchColumn() : 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Gallery CMS | Bhagirathi Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="assets/css/admin.css" rel="stylesheet">
<style>
.gallery-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(180px,1fr)); gap:1rem; }
.gallery-thumb { position:relative; border-radius:var(--radius-md); overflow:hidden; background:#E2E8F0; aspect-ratio:4/3; }
.gallery-thumb img { width:100%;height:100%;object-fit:cover; }
.gallery-thumb-overlay { position:absolute;inset:0;background:rgba(11,34,57,.7);opacity:0;transition:.2s;display:flex;align-items:center;justify-content:center;gap:.5rem; }
.gallery-thumb:hover .gallery-thumb-overlay { opacity:1; }
.gallery-thumb-info { padding:.5rem .6rem; background:#F8FAFC; }
.gallery-thumb-info .cat-badge { font-size:.68rem;font-weight:700;padding:.2em .6em;border-radius:50px;background:rgba(13,138,114,.12);color:var(--teal); }
.upload-zone { border:2px dashed #E2E8F0;border-radius:var(--radius-md);padding:2rem;text-align:center;cursor:pointer;transition:.2s; }
.upload-zone:hover,.upload-zone.dragover { border-color:var(--teal);background:rgba(13,138,114,.04); }
</style>
</head>
<body>
<div class="admin-wrapper">
<?php include 'partials/sidebar.php'; ?>
<div class="admin-main">
<div class="admin-topbar">
  <button class="btn-action view me-2 d-lg-none" id="sidebarToggle"><i class="fas fa-bars"></i></button>
  <div class="topbar-title">Gallery Manager</div>
  <div class="topbar-actions">
    <button class="btn-admin-primary" data-bs-toggle="modal" data-bs-target="#uploadModal"><i class="fas fa-upload me-1"></i>Upload Images</button>
  </div>
</div>
<div class="admin-content">

  <!-- Category filter tabs -->
  <div class="admin-card mb-4">
    <div class="admin-card-body py-2">
      <div class="d-flex flex-wrap gap-2">
        <a href="?cat=all" class="btn-action <?= $catFilter==='all'?'edit':'view' ?>">All <span class="badge bg-secondary ms-1"><?= $countAll ?></span></a>
        <?php foreach ($cats as $key=>$label): ?>
        <a href="?cat=<?= $key ?>" class="btn-action <?= $catFilter===$key?'edit':'view' ?>">
          <?= $label ?> <span class="badge bg-secondary ms-1"><?= $countByCat[$key] ?? 0 ?></span>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <?php if ($gallery): ?>
  <div class="gallery-grid">
    <?php foreach ($gallery as $img): ?>
    <div class="admin-card p-0 overflow-hidden">
      <div class="gallery-thumb">
        <img src="../<?= htmlspecialchars($img['image_path']) ?>" alt="<?= htmlspecialchars($img['title']) ?>" loading="lazy">
        <div class="gallery-thumb-overlay">
          <button class="btn-action delete btn-del" data-id="<?= $img['id'] ?>" style="background:rgba(239,68,68,.9);color:white;border-color:transparent;">
            <i class="fas fa-trash"></i>
          </button>
        </div>
      </div>
      <div class="gallery-thumb-info">
        <div class="fw-semibold text-truncate" style="font-size:.82rem;" title="<?= htmlspecialchars($img['title']) ?>"><?= htmlspecialchars($img['title']) ?></div>
        <select class="admin-form-control mt-1 cat-select" data-id="<?= $img['id'] ?>" style="font-size:.72rem;padding:.2rem .4rem;">
          <?php foreach ($cats as $key=>$label): ?>
          <option value="<?= $key ?>" <?= $img['category']===$key?'selected':'' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php else: ?>
  <div class="admin-card">
    <div class="admin-card-body text-center py-5">
      <i class="fas fa-images fa-3x mb-3 text-muted"></i>
      <h5 class="text-muted">No images yet</h5>
      <p class="text-muted mb-3">Upload your first gallery images to get started.</p>
      <button class="btn-admin-primary" data-bs-toggle="modal" data-bs-target="#uploadModal"><i class="fas fa-upload me-1"></i>Upload Images</button>
    </div>
  </div>
  <?php endif; ?>
</div>
</div>
</div>

<!-- Upload Modal -->
<div class="modal fade" id="uploadModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:520px;">
    <div class="modal-content border-0 rounded-4 shadow-lg">
      <div class="modal-header" style="background:var(--navy);color:white;border-radius:1rem 1rem 0 0;">
        <h5 class="modal-title"><i class="fas fa-upload me-2"></i>Upload Gallery Images</h5>
        <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body p-4">
        <div class="upload-zone mb-3" id="uploadZone" onclick="document.getElementById('gallery-files').click();">
          <i class="fas fa-cloud-upload-alt fa-2x text-muted mb-2"></i>
          <p class="mb-1 fw-semibold">Click to select images</p>
          <p class="text-muted" style="font-size:.82rem;">JPG, PNG, WebP — multiple files supported</p>
          <div id="file-preview" class="d-flex flex-wrap gap-2 justify-content-center mt-2"></div>
        </div>
        <input type="file" id="gallery-files" multiple accept=".jpg,.jpeg,.png,.webp,.gif" style="display:none;">

        <div class="row g-3">
          <div class="col-md-6">
            <label class="admin-form-label">Category</label>
            <select id="up-category" class="admin-form-control">
              <?php foreach ($cats as $key=>$label): ?>
              <option value="<?= $key ?>"><?= $label ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="admin-form-label">Caption (optional)</label>
            <input type="text" id="up-caption" class="admin-form-control" placeholder="Shared caption">
          </div>
        </div>
        <div id="upload-progress" class="mt-3 d-none">
          <div class="progress"><div class="progress-bar bg-teal" style="width:0%"></div></div>
          <small class="text-muted mt-1 d-block" id="upload-status">Uploading…</small>
        </div>
        <button class="btn-admin-primary w-100 mt-3" id="btn-upload"><i class="fas fa-upload me-1"></i>Upload</button>
      </div>
    </div>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(function(){
  $('#sidebarToggle').on('click',function(){ $('.admin-sidebar').toggleClass('open'); });

  // File selection preview
  $('#gallery-files').on('change',function(){
    const preview=$('#file-preview').empty();
    [...this.files].slice(0,6).forEach(f=>{
      const url=URL.createObjectURL(f);
      preview.append(`<img src="${url}" style="width:60px;height:45px;object-fit:cover;border-radius:4px;">`);
    });
    if(this.files.length>6) preview.append(`<div class="d-flex align-items-center text-muted">+${this.files.length-6} more</div>`);
  });

  // Drag & drop
  const zone=document.getElementById('uploadZone');
  zone.addEventListener('dragover',e=>{ e.preventDefault(); zone.classList.add('dragover'); });
  zone.addEventListener('dragleave',()=>zone.classList.remove('dragover'));
  zone.addEventListener('drop',e=>{
    e.preventDefault(); zone.classList.remove('dragover');
    document.getElementById('gallery-files').files=e.dataTransfer.files;
    $(document.getElementById('gallery-files')).trigger('change');
  });

  // Upload
  $('#btn-upload').on('click',function(){
    const files=document.getElementById('gallery-files').files;
    if(!files.length){ alert('Please select images first.'); return; }
    const fd=new FormData();
    fd.append('action','upload');
    fd.append('category',$('#up-category').val());
    fd.append('caption',$('#up-caption').val());
    [...files].forEach(f=>fd.append('gallery_images[]',f));
    $('#upload-progress').removeClass('d-none');
    $.ajax({url:'gallery-cms.php',type:'POST',data:fd,processData:false,contentType:false,
      xhr(){ const x=$.ajaxSettings.xhr(); x.upload.onprogress=function(e){ if(e.lengthComputable){ const p=Math.round(e.loaded/e.total*100); $('.progress-bar').css('width',p+'%'); $('#upload-status').text(p+'% uploaded…'); } }; return x; },
      success(res){
        if(res.status==='success'){ bootstrap.Modal.getInstance('#uploadModal').hide(); location.reload(); }
        else alert(res.message);
      },
      dataType:'json'
    });
  });

  // Category update
  $(document).on('change','.cat-select',function(){
    $.post('gallery-cms.php',{action:'update_cat',id:$(this).data('id'),category:$(this).val()});
  });

  // Delete
  $(document).on('click','.btn-del',function(){
    if(!confirm('Delete this image? This cannot be undone.')) return;
    $.post('gallery-cms.php',{action:'delete',id:$(this).data('id')},function(res){
      if(res.status==='success') location.reload();
    },'json');
  });
});
</script>
</body></html>
