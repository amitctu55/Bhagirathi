<?php
/**
 * index.php — Public Homepage
 * Bhagirathi Enterprises
 *
 * Sections: Navbar | Hero | About | Services | Projects | Gallery |
 *           Company Details | Contact | Footer | Modals
 */

// ── Bootstrap application ─────────────────────────────────────────────────────
require_once 'includes/security.php';
start_secure_session();
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/cms-content.php';

$cms      = get_site_sections(get_pdo());
$cmsHero  = $cms['hero'];
$cmsAbout = $cms['about'];
$cmsHead  = $cms['headers'];
$cmsCont  = $cms['contact'];
$cmsFoot  = $cms['footer'];

// ── Fetch: Company Settings ───────────────────────────────────────────────────
$settings = get_company_settings();
$company_name    = $settings['company_name']    ?? $cmsHero['brand_name'] ?? 'Bhagirathi Enterprises';
$company_phone   = $settings['phone']           ?? $settings['company_phone']   ?? '+91 98765 43210';
$company_email   = $settings['email']           ?? $settings['company_email']   ?? 'info@bhagirathi.online';
$company_address = trim(($settings['address'] ?? $settings['company_address'] ?? 'Dehradun, Uttarakhand, India') . (!empty($settings['city']) ? ', ' . $settings['city'] : '') . (!empty($settings['state']) ? ', ' . $settings['state'] : '') . (!empty($settings['pincode']) ? ' - ' . $settings['pincode'] : ''), ', -');
$company_gstin   = $settings['gstin']           ?? '05XXXXX0000X1ZX';
$company_pan     = $settings['pan']             ?? 'XXXXX0000X';
$company_msme    = $settings['msme_number']     ?? $settings['msme_udyam']      ?? 'UDYAM-UK-00-0000000';
$company_cin     = $settings['cin']             ?: '—';
$bank_name       = $settings['bank_name']       ?? 'State Bank of India';
$bank_account    = $settings['account_number']  ?? $settings['bank_account']    ?? 'XXXXXXXXXXXXXXXX';
$bank_ifsc       = $settings['ifsc']            ?? $settings['bank_ifsc']       ?? 'SBIN0XXXXXX';
$bank_branch     = $settings['branch']          ?? $settings['bank_branch']     ?? 'Dehradun Main Branch';
$bank_upi        = $settings['upi_id']          ?: ($settings['bank_upi'] ?? '—');
$working_hours   = $settings['working_hours']   ?? 'Mon–Sat: 9:00 AM – 6:00 PM';
$whatsapp_no     = $settings['whatsapp']        ?? preg_replace('/\D+/', '', $company_phone);
$logo_src        = (!empty($settings['logo_path']) && file_exists(__DIR__ . '/' . ltrim($settings['logo_path'], '/'))) ? ltrim($settings['logo_path'], '/') : 'assets/images/logo.png';

// ── Fetch: Services (with fallback) ──────────────────────────────────────────
$services = [];
try {
    $pdo  = get_pdo();
    $stmt = $pdo->query("SELECT * FROM services WHERE status = 'active' ORDER BY sort_order ASC LIMIT 6");
    $services = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('[Bhagirathi] Services fetch: ' . $e->getMessage());
}

// Fallback services if DB is empty
if (empty($services)) {
    $services = [
        ['id'=>1,'icon_class'=>'fa-truck-loading','title'=>'Supply','short_description'=>'Bulk and recurring supply of goods, materials, consumables, and institutional/commercial essentials with dependable logistics and GST billing.','key_deliverables'=>'Bulk & Recurring Procurement|Institutional & Commercial Essentials|Timely Dispatch & GST Billing'],
        ['id'=>2,'icon_class'=>'fa-file-signature','title'=>'Contract Work','short_description'=>'Manpower, operational, maintenance, and vendor/service contracts executed under clear SLAs, documentation, and statutory compliance.','key_deliverables'=>'SLA-Driven Execution|Manpower & Vendor Operations|Full Statutory Compliance'],
        ['id'=>3,'icon_class'=>'fa-utensils','title'=>'Catering','short_description'=>'Hygienic, scalable catering for corporate functions, institutional events, public programs, and large gatherings with customizable menus and on-site service.','key_deliverables'=>'Corporate & Institutional Catering|Customizable Hygienic Menus|On-Site Service & Logistics'],
        ['id'=>4,'icon_class'=>'fa-calendar-check','title'=>'Event Planning','short_description'=>'End-to-end planning, coordination, stage/setup management, logistics, and on-ground execution for corporate events, exhibitions, seminars, and institutional programs.','key_deliverables'=>'Stage, Venue & Setup Management|Corporate & Institutional Events|On-Ground Coordination'],
        ['id'=>5,'icon_class'=>'fa-landmark','title'=>'Government Tender Work','short_description'=>'End-to-end participation and execution for government, PSU, and municipal tenders—covering bid documentation, compliance alignment, BOQ/rate adherence, timely delivery, and billing.','key_deliverables'=>'Bid & Compliance Documentation|BOQ & Rate-Contract Adherence|Timely Fulfillment & GST Billing'],
    ];
}

// ── Fetch: Projects (with fallback, encoded for JS) ───────────────────────────
$projects = [];
try {
    $pdo  = get_pdo();
    $stmt = $pdo->query("SELECT * FROM projects ORDER BY created_at DESC LIMIT 6");
    $projects = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('[Bhagirathi] Projects fetch: ' . $e->getMessage());
}
if (empty($projects)) {
    $projects = [
        ['id'=>1,'title'=>'Institutional & Office Supply Mandate','client'=>'Regional Institutions, Varanasi','scope'=>'Supply — Bulk Consumables & Essentials','status'=>'Ongoing','project_date'=>'2026-11-01','category'=>'ongoing'],
        ['id'=>2,'title'=>'Annual Vendor & Maintenance Contract','client'=>'Commercial & Institutional Clients, UP','scope'=>'Contract Work — SLA-Driven Operations','status'=>'Ongoing','project_date'=>'2026-10-01','category'=>'ongoing'],
        ['id'=>3,'title'=>'Corporate Conference & Institutional Catering','client'=>'Corporate & Public Programs, Varanasi','scope'=>'Catering — Multi-Day Hygienic Meal Service','status'=>'Completed','project_date'=>'2026-09-15','category'=>'completed'],
        ['id'=>4,'title'=>'Seminar, Exhibition & Stage Setup','client'=>'Institutional & Corporate Hosts, UP','scope'=>'Event Planning — End-to-End Execution','status'=>'Completed','project_date'=>'2026-08-20','category'=>'completed'],
        ['id'=>5,'title'=>'Public Department Rate-Contract Supply','client'=>'Government & PSU Procurement, UP','scope'=>'Government Tender Work — BOQ Fulfillment','status'=>'Ongoing','project_date'=>'2026-11-15','category'=>'ongoing'],
    ];
}
$projects_json = json_encode($projects, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP);

