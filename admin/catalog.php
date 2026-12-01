<?php
require_once 'auth.php';
$pdo = get_pdo();

// ── AJAX handlers ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id   = (int)($_POST['id'] ?? 0);
        $data = [
            sanitize_input($_POST['sku']          ?? ''),
            sanitize_input($_POST['item_name']    ?? ''),
            sanitize_input($_POST['category']     ?? 'General'),
            sanitize_input($_POST['description']  ?? ''),
            sanitize_input($_POST['hsn_sac_code'] ?? ''),
            sanitize_input($_POST['unit']         ?? 'Nos'),
            max(0, (float)($_POST['purchase_rate'] ?? 0)),
            max(0, (float)($_POST['default_rate']  ?? 0)),
            max(0, (float)($_POST['gst_rate']      ?? 18)),
            (float)($_POST['current_stock'] ?? 0),
            max(0, (float)($_POST['reorder_level'] ?? 5)),
            sanitize_input($_POST['item_type'] ?? 'service'),
            sanitize_input($_POST['status']    ?? 'active'),
        ];
        if (!$data[1]) { send_json_response('error','Item name required'); }
        if ($id) {
            $stmt = $pdo->prepare("UPDATE items_catalog SET sku=?,item_name=?,category=?,description=?,hsn_sac_code=?,unit=?,purchase_rate=?,default_rate=?,gst_rate=?,current_stock=?,reorder_level=?,item_type=?,status=? WHERE id=?");
            $stmt->execute([...$data, $id]);
            send_json_response('success','Item updated');
        } else {
            $stmt = $pdo->prepare("INSERT INTO items_catalog (sku,item_name,category,description,hsn_sac_code,unit,purchase_rate,default_rate,gst_rate,current_stock,reorder_level,item_type,status,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())");
            $stmt->execute($data);
            send_json_response('success','Item added', ['id' => $pdo->lastInsertId()]);
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM items_catalog WHERE id=?")->execute([$id]);
        send_json_response('success','Item deleted');
    }

    if ($action === 'get') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM items_catalog WHERE id=?");
        $stmt->execute([$id]);
        $itemRow = $stmt->fetch();
        if (!$itemRow) send_json_response('error', 'Item not found');
        send_json_response('success', 'ok', ['data' => $itemRow]);
    }
}

