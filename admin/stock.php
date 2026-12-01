<?php
require_once 'auth.php';
$pdo = get_pdo();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'adjust') {
        $itemId  = (int)($_POST['item_id'] ?? 0);
        $type    = sanitize_input($_POST['movement_type'] ?? 'ADJUSTMENT');
        $qty     = (float)($_POST['quantity'] ?? 0);
        $dir     = sanitize_input($_POST['direction'] ?? 'in');
        $remarks = trim(sanitize_input($_POST['remarks'] ?? ''));

        $allowedTypes = ['ADJUSTMENT', 'RETURN_IN', 'RETURN_OUT'];
        if (!in_array($type, $allowedTypes, true)) send_json_response('error', 'Invalid movement type.');
        if ($itemId <= 0 || $qty <= 0) send_json_response('error', 'Item and positive quantity required.');
        if ($remarks === '') send_json_response('error', 'Reason / remarks required for stock adjustment.');

        $delta = ($type === 'RETURN_OUT' || $dir === 'out') ? -$qty : $qty;
        try {
            $newBal = adjust_item_stock($pdo, $itemId, $delta, $type, 'manual', null, $remarks, (int)$currentAdmin['id'], false);
            send_json_response('success', 'Stock adjusted. New balance: ' . $newBal);
        } catch (Throwable $e) {
            send_json_response('error', $e->getMessage());
        }
    }
}

$items = $pdo->query("SELECT * FROM items_catalog WHERE status='active' ORDER BY item_name ASC")->fetchAll();
$lowStock = array_filter($items, fn($i) => ($i['item_type'] === 'product' && (float)$i['current_stock'] <= (float)$i['reorder_level']));

