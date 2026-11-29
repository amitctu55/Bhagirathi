<?php
require_once 'auth.php';
$pdo = get_pdo();

if (empty($_SESSION['cms_csrf'])) {
    $_SESSION['cms_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['cms_csrf'];

$activeTab = sanitize_input($_GET['tab'] ?? 'hero');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = trim($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf, $token)) {
        $_SESSION['flash_err'] = 'Invalid CSRF token. Please try again.';
        redirect(BASE_URL . '/admin/frontend-cms.php?tab=' . urlencode($activeTab));
    }

    $sec = $_POST['section_key'] ?? '';
    $clean = fn(string $v): string => trim(strip_tags($v));

    if ($sec === 'hero') {
        $stats = [];
        foreach (($_POST['stat_val'] ?? []) as $idx => $val) {
            $v = $clean((string)$val);
            $l = $clean((string)($_POST['stat_lbl'][$idx] ?? ''));
            if ($v !== '' || $l !== '') {
                $stats[] = ['value' => $v, 'label' => $l];
            }
        }
        $data = [
            'brand_name'             => $clean($_POST['brand_name'] ?? 'Bhagirathi Enterprises'),
            'brand_sub'              => $clean($_POST['brand_sub'] ?? 'Est. Excellence'),
            'eyebrow'                => $clean($_POST['eyebrow'] ?? ''),
            'headline'               => $clean($_POST['headline'] ?? ''),
            'subheadline'            => $clean($_POST['subheadline'] ?? ''),
            'cta_primary'            => $clean($_POST['cta_primary'] ?? ''),
            'cta_secondary'          => $clean($_POST['cta_secondary'] ?? ''),
            'stats'                  => $stats,
            'floating_trusted_label' => $clean($_POST['floating_trusted_label'] ?? ''),
            'floating_trusted_value' => $clean($_POST['floating_trusted_value'] ?? ''),
            'floating_badge_1'       => $clean($_POST['floating_badge_1'] ?? ''),
            'floating_badge_2'       => $clean($_POST['floating_badge_2'] ?? ''),
        ];
        save_site_section($pdo, 'hero', $data, $currentAdmin, 'Updated Navigation & Hero section');
        $_SESSION['flash'] = 'Navigation & Hero section saved!';
        redirect(BASE_URL . '/admin/frontend-cms.php?tab=hero');
    }

    if ($sec === 'about') {
        $metrics = [];
        foreach (($_POST['metric_val'] ?? []) as $idx => $val) {
            $v = $clean((string)$val);
            $l = $clean((string)($_POST['metric_lbl'][$idx] ?? ''));
            if ($v !== '' || $l !== '') {
                $metrics[] = ['value' => $v, 'label' => $l];
            }
        }
        $pillars = [];
        foreach (($_POST['pillar_title'] ?? []) as $idx => $t) {
            $pt = $clean((string)$t);
            $pd = $clean((string)($_POST['pillar_desc'][$idx] ?? ''));
            if ($pt !== '' || $pd !== '') {
                $pillars[] = ['title' => $pt, 'desc' => $pd];
            }
        }
        $data = [
            'eyebrow'  => $clean($_POST['eyebrow'] ?? ''),
            'heading'  => $clean($_POST['heading'] ?? ''),
            'story_p1' => $clean($_POST['story_p1'] ?? ''),
            'story_p2' => $clean($_POST['story_p2'] ?? ''),
            'metrics'  => $metrics,
            'pillars'  => $pillars,
        ];
        save_site_section($pdo, 'about', $data, $currentAdmin, 'Updated About Us & Core Values');
        $_SESSION['flash'] = 'About Us & Core Values saved!';
        redirect(BASE_URL . '/admin/frontend-cms.php?tab=about');
    }

    if ($sec === 'headers') {
        $keys = [
            'services_eyebrow','services_title','services_subtitle',
            'projects_eyebrow','projects_title','projects_subtitle',
            'gallery_eyebrow','gallery_title','gallery_subtitle',
            'company_eyebrow','company_title','company_subtitle',
            'contact_eyebrow','contact_title','contact_subtitle',
        ];
        $data = [];
        foreach ($keys as $k) {
            $data[$k] = $clean($_POST[$k] ?? '');
        }
        save_site_section($pdo, 'headers', $data, $currentAdmin, 'Updated Section Headers & Subtitles');
        $_SESSION['flash'] = 'Section headers saved!';
        redirect(BASE_URL . '/admin/frontend-cms.php?tab=headers');
    }

    if ($sec === 'contact_footer') {
        $contactData = [
            'form_title'     => $clean($_POST['form_title'] ?? ''),
            'form_subtitle'  => $clean($_POST['form_subtitle'] ?? ''),
            'quote_btn_text' => $clean($_POST['quote_btn_text'] ?? ''),
        ];
        $footerData = [
            'tagline'      => $clean($_POST['tagline'] ?? ''),
            'bio'          => $clean($_POST['bio'] ?? ''),
            'copyright'    => $clean($_POST['copyright'] ?? ''),
            'privacy_note' => $clean($_POST['privacy_note'] ?? ''),
        ];
        save_site_section($pdo, 'contact', $contactData, $currentAdmin, 'Updated Contact Form settings');
        save_site_section($pdo, 'footer', $footerData, $currentAdmin, 'Updated Footer content');
        $_SESSION['flash'] = 'Contact & Footer content saved!';
        redirect(BASE_URL . '/admin/frontend-cms.php?tab=contact_footer');
    }
}

