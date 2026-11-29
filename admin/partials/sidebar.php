<?php
// Determine current page for active state
$current = basename($_SERVER['PHP_SELF']);
$newInquiries = 0;
try {
    $pdo2 = get_pdo();
    $newInquiries = (int)$pdo2->query("SELECT COUNT(*) FROM inquiries WHERE status='new'")->fetchColumn();
} catch(Exception $e) {}
?>
<div class="admin-sidebar-overlay" id="sidebarOverlay" onclick="document.querySelector('.admin-sidebar').classList.remove('open');this.classList.remove('show');"></div>
<aside class="admin-sidebar" id="adminSidebar">
  <div class="sidebar-brand">
    <img src="../assets/images/logo.png" alt="Logo" onerror="this.style.display='none'">
    <div class="sidebar-brand-text">
      <div class="name">Bhagirathi Enterprises</div>
      <div class="sub">Admin Panel</div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="sidebar-section-label">Overview</div>
    <a href="index.php" class="sidebar-link <?= $current==='index.php'?'active':'' ?>">
      <i class="fas fa-tachometer-alt"></i> Dashboard
    </a>

    <div class="sidebar-section-label">Billing & ERP</div>
    <a href="clients.php" class="sidebar-link <?= $current==='clients.php'?'active':'' ?>">
      <i class="fas fa-users"></i> Clients / CRM
    </a>
    <a href="catalog.php" class="sidebar-link <?= $current==='catalog.php'?'active':'' ?>">
      <i class="fas fa-boxes"></i> Item Catalog
    </a>
    <a href="work-orders.php" class="sidebar-link <?= $current==='work-orders.php'||$current==='work-order-new.php'?'active':'' ?>">
      <i class="fas fa-clipboard-list"></i> Work Orders
    </a>
    <a href="quotations.php" class="sidebar-link <?= $current==='quotations.php'||$current==='quotation-new.php'?'active':'' ?>">
      <i class="fas fa-file-alt"></i> Quotations
    </a>
    <a href="invoices.php" class="sidebar-link <?= $current==='invoices.php'?'active':'' ?>">
      <i class="fas fa-file-invoice-dollar"></i> Tax Invoices
    </a>
    <a href="payments.php" class="sidebar-link <?= $current==='payments.php'?'active':'' ?>">
      <i class="fas fa-rupee-sign"></i> Payments
    </a>
    <a href="reports.php" class="sidebar-link <?= $current==='reports.php'?'active':'' ?>">
      <i class="fas fa-chart-bar"></i> GST Reports
    </a>

    <div class="sidebar-section-label">Website CMS</div>
    <a href="services-cms.php" class="sidebar-link <?= $current==='services-cms.php'?'active':'' ?>">
      <i class="fas fa-cogs"></i> Services
    </a>
    <a href="projects-cms.php" class="sidebar-link <?= $current==='projects-cms.php'?'active':'' ?>">
      <i class="fas fa-hard-hat"></i> Projects
    </a>
    <a href="gallery-cms.php" class="sidebar-link <?= $current==='gallery-cms.php'?'active':'' ?>">
      <i class="fas fa-images"></i> Gallery
    </a>
    <a href="leads.php" class="sidebar-link <?= $current==='leads.php'?'active':'' ?>">
      <i class="fas fa-inbox"></i> Leads / Inquiries
      <?php if ($newInquiries > 0): ?>
        <span class="badge-count"><?= $newInquiries ?></span>
      <?php endif; ?>
    </a>

    <div class="sidebar-section-label">Settings</div>
    <a href="settings.php" class="sidebar-link <?= $current==='settings.php'?'active':'' ?>">
      <i class="fas fa-sliders-h"></i> Company Profile
    </a>
  </nav>

  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="sidebar-avatar"><?= strtoupper(substr($currentAdmin['username']??'A',0,1)) ?></div>
      <div class="sidebar-user-info">
        <div class="name"><?= htmlspecialchars($currentAdmin['username']??'Admin') ?></div>
        <div class="role"><?= htmlspecialchars($currentAdmin['role']??'Admin') ?></div>
      </div>
    </div>
    <a href="logout.php" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
  </div>
</aside>
