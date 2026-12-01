<?php
// Determine current page for active state
$current = basename($_SERVER['PHP_SELF']);
$role    = (string)($currentAdmin['role'] ?? 'staff');
$roleMeta = function_exists('get_role_meta') ? get_role_meta($role) : ['label' => ucfirst($role)];
$can = function(string $moduleOrPage): bool {
    if (function_exists('can_access_module') && !str_ends_with($moduleOrPage, '.php')) {
        return can_access_module($moduleOrPage, 'view');
    }
    return function_exists('can_access_page') ? can_access_page($GLOBALS['role'] ?? 'staff', $moduleOrPage) : true;
};

$newInquiries = 0;
if ($can('leads')) {
    try {
        $pdo2 = get_pdo();
        $newInquiries = (int)$pdo2->query("SELECT COUNT(*) FROM inquiries WHERE status='new'")->fetchColumn();
    } catch(Exception $e) {}
}

$hasBilling = $can('clients') || $can('vendors') || $can('catalog') || $can('purchases') || $can('stock') || $can('work_orders') || $can('quotations') || $can('invoices') || $can('payments') || $can('reports');
$hasCms     = $can('services_cms') || $can('projects_cms') || $can('gallery_cms') || $can('leads');
$hasSetting = $can('settings') || $can('users');
?>
<div class="admin-sidebar-overlay" id="sidebarOverlay" onclick="document.querySelector('.admin-sidebar').classList.remove('open');this.classList.remove('show');"></div>
<aside class="admin-sidebar" id="adminSidebar">
  <div class="sidebar-brand">
    <img src="../assets/images/logo.png" alt="Logo" onerror="this.style.display='none'">
    <div class="sidebar-brand-text">
      <div class="name">Bhagirathi Enterprises</div>
      <div class="sub"><?= htmlspecialchars($roleMeta['label']) ?></div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <?php if ($can('dashboard')): ?>
    <div class="sidebar-section-label">Overview</div>
    <a href="index.php" class="sidebar-link <?= $current==='index.php'?'active':'' ?>">
      <i class="fas fa-tachometer-alt"></i> Dashboard
    </a>
    <?php endif; ?>

    <?php if ($hasBilling): ?>
    <div class="sidebar-section-label">Billing & ERP</div>
    <?php if ($can('clients')): ?>
    <a href="clients.php" class="sidebar-link <?= $current==='clients.php'?'active':'' ?>">
      <i class="fas fa-users"></i> Clients / CRM
    </a>
    <?php endif; ?>
    <?php if ($can('vendors')): ?>
    <a href="vendors.php" class="sidebar-link <?= $current==='vendors.php'?'active':'' ?>">
      <i class="fas fa-truck"></i> Vendors / Suppliers
    </a>
    <?php endif; ?>
    <?php if ($can('catalog')): ?>
    <a href="catalog.php" class="sidebar-link <?= $current==='catalog.php'?'active':'' ?>">
      <i class="fas fa-boxes"></i> Item Catalog
    </a>
    <?php endif; ?>
    <?php if ($can('purchases')): ?>
    <a href="purchases.php" class="sidebar-link <?= $current==='purchases.php'?'active':'' ?>">
      <i class="fas fa-shopping-cart"></i> Purchases
    </a>
    <?php endif; ?>
    <?php if ($can('stock')): ?>
    <a href="stock.php" class="sidebar-link <?= $current==='stock.php'?'active':'' ?>">
      <i class="fas fa-warehouse"></i> Stock &amp; Ledger
    </a>
    <?php endif; ?>
    <?php if ($can('work_orders')): ?>
    <a href="work-orders.php" class="sidebar-link <?= $current==='work-orders.php'||$current==='work-order-new.php'||$current==='work-order-view.php'?'active':'' ?>">
      <i class="fas fa-clipboard-list"></i> Work Orders
    </a>
    <?php endif; ?>
    <?php if ($can('quotations')): ?>
    <a href="quotations.php" class="sidebar-link <?= $current==='quotations.php'||$current==='quotation-new.php'||$current==='quotation-view.php'?'active':'' ?>">
      <i class="fas fa-file-alt"></i> Quotations
    </a>
    <?php endif; ?>
    <?php if ($can('invoices')): ?>
    <a href="invoices.php" class="sidebar-link <?= $current==='invoices.php'||$current==='invoice-view.php'?'active':'' ?>">
      <i class="fas fa-file-invoice-dollar"></i> Tax Invoices
    </a>
    <?php endif; ?>
    <?php if ($can('payments')): ?>
    <a href="payments.php" class="sidebar-link <?= $current==='payments.php'?'active':'' ?>">
      <i class="fas fa-rupee-sign"></i> Payments
    </a>
    <?php endif; ?>
    <?php if ($can('reports')): ?>
    <a href="reports.php" class="sidebar-link <?= $current==='reports.php'?'active':'' ?>">
      <i class="fas fa-chart-bar"></i> GST Reports
    </a>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($hasCms): ?>
    <div class="sidebar-section-label">Website CMS</div>
    <?php if ($can('frontend_cms')): ?>
    <a href="frontend-cms.php" class="sidebar-link <?= $current==='frontend-cms.php'?'active':'' ?>">
      <i class="fas fa-edit"></i> Frontend Page Editor
    </a>
    <?php endif; ?>
    <?php if ($can('services_cms')): ?>
    <a href="services-cms.php" class="sidebar-link <?= $current==='services-cms.php'?'active':'' ?>">
      <i class="fas fa-cogs"></i> Services
    </a>
    <?php endif; ?>
    <?php if ($can('projects_cms')): ?>
    <a href="projects-cms.php" class="sidebar-link <?= $current==='projects-cms.php'?'active':'' ?>">
      <i class="fas fa-hard-hat"></i> Projects
    </a>
    <?php endif; ?>
    <?php if ($can('gallery_cms')): ?>
    <a href="gallery-cms.php" class="sidebar-link <?= $current==='gallery-cms.php'?'active':'' ?>">
      <i class="fas fa-images"></i> Gallery
    </a>
    <?php endif; ?>
    <?php if ($can('leads')): ?>
    <a href="leads.php" class="sidebar-link <?= $current==='leads.php'?'active':'' ?>">
      <i class="fas fa-inbox"></i> Leads / Inquiries
      <?php if ($newInquiries > 0): ?>
        <span class="badge-count"><?= $newInquiries ?></span>
      <?php endif; ?>
    </a>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($hasSetting): ?>
    <div class="sidebar-section-label">Settings</div>
    <?php if ($can('settings')): ?>
    <a href="settings.php" class="sidebar-link <?= $current==='settings.php'?'active':'' ?>">
      <i class="fas fa-sliders-h"></i> Company Profile
    </a>
    <?php endif; ?>
    <?php if ($can('users')): ?>
    <a href="users.php" class="sidebar-link <?= $current==='users.php'?'active':'' ?>">
      <i class="fas fa-users-cog"></i> Team &amp; Roles
    </a>
    <?php endif; ?>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="sidebar-avatar"><?= strtoupper(substr($currentAdmin['full_name'] ?: ($currentAdmin['username'] ?? 'A'), 0, 1)) ?></div>
      <div class="sidebar-user-info">
        <div class="name"><?= htmlspecialchars($currentAdmin['full_name'] ?: ($currentAdmin['username'] ?? 'Admin')) ?></div>
        <div class="role"><?= htmlspecialchars($roleMeta['label']) ?></div>
      </div>
    </div>
    <a href="logout.php" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
  </div>
</aside>
