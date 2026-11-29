<?php
require_once 'auth.php';
$pdo = get_pdo();

$modules      = get_rbac_modules();
$allowedRoles = ['super_admin', 'admin', 'management', 'accountant', 'finance', 'staff'];
$editableMatrixRoles = ['management', 'accountant', 'finance', 'admin', 'staff'];

// ── AJAX handlers ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id       = (int)($_POST['id'] ?? 0);
        $username = trim(sanitize_input($_POST['username'] ?? ''));
        $fullName = trim(sanitize_input($_POST['full_name'] ?? ''));
        $email    = trim(sanitize_input($_POST['email'] ?? ''));
        $role     = sanitize_input($_POST['role'] ?? 'staff');
        $isActive = (int)($_POST['is_active'] ?? 1) ? 1 : 0;
        $password = $_POST['password'] ?? '';

        if ($username === '' || $email === '') {
            send_json_response('error', 'Username and email are required.');
        }
        if (!in_array($role, $allowedRoles, true)) {
            send_json_response('error', 'Invalid role selected.');
        }
        if ($role === 'super_admin' && $currentAdmin['role'] !== 'super_admin') {
            send_json_response('error', 'Only Super Admin can assign the Super Admin role.');
        }

        // Parse per-user permission overrides
        $rawPerms  = $_POST['perm'] ?? [];
        $overrides = [];
        if ($role !== 'super_admin' && is_array($rawPerms)) {
            foreach ($modules as $modKey => $_info) {
                $val = $rawPerms[$modKey] ?? 'inherit';
                if (in_array($val, ['none', 'view', 'full'], true)) {
                    $overrides[$modKey] = $val;
                }
            }
        }
        $permJson = $overrides ? json_encode($overrides) : null;

        try {
            if ($id > 0) {
                if ($id === (int)$currentAdmin['id'] && !$isActive) {
                    send_json_response('error', 'You cannot deactivate your own account.');
                }
                if ($password !== '') {
                    if (strlen($password) < 6) {
                        send_json_response('error', 'Password must be at least 6 characters.');
                    }
                    $pdo->prepare("UPDATE admins SET username=?, full_name=?, email=?, role=?, permissions=?, is_active=?, password=? WHERE id=?")
                        ->execute([$username, $fullName, $email, $role, $permJson, $isActive, password_hash($password, PASSWORD_BCRYPT), $id]);
                } else {
                    $pdo->prepare("UPDATE admins SET username=?, full_name=?, email=?, role=?, permissions=?, is_active=? WHERE id=?")
                        ->execute([$username, $fullName, $email, $role, $permJson, $isActive, $id]);
                }
                send_json_response('success', 'Team user & permissions updated.');
            } else {
                if (strlen($password) < 6) {
                    send_json_response('error', 'Password must be at least 6 characters for a new user.');
                }
                $pdo->prepare("INSERT INTO admins (username, full_name, email, password, role, permissions, is_active, created_at) VALUES (?,?,?,?,?,?,?,NOW())")
                    ->execute([$username, $fullName, $email, password_hash($password, PASSWORD_BCRYPT), $role, $permJson, $isActive]);
                send_json_response('success', 'Team user created successfully.');
            }
        } catch (PDOException $e) {
            send_json_response('error', 'Username or email already exists.');
        }
    }

    if ($action === 'save_role_matrix') {
        $matrixInput = $_POST['matrix'] ?? [];
        if (!is_array($matrixInput)) {
            send_json_response('error', 'Invalid matrix payload.');
        }

        $upsert = $pdo->prepare("INSERT INTO role_permissions (role, permissions) VALUES (?, ?) ON DUPLICATE KEY UPDATE permissions = VALUES(permissions), updated_at = NOW()");
        foreach ($editableMatrixRoles as $rKey) {
            $rolePerms = [];
            foreach ($modules as $modKey => $_info) {
                $val = $matrixInput[$rKey][$modKey] ?? 'none';
                $rolePerms[$modKey] = in_array($val, ['none', 'view', 'full'], true) ? $val : 'none';
            }
            $upsert->execute([$rKey, json_encode($rolePerms)]);
        }
        send_json_response('success', 'Role Access Matrix saved.');
    }

    if ($action === 'get') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT id, username, full_name, email, role, permissions, is_active FROM admins WHERE id=?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) send_json_response('error', 'User not found');
        $row['permissions'] = !empty($row['permissions']) ? (json_decode($row['permissions'], true) ?: []) : [];
        send_json_response('success', 'ok', ['data' => $row]);
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$currentAdmin['id']) {
            send_json_response('error', 'You cannot delete your own account.');
        }
        $pdo->prepare("DELETE FROM admins WHERE id=?")->execute([$id]);
        send_json_response('success', 'User deleted.');
    }
}