$movements = $pdo->query("
    SELECT sm.*, ic.item_name, ic.unit, a.username AS by_user
    FROM stock_movements sm
    JOIN items_catalog ic ON sm.item_id = ic.id
    LEFT JOIN admins a ON sm.created_by = a.id
    ORDER BY sm.id DESC
    LIMIT 200
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Stock &amp; Ledger | Bhagirathi Admin</title>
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
  <div class="topbar-title">Stock Inventory &amp; Movement Ledger</div>
  <div class="topbar-actions d-flex gap-2">
    <a href="purchases.php" class="btn-admin-secondary"><i class="fas fa-shopping-cart me-1"></i>Purchases</a>
    <button type="button" class="btn-admin-primary" data-bs-toggle="modal" data-bs-target="#adjModal"><i class="fas fa-sliders-h me-1"></i>Adjust Stock</button>
  </div>
</div>

<div class="admin-content">
  <?php if ($lowStock): ?>
  <div class="alert alert-warning d-flex align-items-center justify-content-between mb-4">
    <div>
      <i class="fas fa-exclamation-triangle me-2"></i>
      <strong>Low Stock Alert:</strong> <?= count($lowStock) ?> product(s) are at or below reorder level:
      <?= implode(', ', array_map(fn($x) => htmlspecialchars($x['item_name']).' ('.(float)$x['current_stock'].')', array_slice($lowStock, 0, 5))) ?>
    </div>
    <a href="purchases.php" class="btn-action edit">Restock</a>
  </div>
  <?php endif; ?>

  <!-- Live Stock Table -->
  <div class="admin-card mb-4">
    <div class="admin-card-header"><h6><i class="fas fa-boxes"></i> Live Stock Levels</h6></div>
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table class="admin-table w-100">
          <thead><tr>
            <th>SKU</th><th>Item</th><th>Category</th><th>Type</th><th>Buy Rate</th><th>Sell Rate</th><th>Current Stock</th><th>Reorder Level</th><th>Status</th>
          </tr></thead>
          <tbody>
            <?php foreach ($items as $it):
              $stk = (float)$it['current_stock'];
              $min = (float)$it['reorder_level'];
              $low = ($it['item_type'] === 'product' && $stk <= $min);
            ?>
            <tr>
              <td><code><?= htmlspecialchars($it['sku'] ?: '—') ?></code></td>
              <td class="fw-semibold text-navy"><?= htmlspecialchars($it['item_name']) ?></td>
              <td><?= htmlspecialchars($it['category'] ?: 'General') ?></td>
              <td><?= ucfirst($it['item_type']) ?></td>
              <td><?= format_currency((float)$it['purchase_rate']) ?></td>
              <td><?= format_currency((float)$it['default_rate']) ?></td>
              <td class="fw-bold <?= $low?'text-danger':'text-teal' ?>"><?= rtrim(rtrim(number_format($stk, 2), '0'), '.') ?> <?= htmlspecialchars($it['unit']) ?></td>
              <td><?= rtrim(rtrim(number_format($min, 2), '0'), '.') ?></td>
              <td>
                <?php if ($it['item_type'] === 'service'): ?>
                  <span class="badge-status badge-draft">Service</span>
                <?php elseif ($low): ?>
                  <span class="badge-status badge-unpaid">Low Stock</span>
                <?php else: ?>
                  <span class="badge-status badge-paid">In Stock</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Stock Movements Ledger -->
  <div class="admin-card">
    <div class="admin-card-header"><h6><i class="fas fa-history"></i> Stock Movement History</h6></div>
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table id="smTable" class="admin-table w-100">
          <thead><tr>
            <th>Date &amp; Time</th><th>Item</th><th>Type</th><th>Qty Change</th><th>Balance After</th><th>Remarks</th><th>By</th>
          </tr></thead>
          <tbody>
            <?php foreach ($movements as $m): $q = (float)$m['quantity']; ?>
            <tr>
              <td class="text-muted" style="font-size:.82rem;"><?= date('d M Y, h:i A', strtotime($m['created_at'])) ?></td>
              <td class="fw-semibold"><?= htmlspecialchars($m['item_name']) ?></td>
              <td><span class="badge-status badge-sent"><?= htmlspecialchars($m['movement_type']) ?></span></td>
              <td class="fw-bold <?= $q >= 0 ? 'text-success' : 'text-danger' ?>"><?= ($q >= 0 ? '+' : '') . rtrim(rtrim(number_format($q, 2), '0'), '.') ?> <?= htmlspecialchars($m['unit']) ?></td>
              <td class="fw-semibold"><?= rtrim(rtrim(number_format((float)$m['balance_after'], 2), '0'), '.') ?> <?= htmlspecialchars($m['unit']) ?></td>
              <td><?= htmlspecialchars($m['remarks'] ?: '—') ?></td>
              <td><?= htmlspecialchars($m['by_user'] ?: 'System') ?></td>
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

<!-- Stock Adjustment Modal -->
<div class="modal fade" id="adjModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered" style="max-width:460px;">
    <div class="modal-content">
      <div class="modal-header" style="background:var(--navy);color:white;">
        <h5 class="modal-title"><i class="fas fa-sliders-h me-2"></i>Stock Adjustment / Return</h5>
        <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <form id="adjForm">
          <input type="hidden" name="action" value="adjust">
          <div class="mb-2">
            <label class="admin-form-label">Item <span class="text-danger">*</span></label>
            <select name="item_id" class="admin-form-control" required>
              <option value="">— Select Item —</option>
              <?php foreach ($items as $it): ?>
                <option value="<?= (int)$it['id'] ?>"><?= htmlspecialchars($it['item_name']) ?> (Avail: <?= (float)$it['current_stock'] ?> <?= htmlspecialchars($it['unit']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="admin-form-label">Movement Type</label>
              <select name="movement_type" class="admin-form-control">
                <option value="ADJUSTMENT">Manual Adjustment</option>
                <option value="RETURN_IN">Sales Return (In)</option>
                <option value="RETURN_OUT">Purchase Return (Out)</option>
              </select>
            </div>
            <div class="col-6">
              <label class="admin-form-label">Direction</label>
              <select name="direction" class="admin-form-control">
                <option value="in">Add (+)</option>
                <option value="out">Deduct (-)</option>
              </select>
            </div>
          </div>
          <div class="mb-2">
            <label class="admin-form-label">Quantity <span class="text-danger">*</span></label>
            <input type="number" name="quantity" class="admin-form-control" step="0.01" min="0.01" required>
          </div>
          <div class="mb-3">
            <label class="admin-form-label">Reason / Remarks <span class="text-danger">*</span></label>
            <input type="text" name="remarks" class="admin-form-control" required placeholder="e.g. Physical audit correction / Damaged">
          </div>
          <div id="adj-err"></div>
          <button type="submit" class="btn-admin-primary w-100">Apply Stock Adjustment</button>
        </form>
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
  $('#smTable').DataTable({order:[[0,'desc']],pageLength:25});
  $('#sidebarToggle').on('click', function(){ $('.admin-sidebar').toggleClass('open'); });
  $('#adjForm').on('submit', function(e){
    e.preventDefault();
    $.post('stock.php', $(this).serialize(), function(res){
      if (res.status === 'success') location.reload();
      else $('#adj-err').html('<div class="alert alert-danger py-2">' + res.message + '</div>');
    }, 'json');
  });
});
</script>
</body></html>
