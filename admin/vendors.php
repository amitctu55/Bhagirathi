<?php
require_once 'auth.php';
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id   = (int)($_POST['id'] ?? 0);
        $biz  = trim(sanitize_input($_POST['business_name'] ?? ''));
        $ph   = trim(sanitize_input($_POST['phone'] ?? ''));
        if ($biz === '' || $ph === '') {
            send_json_response('error', 'Vendor Name and Phone are required.');
        }

        $data = [
            sanitize_input($_POST['vendor_code'] ?? ''),
            $biz,
            sanitize_input($_POST['contact_person'] ?? ''),
            $ph,
            sanitize_input($_POST['email'] ?? ''),
            sanitize_input($_POST['address'] ?? ''),
            sanitize_input($_POST['city'] ?? ''),
            sanitize_input($_POST['state'] ?? 'Uttar Pradesh'),
            sanitize_input($_POST['state_code'] ?? '09'),
            strtoupper(sanitize_input($_POST['gstin'] ?? '')),
            strtoupper(sanitize_input($_POST['pan'] ?? '')),
            sanitize_input($_POST['payment_terms'] ?? 'Net 30 Days'),
            sanitize_input($_POST['status'] ?? 'active'),
        ];

        if ($id > 0) {
            $pdo->prepare("UPDATE vendors SET vendor_code=?,business_name=?,contact_person=?,phone=?,email=?,address=?,city=?,state=?,state_code=?,gstin=?,pan=?,payment_terms=?,status=?,updated_at=NOW() WHERE id=?")
                ->execute([...$data, $id]);
            send_json_response('success', 'Vendor updated.');
        } else {
            if ($data[0] === '') {
                $nextId = ((int)$pdo->query("SELECT COALESCE(MAX(id),0) FROM vendors")->fetchColumn()) + 1;
                $data[0] = 'VND-' . str_pad((string)$nextId, 3, '0', STR_PAD_LEFT);
            }
            $pdo->prepare("INSERT INTO vendors (vendor_code,business_name,contact_person,phone,email,address,city,state,state_code,gstin,pan,payment_terms,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())")
                ->execute($data);
            send_json_response('success', 'Vendor added.');
        }
    }

    if ($action === 'get') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM vendors WHERE id=?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) send_json_response('error', 'Vendor not found.');
        send_json_response('success', 'ok', ['data' => $row]);
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $cnt = (int)$pdo->query("SELECT COUNT(*) FROM purchases WHERE vendor_id = " . (int)$id)->fetchColumn();
        if ($cnt > 0) {
            send_json_response('error', 'Cannot delete vendor with existing purchase bills (' . $cnt . ').');
        }
        $pdo->prepare("DELETE FROM vendors WHERE id=?")->execute([$id]);
        send_json_response('success', 'Vendor deleted.');
    }
}