$users = $pdo->query("SELECT id, username, full_name, email, role, permissions, is_active, last_login FROM admins ORDER BY id ASC")->fetchAll();
$roleMatrix = [];
foreach ($editableMatrixRoles as $rKey) {
    $roleMatrix[$rKey] = get_effective_role_permissions($pdo, $rKey);
}

$groupedModules = [];
foreach ($modules as $modKey => $info) {
    $groupedModules[$info['section']][$modKey] = $info;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Team &amp; Roles | Bhagirathi Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="assets/css/admin.css" rel="stylesheet">
<style>
.perm-grid-row { display:flex; align-items:center; justify-content:space-between; padding:6px 10px; border-bottom:1px solid #f1f5f9; gap:8px; }
.perm-grid-row:last-child { border-bottom:none; }
.perm-select-sm { font-size:.8rem; padding:.28rem .5rem; max-width:175px; }
.matrix-select { font-size:.78rem; padding:.24rem .4rem; min-width:82px; }
</style>
</head>
<body>
<div class="admin-wrapper">
<?php include 'partials/sidebar.php'; ?>
<div class="admin-main">
<div class="admin-topbar">
  <button class="btn-action view me-2 d-lg-none" id="sidebarToggle"><i class="fas fa-bars"></i></button>
  <div class="topbar-title">Team &amp; Role-Based Access Control</div>
  <div class="topbar-actions">
    <button class="btn-admin-primary" data-bs-toggle="offcanvas" data-bs-target="#userOffcanvas">
      <i class="fas fa-user-plus"></i> Add Team User
    </button>
  </div>
</div>

<div class="admin-content">
  <!-- Users Table -->
  <div class="admin-card mb-4">
    <div class="admin-card-header">
      <h6><i class="fas fa-users-cog"></i> Team Accounts &amp; Page Overrides</h6>
    </div>
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table class="admin-table w-100">
          <thead><tr>
            <th>Name</th><th>Username</th><th>Role</th><th>Page Access</th><th>Status</th><th>Last Login</th><th>Actions</th>
          </tr></thead>
          <tbody>
            <?php foreach ($users as $u):
              $meta = get_role_meta($u['role']);
              $overrides = !empty($u['permissions']) ? (json_decode($u['permissions'], true) ?: []) : [];
              $eff = get_user_effective_permissions($pdo, $u);
              $allowedCount = count(array_filter($eff, fn($v) => $v !== 'none'));
              $totalCount   = count($modules);
            ?>
            <tr>
              <td>
                <div class="fw-semibold text-navy"><?= htmlspecialchars($u['full_name'] ?: ucfirst($u['username'])) ?></div>
                <small class="text-muted"><?= htmlspecialchars($u['email']) ?></small>
              </td>
              <td><code><?= htmlspecialchars($u['username']) ?></code></td>
              <td><span class="badge-status <?= $meta['badge'] ?>"><?= htmlspecialchars($meta['label']) ?></span></td>
              <td style="font-size:.8rem;">
                <?php if ($u['role'] === 'super_admin'): ?>
                  <span class="text-teal fw-semibold">Unrestricted (All <?= $totalCount ?>)</span>
                <?php else: ?>
                  <span><?= $allowedCount ?>/<?= $totalCount ?> pages</span>
                  <?php if ($overrides): ?>
                    <span class="badge bg-warning text-dark ms-1"><?= count($overrides) ?> custom</span>
                  <?php else: ?>
                    <span class="text-muted ms-1">(Role preset)</span>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge-status <?= $u['is_active'] ? 'badge-paid' : 'badge-unpaid' ?>">
                  <?= $u['is_active'] ? 'Active' : 'Inactive' ?>
                </span>
              </td>
              <td class="text-muted" style="font-size:.8rem;">
                <?= $u['last_login'] ? date('d M Y, h:i A', strtotime($u['last_login'])) : 'Never' ?>
              </td>
              <td>
                <button class="btn-action edit btn-edit" data-id="<?= (int)$u['id'] ?>" title="Edit User & Permissions"><i class="fas fa-edit"></i></button>
                <?php if ((int)$u['id'] !== (int)$currentAdmin['id']): ?>
                <button class="btn-action delete btn-delete" data-id="<?= (int)$u['id'] ?>" data-name="<?= htmlspecialchars($u['username']) ?>" title="Delete User"><i class="fas fa-trash"></i></button>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Editable Role Access Matrix -->
  <div class="admin-card">
    <form id="roleMatrixForm">
      <input type="hidden" name="action" value="save_role_matrix">
      <div class="admin-card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h6 class="mb-0"><i class="fas fa-shield-alt"></i> Role Access Matrix <small class="text-muted fw-normal ms-1">(Super Admin is always unrestricted)</small></h6>
        <button type="submit" class="btn-admin-primary btn-sm"><i class="fas fa-save me-1"></i>Save Role Matrix</button>
      </div>
      <div class="admin-card-body p-0">
        <div id="matrix-msg" class="px-3 pt-2"></div>
        <div class="table-responsive">
          <table class="admin-table w-100">
            <thead><tr>
              <th>Section / Page</th>
              <?php foreach ($editableMatrixRoles as $rKey): ?>
                <th><?= htmlspecialchars(get_role_meta($rKey)['label']) ?></th>
              <?php endforeach; ?>
            </tr></thead>
            <tbody>
              <?php foreach ($groupedModules as $section => $secMods): ?>
                <tr style="background:#f8fafc;">
                  <td colspan="<?= count($editableMatrixRoles) + 1 ?>" class="fw-bold text-navy" style="font-size:.75rem;text-transform:uppercase;letter-spacing:.06em;">
                    <?= htmlspecialchars($section) ?>
                  </td>
                </tr>
                <?php foreach ($secMods as $modKey => $info): ?>
                <tr>
                  <td class="fw-medium"><?= htmlspecialchars($info['label']) ?></td>
                  <?php foreach ($editableMatrixRoles as $rKey):
                    $curVal = $roleMatrix[$rKey][$modKey] ?? 'none';
                  ?>
                  <td>
                    <select name="matrix[<?= $rKey ?>][<?= $modKey ?>]" class="admin-form-control matrix-select">
                      <option value="full" <?= $curVal==='full'?'selected':'' ?>>Full</option>
                      <option value="view" <?= $curVal==='view'?'selected':'' ?>>View</option>
                      <option value="none" <?= $curVal==='none'?'selected':'' ?>>None</option>
                    </select>
                  </td>
                  <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </form>
  </div>
</div>
</div>
</div>

<!-- ADD / EDIT USER OFFCANVAS -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="userOffcanvas" style="width:540px;">
  <div class="offcanvas-header" style="background:var(--navy);color:white;">
    <h5 class="offcanvas-title"><i class="fas fa-user-shield me-2"></i><span id="offcanvas-title">Add Team User</span></h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body">
    <form id="userForm">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" id="u-id" value="">
      <div class="row g-2 mb-2">
        <div class="col-md-6">
          <label class="admin-form-label">Full Name</label>
          <input type="text" name="full_name" id="u-fullname" class="admin-form-control" placeholder="e.g. Rajesh Sharma">
        </div>
        <div class="col-md-6">
          <label class="admin-form-label">Username <span class="text-danger">*</span></label>
          <input type="text" name="username" id="u-username" class="admin-form-control" required>
        </div>
      </div>
      <div class="row g-2 mb-2">
        <div class="col-md-7">
          <label class="admin-form-label">Email <span class="text-danger">*</span></label>
          <input type="email" name="email" id="u-email" class="admin-form-control" required>
        </div>
        <div class="col-md-5">
          <label class="admin-form-label">Password <small class="text-muted" id="pwd-hint">(min 6)</small></label>
          <input type="password" name="password" id="u-password" class="admin-form-control" placeholder="Password">
        </div>
      </div>
      <div class="row g-2 mb-3">
        <div class="col-7">
          <label class="admin-form-label">Role Preset <span class="text-danger">*</span></label>
          <select name="role" id="u-role" class="admin-form-control">
            <option value="management">Management Team</option>
            <option value="accountant">Accountant</option>
            <option value="finance">Finance Team</option>
            <option value="admin">Administrator</option>
            <option value="staff">Staff (CMS)</option>
            <?php if ($currentAdmin['role'] === 'super_admin'): ?>
              <option value="super_admin">Super Admin</option>
            <?php endif; ?>
          </select>
        </div>
        <div class="col-5">
          <label class="admin-form-label">Status</label>
          <select name="is_active" id="u-active" class="admin-form-control">
            <option value="1">Active</option>
            <option value="0">Inactive</option>
          </select>
        </div>
      </div>

      <!-- Per-User Page Permissions -->
      <div id="user-perms-box" class="border rounded-2 p-2 mb-3" style="background:#f8fafc;">
        <div class="d-flex justify-content-between align-items-center mb-2 px-1">
          <strong style="font-size:.82rem;color:var(--navy);"><i class="fas fa-sliders-h me-1"></i>Page-Level Access Overrides</strong>
          <div class="btn-group btn-group-sm">
            <button type="button" class="btn btn-outline-secondary py-0 px-2" id="btn-perm-inherit" style="font-size:.72rem;">Role Default</button>
            <button type="button" class="btn btn-outline-success py-0 px-2" id="btn-perm-full" style="font-size:.72rem;">All Full</button>
            <button type="button" class="btn btn-outline-danger py-0 px-2" id="btn-perm-none" style="font-size:.72rem;">All None</button>
          </div>
        </div>
        <div style="max-height:280px;overflow-y:auto;background:#fff;border:1px solid #e2e8f0;border-radius:6px;">
          <?php foreach ($groupedModules as $section => $secMods): ?>
            <div class="px-2 py-1 fw-bold text-muted" style="font-size:.7rem;text-transform:uppercase;background:#f1f5f9;"><?= htmlspecialchars($section) ?></div>
            <?php foreach ($secMods as $modKey => $info): ?>
            <div class="perm-grid-row">
              <span style="font-size:.82rem;"><?= htmlspecialchars($info['label']) ?></span>
              <select name="perm[<?= $modKey ?>]" id="perm-<?= $modKey ?>" class="admin-form-control perm-select-sm user-perm-select" data-mod="<?= $modKey ?>">
                <option value="inherit">Inherit (Role)</option>
                <option value="full">Full Access</option>
                <option value="view">View Only</option>
                <option value="none">No Access</option>
              </select>
            </div>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </div>
      </div>
      <div id="superadmin-perms-note" class="alert alert-info py-2 px-3 d-none" style="font-size:.82rem;">
        <i class="fas fa-crown me-1"></i> Super Admin always has unrestricted Full Access to all pages.
      </div>

      <div class="d-flex gap-2 mt-3">
        <button type="submit" class="btn-admin-primary flex-fill"><i class="fas fa-save me-1"></i>Save User</button>
        <button type="button" class="btn-admin-secondary" data-bs-dismiss="offcanvas">Cancel</button>
      </div>
      <div id="user-form-msg" class="mt-2"></div>
    </form>
  </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
window.ROLE_MATRIX = <?= json_encode($roleMatrix) ?>;

$(function(){
  $('#sidebarToggle').on('click', function(){
    $('.admin-sidebar').toggleClass('open');
    $('.admin-sidebar-overlay').toggleClass('show');
  });

  function refreshInheritLabels() {
    const role = $('#u-role').val();
    const isSuper = (role === 'super_admin');
    $('#user-perms-box').toggleClass('d-none', isSuper);
    $('#superadmin-perms-note').toggleClass('d-none', !isSuper);
    const preset = window.ROLE_MATRIX[role] || {};
    $('.user-perm-select').each(function(){
      const mod = $(this).data('mod');
      const def = (preset[mod] || 'none').toUpperCase();
      $(this).find('option[value="inherit"]').text('Inherit (' + def + ')');
    });
  }

  $('#u-role').on('change', refreshInheritLabels);
  refreshInheritLabels();

  $('#btn-perm-inherit').on('click', () => $('.user-perm-select').val('inherit'));
  $('#btn-perm-full').on('click',    () => $('.user-perm-select').val('full'));
  $('#btn-perm-none').on('click',    () => $('.user-perm-select').val('none'));

  $(document).on('click', '.btn-edit', function(){
    $.post('users.php', {action:'get', id:$(this).data('id')}, function(res){
      if (res.status === 'success') {
        const d = res.data;
        $('#u-id').val(d.id);
        $('#u-fullname').val(d.full_name || '');
        $('#u-username').val(d.username);
        $('#u-email').val(d.email);
        $('#u-role').val(d.role);
        $('#u-active').val(String(d.is_active));
        $('#u-password').val('');
        $('#pwd-hint').text('(blank = keep)');
        $('.user-perm-select').val('inherit');
        if (d.permissions && typeof d.permissions === 'object') {
          Object.entries(d.permissions).forEach(([k, v]) => {
            $('#perm-' + k).val(v);
          });
        }
        refreshInheritLabels();
        $('#offcanvas-title').text('Edit Team User');
        bootstrap.Offcanvas.getOrCreateInstance('#userOffcanvas').show();
      } else {
        alert(res.message);
      }
    }, 'json');
  });

  document.getElementById('userOffcanvas').addEventListener('hidden.bs.offcanvas', function(){
    $('#u-id').val('');
    $('#userForm')[0].reset();
    $('.user-perm-select').val('inherit');
    refreshInheritLabels();
    $('#pwd-hint').text('(min 6)');
    $('#offcanvas-title').text('Add Team User');
    $('#user-form-msg').html('');
  });

  $('#userForm').on('submit', function(e){
    e.preventDefault();
    $.post('users.php', $(this).serialize(), function(res){
      if (res.status === 'success') location.reload();
      else $('#user-form-msg').html('<div class="alert alert-danger mt-2">' + res.message + '</div>');
    }, 'json');
  });

  $('#roleMatrixForm').on('submit', function(e){
    e.preventDefault();
    $.post('users.php', $(this).serialize(), function(res){
      if (res.status === 'success') {
        $('#matrix-msg').html('<div class="alert alert-success py-2 mb-2">' + res.message + '</div>');
        setTimeout(() => location.reload(), 600);
      } else {
        $('#matrix-msg').html('<div class="alert alert-danger py-2 mb-2">' + res.message + '</div>');
      }
    }, 'json');
  });

  $(document).on('click', '.btn-delete', function(){
    if (!confirm('Delete user "' + $(this).data('name') + '"?')) return;
    $.post('users.php', {action:'delete', id:$(this).data('id')}, function(res){
      if (res.status === 'success') location.reload();
      else alert(res.message);
    }, 'json');
  });
});
</script>
</body>
</html>