$sections = get_site_sections($pdo);
$hero     = $sections['hero'];
$about    = $sections['about'];
$headers  = $sections['headers'];
$contact  = $sections['contact'];
$footer   = $sections['footer'];

$auditLogs = $pdo->query("SELECT * FROM cms_audit_logs ORDER BY id DESC LIMIT 20")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Frontend Page Editor | Bhagirathi Admin</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<link href="assets/css/admin.css" rel="stylesheet">
</head>
<body>
<div class="admin-wrapper">
<?php include 'partials/sidebar.php'; ?>
<div class="admin-main">
<div class="admin-topbar">
  <button class="btn-action view me-2 d-lg-none" id="sidebarToggle"><i class="fas fa-bars"></i></button>
  <div class="topbar-title">Frontend Page Editor <small class="text-muted ms-2 fw-normal" style="font-size:.8rem;">Public Website Content</small></div>
  <div class="topbar-actions d-flex flex-wrap gap-2">
    <a href="../index.php" target="_blank" class="btn-admin-secondary"><i class="fas fa-external-link-alt me-1"></i>Preview Live Site</a>
  </div>
</div>

<div class="admin-content">
  <?php if (isset($_SESSION['flash'])): ?>
    <div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars($_SESSION['flash']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php unset($_SESSION['flash']); ?>
  <?php endif; ?>
  <?php if (isset($_SESSION['flash_err'])): ?>
    <div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars($_SESSION['flash_err']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php unset($_SESSION['flash_err']); ?>
  <?php endif; ?>

  <!-- Quick Links to Relational CMS Modules -->
  <div class="admin-card mb-3">
    <div class="admin-card-body py-2 d-flex flex-wrap align-items-center gap-2">
      <span class="text-muted me-1" style="font-size:.82rem;">Manage dynamic lists:</span>
      <a href="services-cms.php" class="btn-action view"><i class="fas fa-cogs me-1"></i>Services Cards</a>
      <a href="projects-cms.php" class="btn-action view"><i class="fas fa-hard-hat me-1"></i>Projects Showcase</a>
      <a href="gallery-cms.php" class="btn-action view"><i class="fas fa-images me-1"></i>Gallery Images</a>
      <a href="settings.php" class="btn-action view"><i class="fas fa-building me-1"></i>Company &amp; Bank Details</a>
    </div>
  </div>

  <!-- Tabs -->
  <ul class="nav nav-tabs mb-4">
    <li class="nav-item"><a class="nav-link <?= $activeTab==='hero'?'active':'' ?>" href="?tab=hero"><i class="fas fa-home me-1"></i>Nav &amp; Hero</a></li>
    <li class="nav-item"><a class="nav-link <?= $activeTab==='about'?'active':'' ?>" href="?tab=about"><i class="fas fa-info-circle me-1"></i>About &amp; Values</a></li>
    <li class="nav-item"><a class="nav-link <?= $activeTab==='headers'?'active':'' ?>" href="?tab=headers"><i class="fas fa-heading me-1"></i>Section Headers</a></li>
    <li class="nav-item"><a class="nav-link <?= $activeTab==='contact_footer'?'active':'' ?>" href="?tab=contact_footer"><i class="fas fa-envelope me-1"></i>Contact &amp; Footer</a></li>
    <li class="nav-item"><a class="nav-link <?= $activeTab==='audit'?'active':'' ?>" href="?tab=audit"><i class="fas fa-history me-1"></i>Edit History</a></li>
  </ul>

  <?php if ($activeTab === 'hero'): ?>
  <form method="POST" action="?tab=hero">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
    <input type="hidden" name="section_key" value="hero">
    <div class="form-section">
      <div class="form-section-title"><i class="fas fa-star"></i> Navigation &amp; Hero Banner</div>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="admin-form-label">Brand Name</label>
          <input type="text" name="brand_name" class="admin-form-control" value="<?= htmlspecialchars($hero['brand_name']) ?>">
        </div>
        <div class="col-md-6">
          <label class="admin-form-label">Brand Subtitle / Est. Label</label>
          <input type="text" name="brand_sub" class="admin-form-control" value="<?= htmlspecialchars($hero['brand_sub']) ?>">
        </div>
        <div class="col-md-12">
          <label class="admin-form-label">Hero Eyebrow Badge</label>
          <input type="text" name="eyebrow" class="admin-form-control" value="<?= htmlspecialchars($hero['eyebrow']) ?>">
        </div>
        <div class="col-md-12">
          <label class="admin-form-label">Main Headline</label>
          <input type="text" name="headline" class="admin-form-control" value="<?= htmlspecialchars($hero['headline']) ?>">
        </div>
        <div class="col-md-12">
          <label class="admin-form-label">Subheadline / Description</label>
          <textarea name="subheadline" class="admin-form-control" rows="2"><?= htmlspecialchars($hero['subheadline']) ?></textarea>
        </div>
        <div class="col-md-6">
          <label class="admin-form-label">Primary CTA Button</label>
          <input type="text" name="cta_primary" class="admin-form-control" value="<?= htmlspecialchars($hero['cta_primary']) ?>">
        </div>
        <div class="col-md-6">
          <label class="admin-form-label">Secondary CTA Button</label>
          <input type="text" name="cta_secondary" class="admin-form-control" value="<?= htmlspecialchars($hero['cta_secondary']) ?>">
        </div>
      </div>
    </div>

    <div class="form-section">
      <div class="form-section-title"><i class="fas fa-chart-line"></i> Hero Stats &amp; Floating Badges</div>
      <div class="row g-2 mb-3">
        <?php foreach ($hero['stats'] as $st): ?>
        <div class="col-md-3">
          <input type="text" name="stat_val[]" class="admin-form-control mb-1 fw-bold" value="<?= htmlspecialchars($st['value']) ?>" placeholder="150+">
          <input type="text" name="stat_lbl[]" class="admin-form-control" value="<?= htmlspecialchars($st['label']) ?>" placeholder="Projects Done">
        </div>
        <?php endforeach; ?>
      </div>
      <div class="row g-3">
        <div class="col-md-3">
          <label class="admin-form-label">Floating Callout Label</label>
          <input type="text" name="floating_trusted_label" class="admin-form-control" value="<?= htmlspecialchars($hero['floating_trusted_label']) ?>">
        </div>
        <div class="col-md-3">
          <label class="admin-form-label">Floating Callout Value</label>
          <input type="text" name="floating_trusted_value" class="admin-form-control" value="<?= htmlspecialchars($hero['floating_trusted_value']) ?>">
        </div>
        <div class="col-md-3">
          <label class="admin-form-label">Floating Badge 1</label>
          <input type="text" name="floating_badge_1" class="admin-form-control" value="<?= htmlspecialchars($hero['floating_badge_1']) ?>">
        </div>
        <div class="col-md-3">
          <label class="admin-form-label">Floating Badge 2</label>
          <input type="text" name="floating_badge_2" class="admin-form-control" value="<?= htmlspecialchars($hero['floating_badge_2']) ?>">
        </div>
      </div>
    </div>
    <button type="submit" class="btn-admin-primary"><i class="fas fa-save me-1"></i>Save Nav &amp; Hero</button>
  </form>

  <?php elseif ($activeTab === 'about'): ?>
  <form method="POST" action="?tab=about">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
    <input type="hidden" name="section_key" value="about">
    <div class="form-section">
      <div class="form-section-title"><i class="fas fa-book-open"></i> Our Story</div>
      <div class="row g-3">
        <div class="col-md-4">
          <label class="admin-form-label">Section Eyebrow</label>
          <input type="text" name="eyebrow" class="admin-form-control" value="<?= htmlspecialchars($about['eyebrow']) ?>">
        </div>
        <div class="col-md-8">
          <label class="admin-form-label">Section Heading</label>
          <input type="text" name="heading" class="admin-form-control" value="<?= htmlspecialchars($about['heading']) ?>">
        </div>
        <div class="col-md-6">
          <label class="admin-form-label">Story Paragraph 1</label>
          <textarea name="story_p1" class="admin-form-control" rows="4"><?= htmlspecialchars($about['story_p1']) ?></textarea>
        </div>
        <div class="col-md-6">
          <label class="admin-form-label">Story Paragraph 2</label>
          <textarea name="story_p2" class="admin-form-control" rows="4"><?= htmlspecialchars($about['story_p2']) ?></textarea>
        </div>
      </div>
    </div>

    <div class="form-section">
      <div class="form-section-title"><i class="fas fa-tachometer-alt"></i> About Metrics</div>
      <div class="row g-2">
        <?php foreach ($about['metrics'] as $mt): ?>
        <div class="col-md-3">
          <input type="text" name="metric_val[]" class="admin-form-control mb-1 fw-bold" value="<?= htmlspecialchars($mt['value']) ?>">
          <input type="text" name="metric_lbl[]" class="admin-form-control" value="<?= htmlspecialchars($mt['label']) ?>">
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="form-section">
      <div class="form-section-title d-flex justify-content-between align-items-center">
        <span><i class="fas fa-gem"></i> Core Value Pillars</span>
        <button type="button" class="btn-admin-secondary btn-sm" id="add-pillar-btn"><i class="fas fa-plus me-1"></i>Add Pillar</button>
      </div>
      <div id="pillars-list" class="d-grid gap-2">
        <?php foreach ($about['pillars'] as $pl): ?>
        <div class="row g-2 align-items-start pillar-row p-2 border rounded">
          <div class="col-md-4">
            <input type="text" name="pillar_title[]" class="admin-form-control" value="<?= htmlspecialchars($pl['title']) ?>" placeholder="Pillar Title">
          </div>
          <div class="col-md-7">
            <input type="text" name="pillar_desc[]" class="admin-form-control" value="<?= htmlspecialchars($pl['desc']) ?>" placeholder="Short description">
          </div>
          <div class="col-md-1 text-end">
            <button type="button" class="btn-action delete remove-pillar"><i class="fas fa-trash"></i></button>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <button type="submit" class="btn-admin-primary"><i class="fas fa-save me-1"></i>Save About &amp; Values</button>
  </form>

  <?php elseif ($activeTab === 'headers'): ?>
  <form method="POST" action="?tab=headers">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
    <input type="hidden" name="section_key" value="headers">
    <?php
    $blocks = [
        'services' => 'Services Section (What We Do)',
        'projects' => 'Projects Section (Our Work)',
        'gallery'  => 'Gallery Section (Our Work in Pictures)',
        'company'  => 'Official Company Details Section',
        'contact'  => 'Contact Us Section',
    ];
    foreach ($blocks as $prefix => $label): ?>
    <div class="form-section">
      <div class="form-section-title"><?= $label ?></div>
      <div class="row g-3">
        <div class="col-md-3">
          <label class="admin-form-label">Eyebrow</label>
          <input type="text" name="<?= $prefix ?>_eyebrow" class="admin-form-control" value="<?= htmlspecialchars($headers[$prefix.'_eyebrow'] ?? '') ?>">
        </div>
        <div class="col-md-4">
          <label class="admin-form-label">Title</label>
          <input type="text" name="<?= $prefix ?>_title" class="admin-form-control" value="<?= htmlspecialchars($headers[$prefix.'_title'] ?? '') ?>">
        </div>
        <div class="col-md-5">
          <label class="admin-form-label">Subtitle</label>
          <input type="text" name="<?= $prefix ?>_subtitle" class="admin-form-control" value="<?= htmlspecialchars($headers[$prefix.'_subtitle'] ?? '') ?>">
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    <button type="submit" class="btn-admin-primary"><i class="fas fa-save me-1"></i>Save Section Headers</button>
  </form>

  <?php elseif ($activeTab === 'contact_footer'): ?>
  <form method="POST" action="?tab=contact_footer">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
    <input type="hidden" name="section_key" value="contact_footer">
    <div class="form-section">
      <div class="form-section-title"><i class="fas fa-paper-plane"></i> Contact Form &amp; Quote Button</div>
      <div class="row g-3">
        <div class="col-md-4">
          <label class="admin-form-label">Contact Form Title</label>
          <input type="text" name="form_title" class="admin-form-control" value="<?= htmlspecialchars($contact['form_title']) ?>">
        </div>
        <div class="col-md-5">
          <label class="admin-form-label">Contact Form Subtitle</label>
          <input type="text" name="form_subtitle" class="admin-form-control" value="<?= htmlspecialchars($contact['form_subtitle']) ?>">
        </div>
        <div class="col-md-3">
          <label class="admin-form-label">Header Quote Button</label>
          <input type="text" name="quote_btn_text" class="admin-form-control" value="<?= htmlspecialchars($contact['quote_btn_text']) ?>">
        </div>
      </div>
    </div>

    <div class="form-section">
      <div class="form-section-title"><i class="fas fa-shoe-prints"></i> Footer Content</div>
      <div class="row g-3">
        <div class="col-md-4">
          <label class="admin-form-label">Footer Tagline</label>
          <input type="text" name="tagline" class="admin-form-control" value="<?= htmlspecialchars($footer['tagline']) ?>">
        </div>
        <div class="col-md-8">
          <label class="admin-form-label">Footer Bio</label>
          <input type="text" name="bio" class="admin-form-control" value="<?= htmlspecialchars($footer['bio']) ?>">
        </div>
        <div class="col-md-6">
          <label class="admin-form-label">Copyright Line</label>
          <input type="text" name="copyright" class="admin-form-control" value="<?= htmlspecialchars($footer['copyright']) ?>">
        </div>
        <div class="col-md-6">
          <label class="admin-form-label">Privacy / Compliance Note</label>
          <input type="text" name="privacy_note" class="admin-form-control" value="<?= htmlspecialchars($footer['privacy_note']) ?>">
        </div>
      </div>
    </div>
    <button type="submit" class="btn-admin-primary"><i class="fas fa-save me-1"></i>Save Contact &amp; Footer</button>
  </form>

  <?php else: ?>
  <div class="admin-card">
    <div class="admin-card-header"><h6><i class="fas fa-history"></i> Recent Frontend Content Edits</h6></div>
    <div class="admin-card-body p-0">
      <div class="table-responsive">
        <table class="admin-table w-100">
          <thead><tr><th>Date &amp; Time</th><th>Edited By</th><th>Section</th><th>Summary</th></tr></thead>
          <tbody>
            <?php foreach ($auditLogs as $log): ?>
            <tr>
              <td class="text-muted" style="font-size:.82rem;"><?= date('d M Y, h:i A', strtotime($log['created_at'])) ?></td>
              <td class="fw-semibold text-navy"><?= htmlspecialchars($log['admin_name']) ?></td>
              <td><span class="badge-status badge-sent"><?= htmlspecialchars($log['section_key']) ?></span></td>
              <td><?= htmlspecialchars($log['summary']) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$auditLogs): ?>
            <tr><td colspan="4" class="text-center text-muted py-4">No frontend edits logged yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>
</div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(function(){
  $('#sidebarToggle').on('click', function(){ $('.admin-sidebar').toggleClass('open'); });
  $('#add-pillar-btn').on('click', function(){
    $('#pillars-list').append(
      '<div class="row g-2 align-items-start pillar-row p-2 border rounded">' +
        '<div class="col-md-4"><input type="text" name="pillar_title[]" class="admin-form-control" placeholder="Pillar Title"></div>' +
        '<div class="col-md-7"><input type="text" name="pillar_desc[]" class="admin-form-control" placeholder="Short description"></div>' +
        '<div class="col-md-1 text-end"><button type="button" class="btn-action delete remove-pillar"><i class="fas fa-trash"></i></button></div>' +
      '</div>'
    );
  });
  $(document).on('click', '.remove-pillar', function(){ $(this).closest('.pillar-row').remove(); });
});
</script>
</body>
</html>