// ── Fetch all items ────────────────────────────────────────────
$items = $pdo->query("SELECT * FROM items_catalog ORDER BY item_name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Item Catalog | Bhagirathi Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="assets/css/admin.css" rel="stylesheet">
</head>
<body>
<div class="admin-wrapper">

<!-- SIDEBAR -->
<?php include 'partials/sidebar.php'; ?>

<div class="admin-main">
<!-- TOPBAR -->
<div class="admin-topbar">
  <button class="btn-action view me-2 d-lg-none" id="sidebarToggle"><i class="fas fa-bars"></i></button>
  <div class="topbar-title">Item / Service Catalog</div>
  <div class="topbar-actions">
    <button class="btn-admin-primary" data-bs-toggle="offcanvas" data-bs-target="#itemOffcanvas"><i class="fas fa-plus"></i> Add Item</button>
  </div>
</div>

<div class="admin-content">
  <!-- Summary -->
  <div class="row g-3 mb-4">
    <?php
    $totalItems    = count($items);
    $products      = count(array_filter($items, fn($i) => $i['item_type']==='product'));
    $services      = count(array_filter($items, fn($i) => $i['item_type']==='service'));
    $active        = count(array_filter($items, fn($i) => $i['status']==='active'));
    ?>
    <div class="col-6 col-md-3">
      <div class="kpi-card teal"><div class="kpi-icon teal"><i class="fas fa-boxes"></i></div>
        <div><div class="kpi-label">Total Items</div><div class="kpi-value"><?= $totalItems ?></div></div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="kpi-card navy"><div class="kpi-icon navy"><i class="fas fa-box"></i></div>
        <div><div class="kpi-label">Products</div><div class="kpi-value"><?= $products ?></div></div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="kpi-card gold"><div class="kpi-icon gold"><i class="fas fa-concierge-bell"></i></div>
        <div><div class="kpi-label">Services</div><div class="kpi-value"><?= $services ?></div></div></div>
    </div>
    <div class="col-6 col-md-3">
      <div class="kpi-card green"><div class="kpi-icon green"><i class="fas fa-check-circle"></i></div>
        <div><div class="kpi-label">Active</div><div class="kpi-value"><?= $active ?></div></div></div>
    </div>
  </div>

  <div class="admin-card">
    <div class="admin-card-header">
      <h6><i class="fas fa-list"></i> All Items</h6>
    </div>
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table id="catalogTable" class="admin-table w-100">
          <thead><tr>
            <th>#</th><th>SKU / Item Name</th><th>HSN/SAC</th><th>Unit</th>
            <th>Purchase / Sell</th><th>Stock</th><th>GST %</th><th>Type</th><th>Status</th><th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($items as $i => $item):
              $curStk = (float)($item['current_stock'] ?? 0);
              $reord  = (float)($item['reorder_level'] ?? 5);
              $isLow  = ($item['item_type'] === 'product' && $curStk <= $reord);
            ?>
            <tr>
              <td><?= $i+1 ?></td>
              <td>
                <?php if (!empty($item['sku'])): ?><code class="me-1"><?= htmlspecialchars($item['sku']) ?></code><?php endif; ?>
                <strong><?= htmlspecialchars($item['item_name']) ?></strong>
                <?php if (!empty($item['category'])): ?><span class="badge bg-light text-dark border ms-1"><?= htmlspecialchars($item['category']) ?></span><?php endif; ?>
                <?php if ($item['description']): ?>
                <br><small class="text-muted"><?= htmlspecialchars(substr($item['description'],0,60)) ?>...</small>
                <?php endif; ?>
              </td>
              <td><?= htmlspecialchars($item['hsn_sac_code'] ?? '—') ?></td>
              <td><?= htmlspecialchars($item['unit']) ?></td>
              <td style="font-size:.82rem;">
                <span class="text-muted">Buy:</span> <?= format_currency((float)($item['purchase_rate'] ?? 0)) ?><br>
                <span class="text-navy fw-semibold">Sell:</span> <?= format_currency($item['default_rate']) ?>
              </td>
              <td>
                <?php if ($item['item_type'] === 'product'): ?>
                  <span class="badge-status <?= $isLow ? 'badge-unpaid' : 'badge-paid' ?>">
                    <?= rtrim(rtrim(number_format($curStk, 2), '0'), '.') ?> <?= htmlspecialchars($item['unit']) ?>
                  </span>
                  <?php if ($isLow): ?><div class="text-danger" style="font-size:.7rem;">Low (Min <?= rtrim(rtrim(number_format($reord, 2), '0'), '.') ?>)</div><?php endif; ?>
                <?php else: ?>
                  <span class="text-muted">Service</span>
                <?php endif; ?>
              </td>
              <td><span class="badge-status badge-sent"><?= $item['gst_rate'] ?>%</span></td>
              <td><span class="badge-status <?= $item['item_type']==='product'?'badge-paid':'badge-converted' ?>">
                <?= ucfirst($item['item_type']) ?></span></td>
              <td><span class="badge-status <?= $item['status']==='active'?'badge-paid':'badge-draft' ?>">
                <?= ucfirst($item['status']) ?></span></td>
              <td>
                <button class="btn-action edit btn-edit" data-id="<?= $item['id'] ?>"><i class="fas fa-edit"></i></button>
                <button class="btn-action delete btn-delete" data-id="<?= $item['id'] ?>" data-name="<?= htmlspecialchars($item['item_name']) ?>"><i class="fas fa-trash"></i></button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div><!-- /content -->
</div><!-- /main -->
</div><!-- /wrapper -->

<!-- ADD/EDIT OFFCANVAS -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="itemOffcanvas" style="width:480px;">
  <div class="offcanvas-header" style="background:var(--navy);color:white;">
    <h5 class="offcanvas-title"><i class="fas fa-box me-2"></i><span id="offcanvas-title">Add Item</span></h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body">
    <form id="itemForm">
      <input type="hidden" id="item-id" name="id" value="">
      <input type="hidden" name="action" value="save">
      <div class="row g-2 mb-3">
        <div class="col-4">
          <label class="admin-form-label">SKU / Code</label>
          <input type="text" name="sku" id="f-sku" class="admin-form-control" placeholder="SKU-001">
        </div>
        <div class="col-8">
          <label class="admin-form-label">Item Name <span class="text-danger">*</span></label>
          <input type="text" name="item_name" id="f-name" class="admin-form-control" required>
        </div>
      </div>
      <div class="mb-3">
        <label class="admin-form-label">Category</label>
        <input type="text" name="category" id="f-cat" class="admin-form-control" value="General" placeholder="e.g. Stationery, Catering, Trophy">
      </div>
      <div class="mb-3">
        <label class="admin-form-label">Description</label>
        <textarea name="description" id="f-desc" class="admin-form-control" rows="2"></textarea>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-6">
          <label class="admin-form-label">HSN / SAC Code</label>
          <input type="text" name="hsn_sac_code" id="f-hsn" class="admin-form-control" placeholder="e.g. 998311">
        </div>
        <div class="col-6">
          <label class="admin-form-label">Unit</label>
          <select name="unit" id="f-unit" class="admin-form-control">
            <option>Nos</option><option>Kg</option><option>Sq.Ft</option>
            <option>Hrs</option><option>Set</option><option>Mtr</option>
            <option>Ltr</option><option>LS</option><option>MT</option><option>Box</option><option>Pcs</option>
          </select>
        </div>
      </div>
      <div class="row g-2 mb-3">
        <div class="col-4">
          <label class="admin-form-label">Purchase Rate</label>
          <input type="number" name="purchase_rate" id="f-prate" class="admin-form-control" step="0.01" value="0">
        </div>
        <div class="col-4">
          <label class="admin-form-label">Selling Rate</label>
          <input type="number" name="default_rate" id="f-rate" class="admin-form-control" step="0.01" value="0">
        </div>
        <div class="col-4">
          <label class="admin-form-label">GST Rate (%)</label>
          <select name="gst_rate" id="f-gst" class="admin-form-control">
            <option value="0">0%</option><option value="5">5%</option>
            <option value="12">12%</option><option value="18" selected>18%</option><option value="28">28%</option>
          </select>
        </div>
      </div>
      <div class="row g-2 mb-3">
        <div class="col-6">
          <label class="admin-form-label">Current Stock</label>
          <input type="number" name="current_stock" id="f-stock" class="admin-form-control" step="0.01" value="0">
        </div>
        <div class="col-6">
          <label class="admin-form-label">Reorder Level</label>
          <input type="number" name="reorder_level" id="f-reorder" class="admin-form-control" step="0.01" value="5">
        </div>
      </div>
      <div class="row g-3 mb-3">
        <div class="col-6">
          <label class="admin-form-label">Type</label>
          <select name="item_type" id="f-type" class="admin-form-control">
            <option value="service">Service</option><option value="product">Product</option>
          </select>
        </div>
        <div class="col-6">
          <label class="admin-form-label">Status</label>
          <select name="status" id="f-status" class="admin-form-control">
            <option value="active">Active</option><option value="inactive">Inactive</option>
          </select>
        </div>
      </div>
      <div class="d-flex gap-2 mt-4">
        <button type="submit" class="btn-admin-primary flex-fill"><i class="fas fa-save me-1"></i>Save Item</button>
        <button type="button" class="btn-admin-secondary" data-bs-dismiss="offcanvas">Cancel</button>
      </div>
      <div id="form-msg" class="mt-2"></div>
    </form>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script>
$(function(){
  $('#catalogTable').DataTable({pageLength:25,order:[[1,'asc']]});

  // Mobile sidebar
  $('#sidebarToggle').on('click',function(){
    $('.admin-sidebar').toggleClass('open');
    $('.admin-sidebar-overlay').toggleClass('show');
  });

  // Edit button
  $(document).on('click','.btn-edit',function(){
    const id=$(this).data('id');
    $.post('catalog.php',{action:'get',id},function(res){
      if(res.status==='success'){
        const d=res.data;
        $('#item-id').val(d.id);
        $('#f-sku').val(d.sku || '');
        $('#f-name').val(d.item_name);
        $('#f-cat').val(d.category || 'General');
        $('#f-desc').val(d.description);
        $('#f-hsn').val(d.hsn_sac_code);
        $('#f-unit').val(d.unit);
        $('#f-prate').val(d.purchase_rate || 0);
        $('#f-rate').val(d.default_rate);
        $('#f-stock').val(d.current_stock || 0);
        $('#f-reorder').val(d.reorder_level || 5);
        $('#f-gst').val(String(parseFloat(d.gst_rate ?? 18)));
        $('#f-type').val(d.item_type);
        $('#f-status').val(d.status);
        $('#offcanvas-title').text('Edit Item');
        bootstrap.Offcanvas.getOrCreateInstance('#itemOffcanvas').show();
      }
    },'json');
  });

  // Reset offcanvas on open (new)
  document.getElementById('itemOffcanvas').addEventListener('show.bs.offcanvas',function(){
    if(!$('#item-id').val()){
      $('#itemForm')[0].reset();
      $('#offcanvas-title').text('Add Item');
    }
  });
  document.getElementById('itemOffcanvas').addEventListener('hidden.bs.offcanvas',function(){
    $('#item-id').val('');
    $('#itemForm')[0].reset();
    $('#offcanvas-title').text('Add Item');
  });

  // Form submit
  $('#itemForm').on('submit',function(e){
    e.preventDefault();
    $.post('catalog.php',$(this).serialize(),function(res){
      if(res.status==='success'){
        bootstrap.Offcanvas.getInstance('#itemOffcanvas')?.hide();
        location.reload();
      } else {
        $('#form-msg').html('<div class="alert alert-danger mt-2">'+res.message+'</div>');
      }
    },'json');
  });

  // Delete
  $(document).on('click','.btn-delete',function(){
    if(!confirm('Delete "'+$(this).data('name')+'"?')) return;
    $.post('catalog.php',{action:'delete',id:$(this).data('id')},function(res){
      if(res.status==='success') location.reload();
    },'json');
  });
});
</script>
</body>
</html>