// ── Fetch: Gallery (with fallback) ────────────────────────────────────────────
$gallery_items = [];
try {
    $pdo  = get_pdo();
    $stmt = $pdo->query("SELECT * FROM gallery WHERE status = 'active' ORDER BY sort_order ASC LIMIT 12");
    $gallery_items = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('[Bhagirathi] Gallery fetch: ' . $e->getMessage());
}
// Fallback colours for placeholder cards
$placeholder_colors  = ['#0D8A72','#0B2239','#D4AF37','#1a3a5c','#0a7260','#b8942a','#0e2d4a','#10a688'];
$placeholder_cats    = ['supply','contracts','catering','events','govt-tenders','supply','catering','events'];
$placeholder_labels  = ['Supply & Logistics','Contract Operations','Corporate Catering','Event Stage & Setup','Government Tender Dispatch','Bulk Inventory & Delivery','Institutional Catering','Seminar & Exhibition'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <!-- ══════════════════════════════════════════════════════
       META & TITLE
  ══════════════════════════════════════════════════════ -->
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Bhagirathi Enterprises (Varanasi, Uttar Pradesh) — Trusted partner for Supply, Contract Work, Catering, Event Planning, and Government Tender Work across UP, Uttarakhand, and North India.">
  <meta property="og:title" content="Bhagirathi Enterprises | Supply, Contracts, Catering, Events & Govt. Tenders">
  <meta property="og:description" content="MSME & GST-compliant enterprise in Varanasi, UP delivering reliable Supply, Contract Work, Catering, Event Planning, and Government Tender fulfillment.">
  <meta property="og:image" content="<?= BASE_URL ?>/assets/images/og-image.jpg">
  <meta property="og:url" content="<?= BASE_URL ?>">
  <meta property="og:type" content="website">
  <meta name="twitter:card" content="summary_large_image">
  <title>Bhagirathi Enterprises | Rooted in Purity &amp; Heritage</title>
  <link rel="icon" type="image/png" href="<?= htmlspecialchars($logo_src) ?>">
  <link rel="apple-touch-icon" href="<?= htmlspecialchars($logo_src) ?>">

  <!-- ── Google Fonts ── -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

  <!-- ── Bootstrap 5.3 CSS ── -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

  <!-- ── Font Awesome 6 ── -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

  <!-- ── Brand Stylesheet ── -->
  <link rel="stylesheet" href="assets/css/style.css">

  <!-- ── Inline page-specific styles ── -->
  <style>
    /* ── Navbar ──────────────────────────────────────────── */
    .be-navbar {
      position: sticky; top: 0; z-index: 1050;
      padding: .75rem 0;
      background: rgba(11,34,57,.72);
      backdrop-filter: blur(16px) saturate(180%);
      -webkit-backdrop-filter: blur(16px) saturate(180%);
      border-bottom: 1px solid rgba(212,175,55,.15);
      transition: all .4s ease;
    }
    .be-navbar.scrolled {
      background: rgba(11,34,57,.97);
      box-shadow: 0 4px 32px rgba(0,0,0,.35);
      padding: .5rem 0;
    }
    .navbar-brand .brand-name { font-family: 'Playfair Display',serif; font-size: 1.25rem; color: #fff; font-weight: 700; line-height: 1.1; }
    .navbar-brand .brand-est  { font-size: .65rem; letter-spacing: .12em; color: #D4AF37; text-transform: uppercase; }
    .be-navbar .nav-link { color: rgba(255,255,255,.85) !important; font-size: .9rem; font-weight: 500; padding: .5rem .85rem !important; border-radius: 6px; transition: all .25s; }
    .be-navbar .nav-link:hover, .be-navbar .nav-link.active-link { color: #D4AF37 !important; }
    .btn-quote { background: linear-gradient(135deg,#D4AF37,#b8942a); color: #0B2239 !important; font-weight: 600; border-radius: 50px; padding: .45rem 1.3rem !important; border: none; font-size: .88rem; }
    .btn-quote:hover { background: linear-gradient(135deg,#e8c84a,#D4AF37); transform: translateY(-1px); box-shadow: 0 4px 16px rgba(212,175,55,.4); }
    .navbar-toggler { border-color: rgba(212,175,55,.4); }
    .navbar-toggler-icon { filter: invert(1); }

    /* ── Hero ────────────────────────────────────────────── */
    #hero {
      min-height: 100vh; display: flex; align-items: center;
      background: linear-gradient(135deg, #071829 0%, #0B2239 55%, #0a2a40 100%);
      position: relative; overflow: hidden; padding: 100px 0 60px;
    }
    #hero::before {
      content:''; position:absolute; top:0; right:0; width:65%; height:100%;
      background: radial-gradient(ellipse at 80% 50%, rgba(13,138,114,.22) 0%, transparent 70%);
      pointer-events:none;
    }
    .hero-eyebrow { font-size:.72rem; letter-spacing:.2em; color:#D4AF37; text-transform:uppercase; font-weight:600; }
    .hero-headline { font-family:'Playfair Display',serif; font-size:clamp(2.2rem,5vw,3.8rem); color:#fff; line-height:1.15; font-weight:900; }
    .hero-headline .accent { color:#0D8A72; }
    .hero-sub { color:rgba(255,255,255,.75); font-size:1.05rem; max-width:520px; line-height:1.75; }
    .btn-hero-primary { background:linear-gradient(135deg,#0D8A72,#0a7260); color:#fff; border-radius:50px; padding:.7rem 1.8rem; font-weight:600; border:none; transition:all .3s; }
    .btn-hero-primary:hover { background:linear-gradient(135deg,#10a688,#0D8A72); transform:translateY(-2px); box-shadow:0 8px 24px rgba(13,138,114,.4); color:#fff; }
    .btn-hero-outline { border:2px solid rgba(255,255,255,.4); color:#fff; border-radius:50px; padding:.68rem 1.8rem; font-weight:600; background:transparent; transition:all .3s; }
    .btn-hero-outline:hover { border-color:#D4AF37; color:#D4AF37; transform:translateY(-2px); }

    /* Stats strip */
    .stats-strip { display:flex; gap:2rem; flex-wrap:wrap; margin-top:2.5rem; }
    .stat-item .stat-num { font-family:'Playfair Display',serif; font-size:1.9rem; font-weight:900; color:#D4AF37; line-height:1; }
    .stat-item .stat-label { font-size:.75rem; color:rgba(255,255,255,.65); letter-spacing:.05em; margin-top:2px; }

    /* Hero visual */
    .hero-visual { position:relative; display:flex; align-items:center; justify-content:center; }
    .float-card {
      position:absolute; background:rgba(255,255,255,.1); backdrop-filter:blur(12px);
      border:1px solid rgba(255,255,255,.18); border-radius:14px; padding:.85rem 1.2rem;
      display:flex; align-items:center; gap:.75rem; color:#fff; font-size:.85rem; font-weight:500;
      animation: floatCard 4s ease-in-out infinite;
    }
    .float-card:nth-child(2) { animation-delay:-2s; }
    .float-card .fc-icon { width:36px; height:36px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:1.1rem; }
    .float-card-1 { top:12%; left:-5%; }
    .float-card-2 { bottom:16%; right:-5%; }
    @keyframes floatCard { 0%,100%{transform:translateY(0)} 50%{transform:translateY(-10px)} }
    .iso-badge {
      position:absolute; bottom:8%; left:50%; transform:translateX(-50%);
      background:linear-gradient(135deg,#D4AF37,#b8942a); color:#0B2239;
      padding:.45rem 1.1rem; border-radius:50px; font-size:.78rem; font-weight:700;
      white-space:nowrap; letter-spacing:.04em; box-shadow:0 4px 16px rgba(212,175,55,.4);
    }

    /* ── Wave dividers ───────────────────────────────────── */
    .wave-divider { display:block; width:100%; line-height:0; overflow:hidden; }

    /* ── About ───────────────────────────────────────────── */
    #about { padding:90px 0; background:var(--offwhite,#FAF9F6); }
    .counter-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:1rem; margin:1.8rem 0; }
    .counter-box { background:#fff; border-radius:12px; padding:1.1rem; text-align:center; box-shadow:0 2px 12px rgba(11,34,57,.07); }
    .counter-box .c-num { font-family:'Playfair Display',serif; font-size:2rem; font-weight:900; color:#0B2239; }
    .counter-box .c-label { font-size:.75rem; color:#6C757D; }
    .value-item { display:flex; align-items:center; gap:.85rem; padding:.6rem 0; }
    .value-icon { width:42px; height:42px; border-radius:10px; background:rgba(13,138,114,.12); color:#0D8A72; display:flex; align-items:center; justify-content:center; font-size:1.1rem; flex-shrink:0; }

    /* ── Services ────────────────────────────────────────── */
    #services { padding:90px 0; background:#fff; }
    .service-card {
      border:1px solid #E9ECEF; border-radius:16px; padding:2rem 1.5rem;
      transition:all .35s; background:#fff; height:100%;
    }
    .service-card:hover { border-color:#0D8A72; transform:translateY(-6px); box-shadow:0 16px 48px rgba(11,34,57,.12); }
    .service-icon-wrap { width:56px; height:56px; border-radius:14px; display:flex; align-items:center; justify-content:center; font-size:1.4rem; margin-bottom:1.1rem; background:linear-gradient(135deg,rgba(13,138,114,.12),rgba(13,138,114,.05)); color:#0D8A72; }
    .deliverable-list li { font-size:.83rem; color:#6C757D; padding:.2rem 0; display:flex; align-items:center; gap:.5rem; }
    .deliverable-list li::before { content:'✓'; color:#0D8A72; font-weight:700; font-size:.9rem; }
    .btn-inquire { border:1.5px solid #0D8A72; color:#0D8A72; border-radius:50px; padding:.4rem 1.2rem; font-size:.83rem; font-weight:600; background:transparent; transition:all .3s; }
    .btn-inquire:hover { background:#0D8A72; color:#fff; }

    /* ── Projects ────────────────────────────────────────── */
    #projects { padding:90px 0; background:#0B2239; }
    #projects h2, #projects .section-label { color:#fff; }
    .filter-tabs .btn-filter {
      border:1.5px solid rgba(255,255,255,.25); background:transparent; color:rgba(255,255,255,.75);
      border-radius:50px; padding:.45rem 1.3rem; font-size:.87rem; font-weight:500; cursor:pointer; transition:all .3s;
    }
    .filter-tabs .btn-filter.active, .filter-tabs .btn-filter:hover { background:#D4AF37; border-color:#D4AF37; color:#0B2239; }
    .project-card {
      background:rgba(255,255,255,.06); border:1px solid rgba(255,255,255,.12);
      border-radius:16px; overflow:hidden; transition:all .35s; height:100%;
    }
    .project-card:hover { background:rgba(255,255,255,.1); transform:translateY(-4px); border-color:rgba(13,138,114,.4); }
    .proj-img-wrap { height:160px; overflow:hidden; display:flex; align-items:center; justify-content:center; background:rgba(13,138,114,.12); }
    .proj-badge { font-size:.7rem; font-weight:700; border-radius:50px; padding:.25rem .75rem; letter-spacing:.05em; }
    .proj-badge.completed { background:rgba(13,138,114,.2); color:#10a688; border:1px solid rgba(13,138,114,.35); }
    .proj-badge.ongoing   { background:rgba(212,175,55,.2); color:#D4AF37; border:1px solid rgba(212,175,55,.35); }
    .proj-title { font-family:'Playfair Display',serif; color:#fff; font-size:1rem; font-weight:700; }
    .proj-meta  { font-size:.8rem; color:rgba(255,255,255,.6); }

    /* ── Gallery ─────────────────────────────────────────── */
    #gallery { padding:90px 0; background:#FAF9F6; }
    .gallery-tabs .btn-gtab { border:1.5px solid #E9ECEF; background:#fff; color:#6C757D; border-radius:50px; padding:.45rem 1.2rem; font-size:.85rem; font-weight:500; cursor:pointer; transition:all .3s; }
    .gallery-tabs .btn-gtab.active, .gallery-tabs .btn-gtab:hover { background:#0D8A72; border-color:#0D8A72; color:#fff; }
    .gallery-grid { columns:3; column-gap:1rem; }
    @media(max-width:768px){ .gallery-grid{columns:2;} }
    @media(max-width:480px){ .gallery-grid{columns:1;} }
    .gallery-item { break-inside:avoid; margin-bottom:1rem; border-radius:12px; overflow:hidden; cursor:pointer; position:relative; }
    .gallery-item .g-overlay { position:absolute; inset:0; background:rgba(11,34,57,.5); opacity:0; transition:.3s; display:flex; align-items:center; justify-content:center; color:#fff; font-size:1.5rem; }
    .gallery-item:hover .g-overlay { opacity:1; }
    .g-placeholder { display:flex; align-items:center; justify-content:center; border-radius:12px; }

    /* ── Company Details ─────────────────────────────────── */
    #company-details { padding:90px 0; background:#0B2239; }
    #company-details h2, #company-details .section-label { color:#fff; }
    .detail-card { background:rgba(255,255,255,.07); border:1px solid rgba(255,255,255,.12); border-radius:14px; padding:1.3rem 1.5rem; transition:all .3s; }
    .detail-card:hover { background:rgba(255,255,255,.12); border-color:rgba(212,175,55,.3); }
    .detail-card .d-label { font-size:.7rem; color:rgba(255,255,255,.5); letter-spacing:.1em; text-transform:uppercase; margin-bottom:.35rem; }
    .detail-card .d-icon { font-size:1.3rem; color:#D4AF37; margin-bottom:.6rem; }
    .detail-card .d-value { font-size:.95rem; color:#fff; font-weight:600; word-break:break-all; }
    .bank-box { background:linear-gradient(135deg,rgba(13,138,114,.15),rgba(11,34,57,.5)); border:1px solid rgba(13,138,114,.35); border-radius:16px; padding:2rem; }
    .bank-box .bk-row { display:flex; justify-content:space-between; align-items:center; padding:.55rem 0; border-bottom:1px solid rgba(255,255,255,.08); }
    .bank-box .bk-row:last-child { border-bottom:none; }
    .bank-box .bk-key { font-size:.8rem; color:rgba(255,255,255,.55); }
    .bank-box .bk-val { font-size:.9rem; color:#fff; font-weight:600; }

    /* ── Contact ─────────────────────────────────────────── */
    #contact { padding:90px 0; background:#FAF9F6; }
    .contact-info-item { display:flex; align-items:flex-start; gap:1rem; padding:.85rem 0; border-bottom:1px solid #E9ECEF; }
    .contact-info-item:last-child { border-bottom:none; }
    .ci-icon { width:44px; height:44px; border-radius:12px; background:#0B2239; color:#D4AF37; display:flex; align-items:center; justify-content:center; font-size:1rem; flex-shrink:0; }
    .ci-label { font-size:.72rem; color:#6C757D; letter-spacing:.08em; text-transform:uppercase; }
    .ci-val { font-size:.93rem; font-weight:600; color:#0B2239; }
    .contact-form .form-control, .contact-form .form-select { border:1.5px solid #E9ECEF; border-radius:10px; padding:.7rem 1rem; font-size:.9rem; transition:border .25s; }
    .contact-form .form-control:focus, .contact-form .form-select:focus { border-color:#0D8A72; box-shadow:0 0 0 3px rgba(13,138,114,.1); }
    .btn-send { background:linear-gradient(135deg,#0D8A72,#0a7260); color:#fff; border:none; border-radius:50px; padding:.7rem 2rem; font-weight:600; transition:all .3s; }
    .btn-send:hover { background:linear-gradient(135deg,#10a688,#0D8A72); transform:translateY(-2px); box-shadow:0 8px 24px rgba(13,138,114,.35); color:#fff; }
    .map-wrapper { border-radius:16px; overflow:hidden; border:3px solid #fff; box-shadow:0 8px 32px rgba(11,34,57,.12); }

    /* ── Footer ──────────────────────────────────────────── */
    #footer { background:#071829; padding:70px 0 0; }
    #footer h6 { font-family:'Playfair Display',serif; color:#fff; font-size:1rem; margin-bottom:1.1rem; }
    #footer p, #footer a, #footer li { color:rgba(255,255,255,.65); font-size:.87rem; }
    #footer a:hover { color:#D4AF37; }
    #footer ul li { padding:.28rem 0; }
    #footer ul li::before { content:'›'; color:#0D8A72; margin-right:.4rem; }
    .footer-social a { width:38px; height:38px; border-radius:50%; background:rgba(255,255,255,.08); display:inline-flex; align-items:center; justify-content:center; color:rgba(255,255,255,.7); transition:all .3s; margin-right:.35rem; }
    .footer-social a:hover { background:#D4AF37; color:#0B2239; transform:translateY(-2px); }
    .footer-bottom { background:#050e1a; padding:1.1rem 0; margin-top:3rem; }
    .footer-bottom p { color:rgba(255,255,255,.45); font-size:.82rem; margin:0; }
    .footer-bottom .admin-link { color:rgba(255,255,255,.25); font-size:.75rem; }
    .footer-bottom .admin-link:hover { color:#D4AF37; }

    /* ── WhatsApp Float ──────────────────────────────────── */
    .whatsapp-float {
      position:fixed; bottom:28px; right:28px; z-index:1060;
      width:56px; height:56px; background:#25D366; border-radius:50%;
      display:flex; align-items:center; justify-content:center;
      color:#fff; font-size:1.5rem; box-shadow:0 4px 20px rgba(37,211,102,.5);
      animation:waPulse 2.5s ease-in-out infinite; text-decoration:none;
    }
    @keyframes waPulse { 0%,100%{box-shadow:0 4px 20px rgba(37,211,102,.5)} 50%{box-shadow:0 4px 36px rgba(37,211,102,.75),0 0 0 10px rgba(37,211,102,.12)} }

    /* ── Scroll-reveal ───────────────────────────────────── */
    .reveal { opacity:0; transform:translateY(28px); transition:opacity .65s ease, transform .65s ease; }
    .reveal.visible { opacity:1; transform:translateY(0); }
    .reveal-left  { opacity:0; transform:translateX(-36px); transition:opacity .7s ease, transform .7s ease; }
    .reveal-right { opacity:0; transform:translateX(36px);  transition:opacity .7s ease, transform .7s ease; }
    .reveal-left.visible, .reveal-right.visible { opacity:1; transform:translateX(0); }

    /* ── Toast ───────────────────────────────────────────── */
    .toast-container { position:fixed; bottom:24px; left:50%; transform:translateX(-50%); z-index:9999; }

    /* ── Lightbox ────────────────────────────────────────── */
    #lightboxModal .modal-content { background:#000; border:none; }
    #lightboxModal img { max-height:80vh; object-fit:contain; border-radius:8px; }
    .lb-nav { position:absolute; top:50%; transform:translateY(-50%); background:rgba(255,255,255,.12); border:none; color:#fff; font-size:1.5rem; width:46px; height:46px; border-radius:50%; display:flex; align-items:center; justify-content:center; cursor:pointer; transition:all .3s; z-index:10; }
    .lb-nav:hover { background:rgba(212,175,55,.7); }
    .lb-prev { left:10px; } .lb-next { right:10px; }

    /* ── Misc ────────────────────────────────────────────── */
    .section-label { display:inline-block; font-size:.72rem; font-weight:700; letter-spacing:.18em; text-transform:uppercase; color:#0D8A72; background:rgba(13,138,114,.1); padding:.3rem .9rem; border-radius:50px; margin-bottom:.85rem; }
    .section-label.light { color:#D4AF37; background:rgba(212,175,55,.12); }
    .section-title { font-family:'Playfair Display',serif; }
  </style>
</head>
<body>

<!-- ══════════════════════════════════════════════════════════════════════════
     NAVBAR — sticky glassmorphism
══════════════════════════════════════════════════════════════════════════ -->
<nav class="navbar navbar-expand-lg be-navbar" id="mainNav">
  <div class="container">

    <!-- Brand / Logo -->
    <a class="navbar-brand d-flex align-items-center gap-2" href="#hero">
      <img src="<?= htmlspecialchars($logo_src) ?>" alt="<?= htmlspecialchars($company_name) ?> Logo" height="44"
           onerror="this.style.display='none'">
      <div>
        <div class="brand-name"><?= htmlspecialchars($cmsHero['brand_name']) ?></div>
        <div class="brand-est"><?= htmlspecialchars($cmsHero['brand_sub']) ?></div>
      </div>
    </a>

    <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse"
            data-bs-target="#navMenu" aria-controls="navMenu" aria-expanded="false"
            aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="navMenu">
      <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1 py-3 py-lg-0">
        <li class="nav-item"><a class="nav-link" href="#hero">Home</a></li>
        <li class="nav-item"><a class="nav-link" href="#about">About Us</a></li>
        <li class="nav-item"><a class="nav-link" href="#services">Services</a></li>
        <li class="nav-item"><a class="nav-link" href="#projects">Projects</a></li>
        <li class="nav-item"><a class="nav-link" href="#gallery">Gallery</a></li>
        <li class="nav-item"><a class="nav-link" href="#company-details">Company Details</a></li>
        <li class="nav-item"><a class="nav-link" href="#contact">Contact Us</a></li>
        <li class="nav-item ms-lg-2 mt-2 mt-lg-0">
          <button class="btn btn-quote" data-bs-toggle="modal" data-bs-target="#quoteModal">
            <i class="fa-solid fa-paper-plane me-1"></i> <?= htmlspecialchars($cmsCont['quote_btn_text']) ?>
          </button>
        </li>
      </ul>
    </div>

  </div>
</nav><!-- /NAVBAR -->


<!-- ══════════════════════════════════════════════════════════════════════════
     HERO SECTION — asymmetric split
══════════════════════════════════════════════════════════════════════════ -->
<section id="hero">
  <div class="container">
    <div class="row align-items-center g-5">

      <!-- Left: Content -->
      <div class="col-lg-6">
        <p class="hero-eyebrow mb-3 reveal">
          <i class="fa-solid fa-mountain me-1"></i> <?= htmlspecialchars($cmsHero['eyebrow']) ?>
        </p>
        <h1 class="hero-headline mb-4 reveal">
          <?= htmlspecialchars($cmsHero['headline']) ?>
        </h1>
        <p class="hero-sub mb-4 reveal">
          <?= htmlspecialchars($cmsHero['subheadline']) ?>
        </p>
        <div class="d-flex flex-wrap gap-3 reveal">
          <a href="#services" class="btn btn-hero-primary">
            <i class="fa-solid fa-layer-group me-1"></i> <?= htmlspecialchars($cmsHero['cta_primary']) ?>
          </a>
          <button class="btn btn-hero-outline" data-bs-toggle="modal" data-bs-target="#quoteModal">
            <i class="fa-regular fa-calculator me-1"></i> <?= htmlspecialchars($cmsHero['cta_secondary']) ?>
          </button>
        </div>

        <!-- Stats strip -->
        <div class="stats-strip reveal">
          <?php foreach ($cmsHero['stats'] as $st): ?>
          <div class="stat-item">
            <div class="stat-num"><?= htmlspecialchars($st['value']) ?></div>
            <div class="stat-label"><?= htmlspecialchars($st['label']) ?></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div><!-- /Left col -->

      <!-- Right: Visual -->
      <div class="col-lg-6">
        <div class="hero-visual">
          <!-- Mountain SVG illustration -->
          <svg viewBox="0 0 500 380" xmlns="http://www.w3.org/2000/svg" width="100%" style="max-width:520px; filter:drop-shadow(0 20px 60px rgba(0,0,0,.4));">
            <defs>
              <linearGradient id="skyGrad" x1="0%" y1="0%" x2="0%" y2="100%">
                <stop offset="0%"  stop-color="#071829"/>
                <stop offset="100%" stop-color="#0B2239"/>
              </linearGradient>
              <linearGradient id="mtnLeft" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#0a7260"/>
                <stop offset="100%" stop-color="#0B2239"/>
              </linearGradient>
              <linearGradient id="mtnMid" x1="0%" y1="0%" x2="100%" y2="100%">
                <stop offset="0%" stop-color="#0D8A72"/>
                <stop offset="100%" stop-color="#0B2239"/>
              </linearGradient>
              <linearGradient id="mtnRight" x1="100%" y1="0%" x2="0%" y2="100%">
                <stop offset="0%" stop-color="#10a688"/>
                <stop offset="100%" stop-color="#071829"/>
              </linearGradient>
              <radialGradient id="glowGrad" cx="50%" cy="50%" r="50%">
                <stop offset="0%" stop-color="#D4AF37" stop-opacity=".25"/>
                <stop offset="100%" stop-color="#D4AF37" stop-opacity="0"/>
              </radialGradient>
            </defs>
            <!-- Background sky -->
            <rect width="500" height="380" fill="url(#skyGrad)" rx="20"/>
            <!-- Glow halo behind peaks -->
            <ellipse cx="250" cy="160" rx="180" ry="90" fill="url(#glowGrad)"/>
            <!-- Stars -->
            <circle cx="60"  cy="40"  r="1.5" fill="#D4AF37" opacity=".7"/>
            <circle cx="120" cy="25"  r="1"   fill="#fff"    opacity=".6"/>
            <circle cx="310" cy="35"  r="1.5" fill="#D4AF37" opacity=".5"/>
            <circle cx="420" cy="20"  r="1"   fill="#fff"    opacity=".7"/>
            <circle cx="460" cy="55"  r="1.5" fill="#D4AF37" opacity=".6"/>
            <circle cx="390" cy="40"  r="1"   fill="#fff"    opacity=".5"/>
            <circle cx="200" cy="15"  r="1"   fill="#D4AF37" opacity=".6"/>
            <!-- Left mountain -->
            <polygon points="40,320 180,110 280,320" fill="url(#mtnLeft)" opacity=".9"/>
            <!-- Right mountain -->
            <polygon points="230,320 370,130 490,320" fill="url(#mtnRight)" opacity=".9"/>
            <!-- Centre (tallest) mountain — drawn last to appear in front -->
            <polygon points="120,320 250,60 380,320" fill="url(#mtnMid)"/>
            <!-- Snow caps -->
            <polygon points="250,60 230,110 270,110" fill="#fff" opacity=".9"/>
            <polygon points="180,110 168,142 196,142" fill="#fff" opacity=".75"/>
            <polygon points="370,130 358,162 384,162" fill="#fff" opacity=".75"/>
            <!-- Gold sun / moon -->
            <circle cx="420" cy="70" r="22" fill="#D4AF37" opacity=".9"/>
            <circle cx="434" cy="62" r="17" fill="#071829" opacity=".85"/>
            <!-- Foreground hills -->
            <ellipse cx="80"  cy="340" rx="130" ry="50" fill="#071829" opacity=".8"/>
            <ellipse cx="430" cy="345" rx="120" ry="45" fill="#071829" opacity=".8"/>
            <!-- Tagline text in SVG -->
            <text x="250" y="358" text-anchor="middle" font-family="Georgia,serif"
                  font-size="11" fill="#D4AF37" opacity=".8" letter-spacing="2">
              BHAGIRATHI ENTERPRISES
            </text>
          </svg>

          <!-- Floating card 1 -->
          <div class="float-card float-card-1">
            <div class="fc-icon" style="background:rgba(13,138,114,.3)">
              <i class="fa-solid fa-briefcase" style="color:#D4AF37"></i>
            </div>
            <div>
              <div style="font-size:.78rem;color:rgba(255,255,255,.65)"><?= htmlspecialchars($cmsHero['floating_trusted_label']) ?></div>
              <div style="font-weight:700;"><?= htmlspecialchars($cmsHero['floating_trusted_value']) ?></div>
            </div>
          </div>

          <!-- Floating card 2 -->
          <div class="float-card float-card-2">
            <div class="fc-icon" style="background:rgba(212,175,55,.2)">
              <i class="fa-solid fa-shield-halved" style="color:#D4AF37"></i>
            </div>
            <div>
              <div style="font-size:.78rem;color:rgba(255,255,255,.65)">Quality</div>
              <div style="font-weight:700;"><?= htmlspecialchars($cmsHero['floating_badge_1']) ?></div>
            </div>
          </div>

          <!-- ISO badge -->
          <div class="iso-badge">
            <i class="fa-solid fa-certificate me-1"></i> <?= htmlspecialchars($cmsHero['floating_badge_2']) ?>
          </div>

        </div>
      </div><!-- /Right col -->

    </div><!-- /row -->
  </div><!-- /container -->
</section><!-- /HERO -->


<!-- Wave divider: navy → offwhite -->
<svg class="wave-divider" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 90" preserveAspectRatio="none">
  <path fill="#FAF9F6" fill-opacity="1"
    d="M0,40 C240,90 480,0 720,50 C960,100 1200,10 1440,55 L1440,90 L0,90 Z"/>
  <rect x="0" y="0" width="1440" height="40" fill="#0B2239"/>
</svg>


<!-- ══════════════════════════════════════════════════════════════════════════
     ABOUT US SECTION
══════════════════════════════════════════════════════════════════════════ -->
<section id="about">
  <div class="container">
    <div class="row align-items-center g-5">

      <!-- Left: Illustration SVG -->
      <div class="col-lg-5 reveal-left">
        <svg viewBox="0 0 460 500" xmlns="http://www.w3.org/2000/svg" style="width:100%;max-width:460px;border-radius:24px;box-shadow:0 16px 48px rgba(11,34,57,.14);">
          <defs>
            <linearGradient id="bg2" x1="0%" y1="0%" x2="0%" y2="100%">
              <stop offset="0%" stop-color="#0B2239"/>
              <stop offset="100%" stop-color="#071829"/>
            </linearGradient>
          </defs>
          <rect width="460" height="500" fill="url(#bg2)" rx="24"/>
          <!-- Mountains -->
          <polygon points="10,420 160,180 280,420" fill="#0D8A72" opacity=".6"/>
          <polygon points="150,420 300,150 420,420" fill="#0a7260" opacity=".8"/>
          <!-- Snow -->
          <polygon points="300,150 282,196 320,196" fill="#FAF9F6" opacity=".85"/>
          <polygon points="160,180 148,214 174,214" fill="#FAF9F6" opacity=".75"/>
          <!-- Building / corporate complex -->
          <rect x="170" y="300" width="120" height="120" fill="#0B2239" rx="4"/>
          <rect x="178" y="308" width="22" height="28" fill="#D4AF37" opacity=".7" rx="2"/>
          <rect x="208" y="308" width="22" height="28" fill="#D4AF37" opacity=".7" rx="2"/>
          <rect x="238" y="308" width="22" height="28" fill="#D4AF37" opacity=".7" rx="2"/>
          <rect x="178" y="345" width="22" height="28" fill="#D4AF37" opacity=".5" rx="2"/>
          <rect x="208" y="345" width="22" height="28" fill="#D4AF37" opacity=".5" rx="2"/>
          <rect x="238" y="345" width="22" height="28" fill="#D4AF37" opacity=".5" rx="2"/>
          <rect x="195" y="380" width="70" height="40" fill="#0D8A72" opacity=".5" rx="2"/>
          <!-- Flagpole -->
          <line x1="260" y1="300" x2="260" y2="250" stroke="#D4AF37" stroke-width="2"/>
          <polygon points="260,250 290,260 260,270" fill="#D4AF37"/>
          <!-- Road -->
          <ellipse cx="230" cy="455" rx="140" ry="20" fill="#0D8A72" opacity=".25"/>
          <rect x="225" y="420" width="10" height="35" fill="#FAF9F6" opacity=".15" rx="2"/>
          <!-- Sun -->
          <circle cx="390" cy="80" r="30" fill="#D4AF37" opacity=".85"/>
          <!-- Stars -->
          <circle cx="60" cy="60" r="2" fill="#FAF9F6" opacity=".6"/>
          <circle cx="100" cy="30" r="1.5" fill="#D4AF37" opacity=".7"/>
          <circle cx="380" cy="40" r="1.5" fill="#FAF9F6" opacity=".6"/>
          <!-- Tagline -->
          <text x="230" y="490" text-anchor="middle" font-family="Georgia,serif"
                font-size="12" fill="#D4AF37" opacity=".9" letter-spacing="2">
            BHAGIRATHI ENTERPRISES
          </text>
        </svg>
      </div>

      <!-- Right: Content -->
      <div class="col-lg-7 reveal-right">
        <span class="section-label"><?= htmlspecialchars($cmsAbout['eyebrow']) ?></span>
        <h2 class="section-title fs-1 mb-4">
          <?= htmlspecialchars($cmsAbout['heading']) ?>
        </h2>

        <p class="text-muted mb-3">
          <?= nl2br(htmlspecialchars($cmsAbout['story_p1'])) ?>
        </p>
        <p class="text-muted mb-4">
          <?= nl2br(htmlspecialchars($cmsAbout['story_p2'])) ?>
        </p>

        <!-- Animated counters -->
        <div class="counter-grid mb-4">
          <?php foreach ($cmsAbout['metrics'] as $mt): ?>
          <div class="counter-box">
            <div class="c-num"><?= htmlspecialchars($mt['value']) ?></div>
            <div class="c-label"><?= htmlspecialchars($mt['label']) ?></div>
          </div>
          <?php endforeach; ?>
        </div>

        <!-- Values -->
        <?php $vIcons = ['fa-scale-balanced', 'fa-clock-rotate-left', 'fa-medal', 'fa-award'];
        foreach ($cmsAbout['pillars'] as $idx => $pl): ?>
        <div class="value-item">
          <div class="value-icon"><i class="fa-solid <?= $vIcons[$idx % count($vIcons)] ?>"></i></div>
          <div>
            <div class="fw-600" style="font-weight:600;color:#0B2239;"><?= htmlspecialchars($pl['title']) ?></div>
            <div class="text-muted" style="font-size:.87rem;"><?= htmlspecialchars($pl['desc']) ?></div>
          </div>
        </div>
        <?php endforeach; ?>

      </div><!-- /Right col -->
    </div><!-- /row -->
  </div><!-- /container -->
</section><!-- /ABOUT -->


<!-- Wave divider: offwhite → white -->
<svg class="wave-divider" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 90" preserveAspectRatio="none">
  <path fill="#ffffff" fill-opacity="1"
    d="M0,55 C360,0 720,90 1080,40 C1260,15 1380,70 1440,55 L1440,90 L0,90 Z"/>
  <rect x="0" y="0" width="1440" height="55" fill="#FAF9F6"/>
</svg>


<!-- ══════════════════════════════════════════════════════════════════════════
     SERVICES SECTION
══════════════════════════════════════════════════════════════════════════ -->
<section id="services">
  <div class="container">

    <div class="text-center mb-5 reveal">
      <span class="section-label"><?= htmlspecialchars($cmsHead['services_eyebrow']) ?></span>
      <h2 class="section-title fs-1 mt-2"><?= htmlspecialchars($cmsHead['services_title']) ?></h2>
      <p class="text-muted mt-2 mx-auto" style="max-width:580px;">
        <?= htmlspecialchars($cmsHead['services_subtitle']) ?>
      </p>
    </div>

    <div class="row g-4">
      <?php foreach ($services as $i => $svc):
        $rawDeliv = $svc['key_deliverables'] ?? ($svc['deliverables'] ?? '');
        $decodedDeliv = is_string($rawDeliv) ? json_decode($rawDeliv, true) : null;
        $deliverables = is_array($decodedDeliv) ? $decodedDeliv : array_filter(explode('|', (string)$rawDeliv));
        $icons = ['fa-truck-loading','fa-file-signature','fa-utensils','fa-calendar-check','fa-landmark'];
        $icon  = !empty($svc['icon_class']) ? $svc['icon_class'] : (!empty($svc['icon']) ? $svc['icon'] : ($icons[$i % count($icons)] ?? 'fa-cog'));
        $desc  = $svc['short_description'] ?? ($svc['description'] ?? '');
      ?>
      <div class="col-md-6 col-xl-4 reveal" style="transition-delay:<?= ($i % 3) * 100 ?>ms">
        <div class="service-card">
          <div class="service-icon-wrap">
            <i class="fa-solid <?= htmlspecialchars($icon) ?>"></i>
          </div>
          <h5 class="mb-2" style="color:#0B2239;font-family:'Playfair Display',serif;">
            <?= htmlspecialchars($svc['title']) ?>
          </h5>
          <p class="text-muted mb-3" style="font-size:.87rem;">
            <?= htmlspecialchars($desc) ?>
          </p>
          <?php if (!empty($deliverables)): ?>
          <ul class="deliverable-list ps-0 mb-3">
            <?php foreach (array_slice($deliverables, 0, 3) as $d): ?>
              <li><?= htmlspecialchars(trim($d)) ?></li>
            <?php endforeach; ?>
          </ul>
          <?php endif; ?>
          <button class="btn btn-inquire" onclick="prefillService('<?= htmlspecialchars($svc['title'], ENT_QUOTES) ?>')">
            Inquire Now <i class="fa-solid fa-arrow-right ms-1" style="font-size:.8rem;"></i>
          </button>
        </div>
      </div>
      <?php endforeach; ?>
    </div><!-- /row -->

  </div><!-- /container -->
</section><!-- /SERVICES -->


<!-- Wave divider: white → navy -->
<svg class="wave-divider" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 90" preserveAspectRatio="none">
  <path fill="#0B2239" fill-opacity="1"
    d="M0,30 C360,90 720,0 1080,55 C1260,80 1380,20 1440,40 L1440,90 L0,90 Z"/>
  <rect x="0" y="0" width="1440" height="30" fill="#ffffff"/>
</svg>


<!-- ══════════════════════════════════════════════════════════════════════════
     PROJECTS SECTION
══════════════════════════════════════════════════════════════════════════ -->
<section id="projects">
  <div class="container">

    <div class="text-center mb-4 reveal">
      <span class="section-label light"><?= htmlspecialchars($cmsHead['projects_eyebrow']) ?></span>
      <h2 class="section-title fs-1 mt-2" style="color:#fff;"><?= htmlspecialchars($cmsHead['projects_title']) ?></h2>
      <p style="color:rgba(255,255,255,.65);max-width:540px;margin:auto;font-size:.95rem;">
        <?= htmlspecialchars($cmsHead['projects_subtitle']) ?>
      </p>
    </div>

    <!-- Filter tabs -->
    <div class="filter-tabs d-flex justify-content-center gap-2 flex-wrap mb-5 reveal">
      <button class="btn-filter active" data-filter="all">All Projects</button>
      <button class="btn-filter" data-filter="completed">Completed</button>
      <button class="btn-filter" data-filter="ongoing">Ongoing</button>
    </div>

    <div class="row g-4" id="projectsGrid">
      <!-- Rendered by JS from inline JSON -->
    </div>

  </div><!-- /container -->
</section><!-- /PROJECTS -->


<!-- Wave divider: navy → offwhite -->
<svg class="wave-divider" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 90" preserveAspectRatio="none">
  <path fill="#FAF9F6" fill-opacity="1"
    d="M0,45 C280,0 560,90 840,45 C1100,5 1300,70 1440,50 L1440,90 L0,90 Z"/>
  <rect x="0" y="0" width="1440" height="45" fill="#0B2239"/>
</svg>


<!-- ══════════════════════════════════════════════════════════════════════════
     GALLERY SECTION
══════════════════════════════════════════════════════════════════════════ -->
<section id="gallery">
  <div class="container">

    <div class="text-center mb-4 reveal">
      <span class="section-label"><?= htmlspecialchars($cmsHead['gallery_eyebrow']) ?></span>
      <h2 class="section-title fs-1 mt-2"><?= htmlspecialchars($cmsHead['gallery_title']) ?></h2>
      <p class="text-muted mt-2"><?= htmlspecialchars($cmsHead['gallery_subtitle']) ?></p>
    </div>

    <!-- Gallery filter tabs -->
    <div class="gallery-tabs d-flex justify-content-center gap-2 flex-wrap mb-5 reveal">
      <button class="btn-gtab active" data-gtab="all">All</button>
      <button class="btn-gtab" data-gtab="supply">Supply &amp; Logistics</button>
      <button class="btn-gtab" data-gtab="contracts">Contract Operations</button>
      <button class="btn-gtab" data-gtab="catering">Catering</button>
      <button class="btn-gtab" data-gtab="events">Event Planning</button>
      <button class="btn-gtab" data-gtab="govt-tenders">Government &amp; Institutional</button>
    </div>

    <!-- Masonry gallery grid -->
    <div class="gallery-grid" id="galleryGrid">

      <?php if (!empty($gallery_items)): ?>
        <?php foreach ($gallery_items as $gi): ?>
        <div class="gallery-item" data-category="<?= htmlspecialchars($gi['category'] ?? 'all') ?>"
             data-src="<?= BASE_URL . '/uploads/gallery/' . htmlspecialchars($gi['filename'] ?? '') ?>"
             data-caption="<?= htmlspecialchars($gi['title'] ?? '') ?>">
          <img src="<?= BASE_URL . '/uploads/gallery/' . htmlspecialchars($gi['filename'] ?? '') ?>"
               alt="<?= htmlspecialchars($gi['title'] ?? 'Gallery Image') ?>"
               style="width:100%;display:block;">
          <div class="g-overlay"><i class="fa-solid fa-magnifying-glass-plus"></i></div>
        </div>
        <?php endforeach; ?>

      <?php else: ?>
        <!-- Fallback: coloured placeholder cards -->
        <?php for ($pi = 0; $pi < 8; $pi++):
          $hts = [180, 220, 160, 240, 200, 180, 220, 190];
          $ht  = $hts[$pi % count($hts)];
        ?>
        <div class="gallery-item g-placeholder"
             data-category="<?= $placeholder_cats[$pi] ?>"
             data-src="" data-caption="<?= $placeholder_labels[$pi] ?>"
             style="height:<?= $ht ?>px; background:<?= $placeholder_colors[$pi] ?>; cursor:pointer;">
          <svg viewBox="0 0 200 150" xmlns="http://www.w3.org/2000/svg" width="90%" opacity=".3">
            <polygon points="30,130 100,30 170,130" fill="#fff"/>
            <polygon points="10,130 60,70 110,130" fill="#fff" opacity=".6"/>
            <circle cx="160" cy="45" r="20" fill="#fff" opacity=".5"/>
          </svg>
          <div style="position:absolute;bottom:10px;left:0;right:0;text-align:center;color:#fff;font-size:.8rem;font-weight:600;letter-spacing:.08em;">
            <?= $placeholder_labels[$pi] ?>
          </div>
          <div class="g-overlay"><i class="fa-solid fa-magnifying-glass-plus"></i></div>
        </div>
        <?php endfor; ?>
      <?php endif; ?>

    </div><!-- /gallery-grid -->

  </div><!-- /container -->
</section><!-- /GALLERY -->


<!-- Wave divider: offwhite → navy -->
<svg class="wave-divider" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 90" preserveAspectRatio="none">
  <path fill="#0B2239" fill-opacity="1"
    d="M0,60 C360,0 720,90 1080,35 C1280,5 1400,65 1440,50 L1440,90 L0,90 Z"/>
  <rect x="0" y="0" width="1440" height="60" fill="#FAF9F6"/>
</svg>


<!-- ══════════════════════════════════════════════════════════════════════════
     COMPANY DETAILS SECTION
══════════════════════════════════════════════════════════════════════════ -->
<section id="company-details">
  <div class="container">

    <div class="text-center mb-5 reveal">
      <span class="section-label light"><?= htmlspecialchars($cmsHead['company_eyebrow']) ?></span>
      <h2 class="section-title fs-1 mt-2" style="color:#fff;"><?= htmlspecialchars($cmsHead['company_title']) ?></h2>
      <p style="color:rgba(255,255,255,.6);max-width:520px;margin:auto;font-size:.93rem;">
        <?= htmlspecialchars($cmsHead['company_subtitle']) ?>
      </p>
    </div>

    <!-- Detail cards grid -->
    <div class="row g-3 mb-5">
      <?php
      $details = [
        ['icon'=>'fa-building',         'label'=>'Registered Name',  'value'=> $company_name],
        ['icon'=>'fa-receipt',          'label'=>'GSTIN',            'value'=> $company_gstin],
        ['icon'=>'fa-id-card',          'label'=>'PAN Number',       'value'=> $company_pan],
        ['icon'=>'fa-industry',         'label'=>'MSME / Udyam No.', 'value'=> $company_msme],
        ['icon'=>'fa-registered',       'label'=>'CIN',              'value'=> $company_cin],
        ['icon'=>'fa-clock',            'label'=>'Working Hours',    'value'=> $working_hours],
        ['icon'=>'fa-phone',            'label'=>'Phone',            'value'=> $company_phone],
        ['icon'=>'fa-envelope',         'label'=>'Email',            'value'=> $company_email],
      ];
      foreach ($details as $i => $det): ?>
      <div class="col-md-6 col-xl-3 reveal" style="transition-delay:<?= ($i % 4) * 80 ?>ms">
        <div class="detail-card h-100">
          <div class="d-icon"><i class="fa-solid <?= htmlspecialchars($det['icon']) ?>"></i></div>
          <div class="d-label"><?= htmlspecialchars($det['label']) ?></div>
          <div class="d-value"><?= htmlspecialchars($det['value']) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Bank Details -->
    <div class="row justify-content-center reveal">
      <div class="col-lg-8">
        <div class="bank-box">
          <div class="d-flex align-items-center gap-2 mb-3">
            <i class="fa-solid fa-landmark" style="color:#D4AF37;font-size:1.3rem;"></i>
            <h5 class="mb-0" style="color:#D4AF37;font-family:'Playfair Display',serif;">Bank Account Details</h5>
          </div>
          <div class="bk-row"><span class="bk-key">Bank Name</span><span class="bk-val"><?= htmlspecialchars($bank_name) ?></span></div>
          <div class="bk-row"><span class="bk-key">Account Number</span><span class="bk-val"><?= htmlspecialchars($bank_account) ?></span></div>
          <div class="bk-row"><span class="bk-key">IFSC Code</span><span class="bk-val"><?= htmlspecialchars($bank_ifsc) ?></span></div>
          <div class="bk-row"><span class="bk-key">Branch</span><span class="bk-val"><?= htmlspecialchars($bank_branch) ?></span></div>
          <div class="bk-row"><span class="bk-key">UPI ID</span><span class="bk-val"><?= htmlspecialchars($bank_upi) ?></span></div>
        </div>
      </div>
    </div>

  </div><!-- /container -->
</section><!-- /COMPANY DETAILS -->


<!-- Wave divider: navy → offwhite -->
<svg class="wave-divider" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 90" preserveAspectRatio="none">
  <path fill="#FAF9F6" fill-opacity="1"
    d="M0,40 C240,90 480,0 720,50 C960,100 1200,10 1440,55 L1440,90 L0,90 Z"/>
  <rect x="0" y="0" width="1440" height="40" fill="#0B2239"/>
</svg>


<!-- ══════════════════════════════════════════════════════════════════════════
     CONTACT US SECTION
══════════════════════════════════════════════════════════════════════════ -->
<section id="contact">
  <div class="container">

    <div class="text-center mb-5 reveal">
      <span class="section-label"><?= htmlspecialchars($cmsHead['contact_eyebrow']) ?></span>
      <h2 class="section-title fs-1 mt-2"><?= htmlspecialchars($cmsHead['contact_title']) ?></h2>
      <p class="text-muted mt-2"><?= htmlspecialchars($cmsHead['contact_subtitle']) ?></p>
    </div>

    <div class="row g-5">

      <!-- Left: Info + Map -->
      <div class="col-lg-5 reveal-left">
        <div class="mb-4">
          <div class="contact-info-item">
            <div class="ci-icon"><i class="fa-solid fa-location-dot"></i></div>
            <div>
              <div class="ci-label">Address</div>
              <div class="ci-val"><?= htmlspecialchars($company_address) ?></div>
            </div>
          </div>
          <div class="contact-info-item">
            <div class="ci-icon"><i class="fa-solid fa-phone"></i></div>
            <div>
              <div class="ci-label">Phone</div>
              <div class="ci-val"><a href="tel:<?= htmlspecialchars($company_phone) ?>"><?= htmlspecialchars($company_phone) ?></a></div>
            </div>
          </div>
          <div class="contact-info-item">
            <div class="ci-icon"><i class="fa-solid fa-envelope"></i></div>
            <div>
              <div class="ci-label">Email</div>
              <div class="ci-val"><a href="mailto:<?= htmlspecialchars($company_email) ?>"><?= htmlspecialchars($company_email) ?></a></div>
            </div>
          </div>
          <div class="contact-info-item">
            <div class="ci-icon"><i class="fa-solid fa-clock"></i></div>
            <div>
              <div class="ci-label">Working Hours</div>
              <div class="ci-val"><?= htmlspecialchars($working_hours) ?></div>
            </div>
          </div>
        </div>

        <!-- Google Map embed — dynamic from company address -->
        <div class="map-wrapper">
          <iframe
            src="https://maps.google.com/maps?q=<?= urlencode($company_address) ?>&t=&z=15&ie=UTF8&iwloc=&output=embed"
            width="100%" height="240" style="border:0;display:block;" allowfullscreen="" loading="lazy"
            referrerpolicy="no-referrer-when-downgrade" title="<?= htmlspecialchars($company_name) ?> Location">
          </iframe>
        </div>
      </div><!-- /Left col -->

      <!-- Right: Contact Form -->
      <div class="col-lg-7 reveal-right">
        <div class="p-4 p-md-5 bg-white rounded-4 shadow-sm">
          <h4 class="mb-2" style="font-family:'Playfair Display',serif;color:#0B2239;">
            <?= htmlspecialchars($cmsCont['form_title']) ?>
          </h4>
          <?php if (!empty($cmsCont['form_subtitle'])): ?>
          <p class="text-muted mb-4" style="font-size:.88rem;"><?= htmlspecialchars($cmsCont['form_subtitle']) ?></p>
          <?php endif; ?>
          <form id="contactForm" class="contact-form" novalidate>
            <input type="hidden" name="source" value="contact-section">
            <div class="row g-3">
              <div class="col-sm-6">
                <label class="form-label small fw-semibold">Full Name *</label>
                <input type="text" name="name" class="form-control" placeholder="Your full name" required>
              </div>
              <div class="col-sm-6">
                <label class="form-label small fw-semibold">Organization / Department</label>
                <input type="text" name="company" class="form-control" placeholder="Company, Institution, or Dept.">
              </div>
              <div class="col-sm-6">
                <label class="form-label small fw-semibold">Phone *</label>
                <input type="tel" name="phone" class="form-control" placeholder="+91 XXXXX XXXXX" required>
              </div>
              <div class="col-sm-6">
                <label class="form-label small fw-semibold">Email *</label>
                <input type="email" name="email" class="form-control" placeholder="email@example.com" required>
              </div>
              <div class="col-12">
                <label class="form-label small fw-semibold">Service Required</label>
                <select name="service" id="contactServiceSelect" class="form-select">
                  <option value="">— Select a service —</option>
                  <option value="Supply">Supply</option>
                  <option value="Contract Work">Contract Work</option>
                  <option value="Catering">Catering</option>
                  <option value="Event Planning">Event Planning</option>
                  <option value="Government Tender Work">Government Tender Work</option>
                  <option value="General / Multi-Service Enquiry">General / Multi-Service Enquiry</option>
                </select>
              </div>
              <div class="col-12">
                <label class="form-label small fw-semibold">Project / Tender / Event Details *</label>
                <textarea name="message" class="form-control" rows="4"
                          placeholder="Share your supply, contract, catering, event, or tender requirements..." required></textarea>
              </div>
              <div class="col-12">
                <button type="submit" class="btn btn-send w-100">
                  <i class="fa-solid fa-paper-plane me-2"></i> Send Message
                </button>
              </div>
            </div><!-- /row -->
          </form>
        </div>
      </div><!-- /Right col -->

    </div><!-- /row -->
  </div><!-- /container -->
</section><!-- /CONTACT -->


<!-- ══════════════════════════════════════════════════════════════════════════
     FOOTER
══════════════════════════════════════════════════════════════════════════ -->
<footer id="footer">
  <div class="container">
    <div class="row g-4">

      <!-- Col 1: Brand + Social -->
      <div class="col-lg-4">
        <div class="d-flex align-items-center gap-3 mb-3">
          <div style="width:52px;height:52px;border-radius:10px;background:#fff;border:1px solid rgba(212,175,55,.5);padding:4px;display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 4px 14px rgba(0,0,0,.25);">
            <img src="<?= htmlspecialchars($logo_src) ?>" alt="<?= htmlspecialchars($company_name) ?> Logo" style="max-width:100%;max-height:100%;object-fit:contain;display:block;" onerror="this.parentElement.style.display='none'">
          </div>
          <div>
            <div style="font-family:'Playfair Display',serif;color:#fff;font-weight:700;font-size:1.15rem;line-height:1.2;"><?= htmlspecialchars($company_name) ?></div>
            <div style="font-size:.68rem;color:#D4AF37;letter-spacing:.12em;text-transform:uppercase;margin-top:3px;"><?= htmlspecialchars($cmsFoot['tagline']) ?></div>
          </div>
        </div>
        <p class="mb-4" style="max-width:280px;">
          <?= htmlspecialchars($cmsFoot['bio']) ?>
        </p>
        <div class="footer-social mb-3">
          <a href="#" aria-label="LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
          <a href="#" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
          <a href="#" aria-label="Twitter"><i class="fa-brands fa-x-twitter"></i></a>
          <a href="https://wa.me/<?= htmlspecialchars($whatsapp_no) ?>" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
          <a href="#" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
        </div>
      </div>

      <!-- Col 2: Quick Links -->
      <div class="col-sm-6 col-lg-2">
        <h6>Quick Links</h6>
        <ul>
          <li><a href="#hero">Home</a></li>
          <li><a href="#about">About Us</a></li>
          <li><a href="#services">Services</a></li>
          <li><a href="#projects">Projects</a></li>
          <li><a href="#gallery">Gallery</a></li>
          <li><a href="#contact">Contact</a></li>
        </ul>
      </div>

      <!-- Col 3: Services -->
      <div class="col-sm-6 col-lg-3">
        <h6>Our Services</h6>
        <ul>
          <?php foreach (array_slice($services, 0, 5) as $sv): ?>
          <li><a href="#services"><?= htmlspecialchars($sv['title']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>

      <!-- Col 4: Compliance Details -->
      <div class="col-lg-3">
        <h6>Compliance</h6>
        <ul>
          <li>GSTIN: <?= htmlspecialchars($company_gstin) ?></li>
          <li>PAN: <?= htmlspecialchars($company_pan) ?></li>
          <li>MSME: <?= htmlspecialchars($company_msme) ?></li>
          <li>CIN: <?= htmlspecialchars($company_cin) ?></li>
          <li><?= htmlspecialchars($working_hours) ?></li>
        </ul>
      </div>

    </div><!-- /row -->
  </div><!-- /container -->

  <div class="footer-bottom">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2">
      <p><?= htmlspecialchars($cmsFoot['copyright']) ?></p>
      <div class="d-flex gap-3">
        <a href="#company-details" class="admin-link" title="<?= htmlspecialchars($cmsFoot['privacy_note']) ?>">Privacy Policy</a>
        <a href="admin/" class="admin-link">Admin Login</a>
      </div>
    </div>
  </div>
</footer><!-- /FOOTER -->


<!-- ══════════════════════════════════════════════════════════════════════════
     WHATSAPP FLOAT BUTTON
══════════════════════════════════════════════════════════════════════════ -->
<a href="https://wa.me/<?= htmlspecialchars($whatsapp_no) ?>?text=Hello%20Bhagirathi%20Enterprises!%20I%20would%20like%20to%20know%20more%20about%20your%20services."
   class="whatsapp-float" target="_blank" rel="noopener" aria-label="Chat on WhatsApp">
  <i class="fa-brands fa-whatsapp"></i>
</a>


<!-- ══════════════════════════════════════════════════════════════════════════
     TOAST CONTAINER
══════════════════════════════════════════════════════════════════════════ -->
<div class="toast-container" id="toastContainer"></div>


<!-- ══════════════════════════════════════════════════════════════════════════
     MODAL 1: Request a Quote (#quoteModal)
══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="quoteModal" tabindex="-1" aria-labelledby="quoteModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg" style="border-radius:20px;overflow:hidden;">
      <div class="modal-header border-0 p-4" style="background:#0B2239;">
        <h5 class="modal-title" id="quoteModalLabel"
            style="font-family:'Playfair Display',serif;color:#fff;font-size:1.4rem;">
          <i class="fa-solid fa-file-invoice-dollar me-2" style="color:#D4AF37;"></i>
          Request a Quote
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4 p-md-5">
        <form id="quoteForm" novalidate>
          <input type="hidden" name="source" value="quote-modal">
          <div class="row g-3">
            <div class="col-sm-6">
              <label class="form-label small fw-semibold">Full Name *</label>
              <input type="text" name="name" class="form-control" placeholder="Your name" required>
            </div>
            <div class="col-sm-6">
              <label class="form-label small fw-semibold">Company / Organisation</label>
              <input type="text" name="company" class="form-control" placeholder="Company name">
            </div>
            <div class="col-sm-6">
              <label class="form-label small fw-semibold">Phone *</label>
              <input type="tel" name="phone" class="form-control" placeholder="+91 XXXXX XXXXX" required>
            </div>
            <div class="col-sm-6">
              <label class="form-label small fw-semibold">Email *</label>
              <input type="email" name="email" class="form-control" placeholder="email@example.com" required>
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold">Service Required *</label>
              <select name="service" class="form-select" required>
                <option value="">— Select a service —</option>
                <?php foreach ($services as $sv): ?>
                <option value="<?= htmlspecialchars($sv['title']) ?>"><?= htmlspecialchars($sv['title']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold">Project Details / Message *</label>
              <textarea name="message" class="form-control" rows="4"
                        placeholder="Describe your project scope, timeline, and any specific requirements..." required></textarea>
            </div>
            <div class="col-12 mt-2">
              <button type="submit" class="btn btn-send w-100">
                <i class="fa-solid fa-paper-plane me-2"></i> Submit Quote Request
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div><!-- /quoteModal -->


<!-- ══════════════════════════════════════════════════════════════════════════
     MODAL 2: Lightbox (#lightboxModal)
══════════════════════════════════════════════════════════════════════════ -->
<div class="modal fade" id="lightboxModal" tabindex="-1" aria-label="Image Lightbox" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content" style="background:rgba(0,0,0,.95);border:none;border-radius:16px;position:relative;">
      <div class="modal-header border-0 pb-0">
        <p class="text-white mb-0 small" id="lbCaption" style="font-weight:500;"></p>
        <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body d-flex align-items-center justify-content-center p-3" style="min-height:400px;position:relative;">
        <button class="lb-nav lb-prev" id="lbPrev" aria-label="Previous"><i class="fa-solid fa-chevron-left"></i></button>
        <img src="" id="lbImage" alt="Gallery image" class="img-fluid mx-auto d-block">
        <button class="lb-nav lb-next" id="lbNext" aria-label="Next"><i class="fa-solid fa-chevron-right"></i></button>
      </div>
    </div>
  </div>
</div><!-- /lightboxModal -->


<!-- ══════════════════════════════════════════════════════════════════════════
     SCRIPTS
══════════════════════════════════════════════════════════════════════════ -->
<!-- Bootstrap 5.3 JS Bundle (includes Popper) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
/* ═══════════════════════════════════════════════════════════════════
   APP.JS — Bhagirathi Enterprises Homepage Scripts
   ═══════════════════════════════════════════════════════════════════ */

'use strict';

/* ── 1. Navbar Scroll Effect ──────────────────────────────────────── */
(function () {
  const nav = document.getElementById('mainNav');
  const onScroll = () => nav.classList.toggle('scrolled', window.scrollY > 60);
  window.addEventListener('scroll', onScroll, { passive: true });
})();


/* ── 2. Active Nav Link on Scroll (IntersectionObserver) ─────────── */
(function () {
  const sections = document.querySelectorAll('section[id]');
  const navLinks  = document.querySelectorAll('.be-navbar .nav-link');

  const obs = new IntersectionObserver(entries => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        navLinks.forEach(l => l.classList.remove('active-link'));
        const active = document.querySelector(`.be-navbar .nav-link[href="#${entry.target.id}"]`);
        if (active) active.classList.add('active-link');
      }
    });
  }, { threshold: 0.35 });

  sections.forEach(s => obs.observe(s));
})();


/* ── 3. Scroll-reveal Animations (IntersectionObserver) ──────────── */
(function () {
  const revealEls = document.querySelectorAll('.reveal, .reveal-left, .reveal-right');

  const obs = new IntersectionObserver(entries => {
    entries.forEach(e => {
      if (e.isIntersecting) {
        e.target.classList.add('visible');
        obs.unobserve(e.target); // fire only once
      }
    });
  }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });

  revealEls.forEach(el => obs.observe(el));
})();


/* ── 4. Animated Counters (IntersectionObserver) ─────────────────── */
(function () {
  const counters = document.querySelectorAll('[data-count]');

  const animateCounter = (el) => {
    const target   = parseInt(el.dataset.count, 10);
    const suffix   = el.dataset.suffix || '+';
    const duration = 2000;
    const step     = target / (duration / 16);
    let   current  = 0;

    const tick = () => {
      current += step;
      if (current >= target) {
        el.textContent = target + suffix;
      } else {
        el.textContent = Math.floor(current) + suffix;
        requestAnimationFrame(tick);
      }
    };
    requestAnimationFrame(tick);
  };

  const obs = new IntersectionObserver(entries => {
    entries.forEach(e => {
      if (e.isIntersecting) {
        animateCounter(e.target);
        obs.unobserve(e.target);
      }
    });
  }, { threshold: 0.5 });

  counters.forEach(c => obs.observe(c));
})();


/* ── 5. Projects: Render cards from PHP JSON + JS Filter ─────────── */
(function () {
  const projectsData = <?= $projects_json ?>;
  const grid         = document.getElementById('projectsGrid');

  /**
   * Build a mountain placeholder SVG for project cards
   */
  const mountainSVG = `
    <svg viewBox="0 0 320 160" xmlns="http://www.w3.org/2000/svg" width="100%">
      <rect width="320" height="160" fill="#0a2a40"/>
      <polygon points="20,150 120,40 210,150" fill="#0D8A72" opacity=".6"/>
      <polygon points="120,150 230,55 320,150" fill="#0a7260" opacity=".8"/>
      <polygon points="230,55 216,88 246,88" fill="#FAF9F6" opacity=".8"/>
      <polygon points="120,40 109,68 133,68" fill="#FAF9F6" opacity=".7"/>
      <circle cx="275" cy="30" r="18" fill="#D4AF37" opacity=".7"/>
    </svg>`;

  const renderProjects = (filter = 'all') => {
    grid.innerHTML = '';
    const filtered = filter === 'all'
      ? projectsData
      : projectsData.filter(p => (p.category || p.status || '').toLowerCase() === filter);

    if (!filtered.length) {
      grid.innerHTML = `<div class="col-12 text-center" style="color:rgba(255,255,255,.5);padding:3rem 0;">
        No projects found in this category.
      </div>`;
      return;
    }

    filtered.forEach((p, i) => {
      const statusLower = (p.status || '').toLowerCase();
      const badgeClass  = statusLower === 'completed' ? 'completed' : 'ongoing';
      const delay       = (i % 3) * 100;

      const col = document.createElement('div');
      col.className = 'col-md-6 col-xl-4 reveal';
      col.style.transitionDelay = delay + 'ms';
      col.dataset.filter = statusLower;

      col.innerHTML = `
        <div class="project-card">
          <div class="proj-img-wrap">${mountainSVG}</div>
          <div class="p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="proj-badge ${badgeClass}">${p.status || 'Unknown'}</span>
              <span class="proj-meta">${p.project_date ? p.project_date.substring(0,7) : ''}</span>
            </div>
            <div class="proj-title mb-1">${p.title || ''}</div>
            <div class="proj-meta mb-1"><i class="fa-regular fa-building me-1"></i>${p.client || ''}</div>
            <div class="proj-meta"><i class="fa-solid fa-layer-group me-1"></i>${p.scope || ''}</div>
          </div>
        </div>`;

      grid.appendChild(col);

      // Trigger reveal
      requestAnimationFrame(() => {
        setTimeout(() => col.querySelector('.reveal') && col.classList.add('visible'), 50 + delay);
        col.classList.add('visible');
      });
    });
  };

  // Initial render
  renderProjects('all');

  // Filter buttons
  document.querySelectorAll('.btn-filter').forEach(btn => {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.btn-filter').forEach(b => b.classList.remove('active'));
      this.classList.add('active');
      renderProjects(this.dataset.filter);
    });
  });
})();


/* ── 6. Gallery Tab Filtering ─────────────────────────────────────── */
(function () {
  document.querySelectorAll('.btn-gtab').forEach(btn => {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.btn-gtab').forEach(b => b.classList.remove('active'));
      this.classList.add('active');

      const tab = this.dataset.gtab;
      document.querySelectorAll('#galleryGrid .gallery-item').forEach(item => {
        const cat = item.dataset.category || 'all';
        item.style.display = (tab === 'all' || cat === tab) ? '' : 'none';
      });
    });
  });
})();


/* ── 7. Gallery Lightbox ──────────────────────────────────────────── */
(function () {
  const modal    = new bootstrap.Modal(document.getElementById('lightboxModal'));
  const lbImg    = document.getElementById('lbImage');
  const lbCap    = document.getElementById('lbCaption');
  const lbPrev   = document.getElementById('lbPrev');
  const lbNext   = document.getElementById('lbNext');
  let   items    = [];
  let   current  = 0;

  const showItem = (idx) => {
    current = (idx + items.length) % items.length;
    const item = items[current];
    const src  = item.dataset.src || '';

    if (src) {
      lbImg.src = src;
      lbImg.style.display = '';
    } else {
      // Placeholder: show coloured box
      lbImg.src = 'data:image/svg+xml,' + encodeURIComponent(
        `<svg xmlns="http://www.w3.org/2000/svg" width="600" height="400">
          <rect width="600" height="400" fill="${item.style.background || '#0B2239'}"/>
          <text x="300" y="210" text-anchor="middle" font-family="Georgia" font-size="22" fill="#fff">${item.dataset.caption || ''}</text>
        </svg>`);
    }
    lbCap.textContent = item.dataset.caption || '';
  };

  document.getElementById('galleryGrid').addEventListener('click', e => {
    const item = e.target.closest('.gallery-item');
    if (!item) return;

    items   = [...document.querySelectorAll('#galleryGrid .gallery-item')].filter(i => i.style.display !== 'none');
    current = items.indexOf(item);
    showItem(current);
    modal.show();
  });

  lbPrev.addEventListener('click', () => showItem(current - 1));
  lbNext.addEventListener('click', () => showItem(current + 1));

  // Keyboard navigation
  document.addEventListener('keydown', e => {
    if (!document.getElementById('lightboxModal').classList.contains('show')) return;
    if (e.key === 'ArrowLeft')  showItem(current - 1);
    if (e.key === 'ArrowRight') showItem(current + 1);
  });
})();


/* ── 8. Toast Helper ─────────────────────────────────────────────── */
function showToast(message, type = 'success') {
  const container = document.getElementById('toastContainer');
  const bg        = type === 'success' ? '#0D8A72' : '#dc3545';
  const icon      = type === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation';

  const toastEl = document.createElement('div');
  toastEl.style.cssText = `background:${bg};color:#fff;padding:1rem 1.4rem;border-radius:12px;
    display:flex;align-items:center;gap:.7rem;font-size:.9rem;font-weight:500;
    min-width:280px;box-shadow:0 8px 32px rgba(0,0,0,.25);
    animation:slideUp .4s ease;margin-bottom:.5rem;`;
  toastEl.innerHTML = `<i class="fa-solid ${icon}"></i><span>${message}</span>`;

  if (!document.getElementById('toastKeyframes')) {
    const style = document.createElement('style');
    style.id = 'toastKeyframes';
    style.textContent = '@keyframes slideUp{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}';
    document.head.appendChild(style);
  }

  container.appendChild(toastEl);
  setTimeout(() => {
    toastEl.style.opacity = '0';
    toastEl.style.transform = 'translateY(10px)';
    toastEl.style.transition = 'all .4s ease';
    setTimeout(() => toastEl.remove(), 400);
  }, 4000);
}


/* ── 9. AJAX Contact Form Submit ─────────────────────────────────── */
(function () {
  const form = document.getElementById('contactForm');
  if (!form) return;

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    if (!form.checkValidity()) { form.reportValidity(); return; }

    const btn = form.querySelector('button[type="submit"]');
    const orig = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Sending…';
    btn.disabled  = true;

    try {
      const res  = await fetch('contact-handler.php', {
        method: 'POST',
        body:   new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });
      const data = await res.json();

      if (data.status === 'success') {
        showToast('✅ Your message has been sent! We\'ll be in touch shortly.', 'success');
        form.reset();
      } else {
        showToast(data.message || 'Something went wrong. Please try again.', 'error');
      }
    } catch {
      showToast('Network error. Please check your connection.', 'error');
    } finally {
      btn.innerHTML = orig;
      btn.disabled  = false;
    }
  });
})();


/* ── 10. AJAX Quote Modal Submit ─────────────────────────────────── */
(function () {
  const form = document.getElementById('quoteForm');
  if (!form) return;

  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    if (!form.checkValidity()) { form.reportValidity(); return; }

    const btn  = form.querySelector('button[type="submit"]');
    const orig = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Submitting…';
    btn.disabled  = true;

    try {
      const res  = await fetch('contact-handler.php', {
        method: 'POST',
        body:   new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      });
      const data = await res.json();

      if (data.status === 'success') {
        const modal = bootstrap.Modal.getInstance(document.getElementById('quoteModal'));
        if (modal) modal.hide();
        showToast('🎉 Quote request submitted! We\'ll send you an estimate within 24 hours.', 'success');
        form.reset();
      } else {
        showToast(data.message || 'Something went wrong. Please try again.', 'error');
      }
    } catch {
      showToast('Network error. Please check your connection.', 'error');
    } finally {
      btn.innerHTML = orig;
      btn.disabled  = false;
    }
  });
})();


/* ── 11. Pre-fill Service in Contact Form from Service card ───────── */
function prefillService(serviceName) {
  const sel = document.getElementById('contactServiceSelect');
  if (sel) {
    for (let i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value === serviceName) {
        sel.selectedIndex = i;
        break;
      }
    }
  }
  // Smooth scroll to contact
  const contactSection = document.getElementById('contact');
  if (contactSection) {
    contactSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
}

</script>

</body>
</html>