$vendors = $pdo->query("
    SELECT v.*,
           COALESCE((SELECT COUNT(*) FROM purchases p WHERE p.vendor_id = v.id AND p.status='active'), 0) AS bill_count,
           COALESCE((SELECT SUM(p.grand_total) FROM purchases p WHERE p.vendor_id = v.id AND p.status='active'), 0) AS total_purchased,
           COALESCE((SELECT SUM(p.paid_amount) FROM purchases p WHERE p.vendor_id = v.id AND p.status='active'), 0) AS total_paid,
           COALESCE((SELECT SUM(p.balance_due) FROM purchases p WHERE p.vendor_id = v.id AND p.status='active'), 0) AS total_due
    FROM vendors v
    ORDER BY v.business_name ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Vendors / Suppliers | Bhagirathi Admin</title>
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
  <div class="topbar-title">Vendors / Suppliers</div>
  <div class="topbar-actions d-flex gap-2">
    <a href="purchases.php" class="btn-admin-secondary"><i class="fas fa-shopping-cart me-1"></i>Purchases</a>
    <button class="btn-admin-primary" data-bs-toggle="offcanvas" data-bs-target="#vendorOffcanvas"><i class="fas fa-plus"></i> Add Vendor</button>
  </div>
</div>

<div class="admin-content">
  <div class="admin-card">
    <div class="admin-card-header"><h6><i class="fas fa-truck"></i> Supplier Ledger</h6></div>
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table id="vendorTable" class="admin-table w-100">
          <thead><tr>
            <th>Code</th><th>Vendor / Supplier</th><th>Contact</th><th>GSTIN</th>
            <th>Bills</th><th>Total Purchased</th><th>Paid</th><th>Balance Due</th><th>Status</th><th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($vendors as $v): ?>
            <tr>
              <td><code><?= htmlspecialchars($v['vendor_code'] ?: '—') ?></code></td>
              <td>
                <strong class="text-navy"><?= htmlspecialchars($v['business_name']) ?></strong>
                <?php if ($v['city']): ?><br><small class="text-muted"><?= htmlspecialchars($v['city'].', '.$v['state']) ?></small><?php endif; ?>
              </td>
              <td>
                <?= htmlspecialchars($v['phone']) ?>
                <?php if ($v['contact_person']): ?><br><small class="text-muted"><?= htmlspecialchars($v['contact_person']) ?></small><?php endif; ?>
              </td>
              <td><code><?= htmlspecialchars($v['gstin'] ?: 'Unregistered') ?></code></td>
              <td><?= (int)$v['bill_count'] ?></td>
              <td class="fw-semibold"><?= format_currency((float)$v['total_purchased']) ?></td>
              <td class="text-success"><?= format_currency((float)$v['total_paid']) ?></td>
              <td class="<?= (float)$v['total_due']>0?'text-danger fw-semibold':'' ?>"><?= format_currency((float)$v['total_due']) ?></td>
              <td><span class="badge-status <?= $v['status']==='active'?'badge-paid':'badge-draft' ?>"><?= ucfirst($v['status']) ?></span></td>
              <td>
                <button class="btn-action edit btn-edit" data-id="<?= (int)$v['id'] ?>"><i class="fas fa-edit"></i></button>
                <button class="btn-action delete btn-delete" data-id="<?= (int)$v['id'] ?>" data-name="<?= htmlspecialchars($v['business_name']) ?>"><i class="fas fa-trash"></i></button>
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

<!-- ADD/EDIT VENDOR OFFCANVAS -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="vendorOffcanvas" style="width:500px;">
  <div class="offcanvas-header" style="background:var(--navy);color:white;">
    <h5 class="offcanvas-title"><i class="fas fa-truck me-2"></i><span id="offcanvas-title">Add Vendor</span></h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body">
    <form id="vendorForm">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="v-id" value="">
      <div class="row g-2 mb-2">
        <div class="col-4">
          <label class="admin-form-label">Vendor Code</label>
          <input type="text" name="vendor_code" id="v-code" class="admin-form-control" placeholder="Auto (VND-001)">
        </div>
        <div class="col-8">
          <label class="admin-form-label">Business / Supplier Name <span class="text-danger">*</span></label>
          <input type="text" name="business_name" id="v-biz" class="admin-form-control" required>
        </div>
      </div>
      <div class="row g-2 mb-2">
        <div class="col-6">
          <label class="admin-form-label">Contact Person</label>
          <input type="text" name="contact_person" id="v-cp" class="admin-form-control">
        </div>
        <div class="col-6">
          <label class="admin-form-label">Phone <span class="text-danger">*</span></label>
          <input type="text" name="phone" id="v-phone" class="admin-form-control" required>
        </div>
      </div>
      <div class="row g-2 mb-2">
        <div class="col-6">
          <label class="admin-form-label">Email</label>
          <input type="email" name="email" id="v-email" class="admin-form-control">
        </div>
        <div class="col-6">
          <label class="admin-form-label">Payment Terms</label>
          <input type="text" name="payment_terms" id="v-terms" class="admin-form-control" value="Net 30 Days">
        </div>
      </div>
      <div class="row g-2 mb-2">
        <div class="col-6">
          <label class="admin-form-label">GSTIN</label>
          <input type="text" name="gstin" id="v-gstin" class="admin-form-control text-uppercase" maxlength="15">
        </div>
        <div class="col-6">
          <label class="admin-form-label">PAN</label>
          <input type="text" name="pan" id="v-pan" class="admin-form-control text-uppercase" maxlength="10">
        </div>
      </div>
      <div class="mb-2">
        <label class="admin-form-label">Address</label>
        <input type="text" name="address" id="v-addr" class="admin-form-control">
      </div>
      <div class="row g-2 mb-3">
        <div class="col-4">
          <label class="admin-form-label">City</label>
          <input type="text" name="city" id="v-city" class="admin-form-control">
        </div>
        <div class="col-4">
          <label class="admin-form-label">State</label>
          <input type="text" name="state" id="v-state" class="admin-form-control" value="Uttar Pradesh">
        </div>
        <div class="col-4">
          <label class="admin-form-label">State Code</label>
          <input type="text" name="state_code" id="v-scode" class="admin-form-control" value="09" maxlength="2">
        </div>
      </div>
      <div class="mb-3">
        <label class="admin-form-label">Status</label>
        <select name="status" id="v-status" class="admin-form-control">
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
      </div>
      <div class="d-flex gap-2">
        <button type="submit" class="btn-admin-primary flex-fill"><i class="fas fa-save me-1"></i>Save Vendor</button>
        <button type="button" class="btn-admin-secondary" data-bs-dismiss="offcanvas">Cancel</button>
      </div>
      <div id="v-msg" class="mt-2"></div>
    </form>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script>
$(function(){
  $('#vendorTable').DataTable({pageLength:25,order:[[1,'asc']]});
  $('#sidebarToggle').on('click', function(){ $('.admin-sidebar').toggleClass('open'); });

  $(document).on('click','.btn-edit',function(){
    $.post('vendors.php',{action:'get',id:$(this).data('id')},function(res){
      if(res.status==='success'){
        const d=res.data;
        $('#v-id').val(d.id); $('#v-code').val(d.vendor_code||''); $('#v-biz').val(d.business_name);
        $('#v-cp').val(d.contact_person||''); $('#v-phone').val(d.phone); $('#v-email').val(d.email||'');
        $('#v-terms').val(d.payment_terms||''); $('#v-gstin').val(d.gstin||''); $('#v-pan').val(d.pan||'');
        $('#v-addr').val(d.address||''); $('#v-city').val(d.city||''); $('#v-state').val(d.state||'');
        $('#v-scode').val(d.state_code||'09'); $('#v-status').val(d.status);
        $('#offcanvas-title').text('Edit Vendor');
        bootstrap.Offcanvas.getOrCreateInstance('#vendorOffcanvas').show();
      }
    },'json');
  });

  document.getElementById('vendorOffcanvas').addEventListener('hidden.bs.offcanvas',function(){
    $('#v-id').val(''); $('#vendorForm')[0].reset(); $('#offcanvas-title').text('Add Vendor'); $('#v-msg').html('');
  });

  $('#vendorForm').on('submit',function(e){
    e.preventDefault();
    $.post('vendors.php',$(this).serialize(),function(res){
      if(res.status==='success') location.reload();
      else $('#v-msg').html('<div class="alert alert-danger mt-2">'+res.message+'</div>');
    },'json');
  });

  $(document).on('click','.btn-delete',function(){
    if(!confirm('Delete vendor "'+$(this).data('name')+'"?')) return;
    $.post('vendors.php',{action:'delete',id:$(this).data('id')},function(res){
      if(res.status==='success') location.reload();
      else alert(res.message);
    },'json');
  });
});
</script>
</body></html>
