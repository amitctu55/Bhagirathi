<?php
/**
 * index.php — Executive Dashboard
 * Bhagirathi Enterprises Admin Panel
 *
 * Displays KPI cards, revenue/GST charts, and recent activity tables.
 */

require_once __DIR__ . '/auth.php';

$pdo = get_pdo();

// ─── KPI: Total Revenue (sum of paid payments) ───────────────────────────────
try {
    $stmt = $pdo->query("SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE status = 'completed'");
    $totalRevenue = (float) $stmt->fetchColumn();
} catch (PDOException $e) { $totalRevenue = 0; }

// ─── KPI: Pending Payments (balance_due for unpaid/partial invoices) ─────────
try {
    $stmt = $pdo->query(
        "SELECT COALESCE(SUM(balance_due), 0) AS pending
         FROM invoices WHERE payment_status IN ('unpaid','partial')"
    );
    $pendingPayments = (float) $stmt->fetchColumn();
} catch (PDOException $e) { $pendingPayments = 0; }

// ─── KPI: Total Quotations ────────────────────────────────────────────────────
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM quotations");
    $totalQuotations = (int) $stmt->fetchColumn();
} catch (PDOException $e) { $totalQuotations = 0; }

// ─── KPI: Conversion Rate (invoices / quotations * 100) ──────────────────────
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM invoices WHERE quotation_id IS NOT NULL");
    $convertedInvoices = (int) $stmt->fetchColumn();
    $conversionRate = ($totalQuotations > 0)
        ? round(($convertedInvoices / $totalQuotations) * 100, 1)
        : 0;
} catch (PDOException $e) { $conversionRate = 0; }

// ─── KPI: New Inquiries (leads with status = 'new') ──────────────────────────
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM leads WHERE status = 'new'");
    $newInquiries = (int) $stmt->fetchColumn();
} catch (PDOException $e) { $newInquiries = 0; }

// ─── Chart: Monthly Revenue (last 6 months) ───────────────────────────────────
try {
    $stmt = $pdo->query(
        "SELECT DATE_FORMAT(payment_date, '%b %Y') AS month_label,
                DATE_FORMAT(payment_date, '%Y-%m') AS month_key,
                COALESCE(SUM(amount), 0) AS total
         FROM payments
         WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
           AND status = 'completed'
         GROUP BY month_key, month_label
         ORDER BY month_key ASC"
    );
    $revenueRows = $stmt->fetchAll();
} catch (PDOException $e) { $revenueRows = []; }

$revenueLabels = array_column($revenueRows, 'month_label');
$revenueData   = array_column($revenueRows, 'total');

// ─── Chart: GST Collection (last 6 months) ────────────────────────────────────
try {
    $stmt = $pdo->query(
        "SELECT DATE_FORMAT(invoice_date, '%b %Y') AS month_label,
                DATE_FORMAT(invoice_date, '%Y-%m') AS month_key,
                COALESCE(SUM(cgst_amount + sgst_amount + igst_amount), 0) AS gst_total
         FROM invoices
         WHERE invoice_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
         GROUP BY month_key, month_label
         ORDER BY month_key ASC"
    );
    $gstRows = $stmt->fetchAll();
} catch (PDOException $e) { $gstRows = []; }

$gstLabels = array_column($gstRows, 'month_label');
$gstData   = array_column($gstRows, 'gst_total');

// ─── Recent Invoices (last 5) ─────────────────────────────────────────────────
try {
    $stmt = $pdo->query(
        "SELECT i.id, i.invoice_number, i.invoice_date, i.grand_total, i.payment_status,
                c.business_name AS client_name
         FROM invoices i
         LEFT JOIN clients c ON c.id = i.client_id
         ORDER BY i.created_at DESC
         LIMIT 5"
    );
    $recentInvoices = $stmt->fetchAll();
} catch (PDOException $e) { $recentInvoices = []; }

// ─── Pending Quotations (last 5) ─────────────────────────────────────────────
try {
    $stmt = $pdo->query(
        "SELECT q.id, q.quotation_number, q.quotation_date, q.grand_total,
                q.valid_until, q.status,
                c.business_name AS client_name
         FROM quotations q
         LEFT JOIN clients c ON c.id = q.client_id
         WHERE q.status IN ('draft','sent')
         ORDER BY q.created_at DESC
         LIMIT 5"
    );
    $pendingQuotations = $stmt->fetchAll();
} catch (PDOException $e) { $pendingQuotations = []; }

// ─── Latest Leads (last 5) ───────────────────────────────────────────────────
try {
    $stmt = $pdo->query(
        "SELECT id, name, phone, email, service_required, source, status, created_at
         FROM leads
         ORDER BY created_at DESC
         LIMIT 5"
    );
    $latestLeads = $stmt->fetchAll();
} catch (PDOException $e) { $latestLeads = []; }

// ─── Sidebar: lead badge count ────────────────────────────────────────────────
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM leads WHERE status = 'new'");
    $leadBadgeCount = (int) $stmt->fetchColumn();
} catch (PDOException $e) { $leadBadgeCount = 0; }

// Helper: payment status badge class
function paymentBadgeClass(string $status): string {
    return match ($status) {
        'paid'    => 'badge-paid',
        'partial' => 'badge-partial',
        'unpaid'  => 'badge-unpaid',
        default   => 'badge-draft',
    };
}
// Helper: quotation status badge class
function quotationBadgeClass(string $status): string {
    return match ($status) {
        'sent'      => 'badge-sent',
        'approved'  => 'badge-paid',
        'rejected'  => 'badge-unpaid',
        'converted' => 'badge-converted',
        default     => 'badge-draft',
    };
}
// Helper: lead status badge class
function leadBadgeClass(string $status): string {
    return match ($status) {
        'new'       => 'badge-new',
        'contacted' => 'badge-sent',
        'quoted'    => 'badge-partial',
        'closed'    => 'badge-paid',
        default     => 'badge-draft',
    };
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Bhagirathi Enterprises Admin</title>

    <!-- Bootstrap 5.3 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <!-- Admin CSS -->
    <link rel="stylesheet" href="assets/css/admin.css">
</head>
<body>
<div class="admin-wrapper">

    <!-- ═══════════════════════════════════════════
         SIDEBAR
    ═══════════════════════════════════════════ -->
    <aside class="admin-sidebar" id="adminSidebar">
        <!-- Brand -->
        <div class="sidebar-brand">
            <img src="../assets/images/logo.png"
                 alt="BE"
                 onerror="this.style.display='none'">
            <div class="sidebar-brand-text">
                <div class="name">Bhagirathi Enterprises</div>
                <div class="sub">Admin Panel</div>
            </div>
        </div>

        <!-- Navigation -->
        <nav class="sidebar-nav">
            <!-- OVERVIEW -->
            <div class="sidebar-section-label">Overview</div>
            <a href="index.php" class="sidebar-link active">
                <i class="fa-solid fa-gauge-high"></i> Dashboard
            </a>

            <!-- BILLING -->
            <div class="sidebar-section-label">Billing</div>
            <a href="clients.php" class="sidebar-link">
                <i class="fa-solid fa-users"></i> Clients
            </a>
            <a href="catalog.php" class="sidebar-link">
                <i class="fa-solid fa-box-open"></i> Catalog
            </a>
            <a href="quotations.php" class="sidebar-link">
                <i class="fa-solid fa-file-lines"></i> Quotations
            </a>
            <a href="invoices.php" class="sidebar-link">
                <i class="fa-solid fa-file-invoice-dollar"></i> Invoices
            </a>
            <a href="payments.php" class="sidebar-link">
                <i class="fa-solid fa-credit-card"></i> Payments
            </a>
            <a href="reports.php" class="sidebar-link">
                <i class="fa-solid fa-chart-pie"></i> Reports
            </a>

            <!-- WEBSITE CMS -->
            <div class="sidebar-section-label">Website CMS</div>
            <a href="services.php" class="sidebar-link">
                <i class="fa-solid fa-wrench"></i> Services
            </a>
            <a href="projects.php" class="sidebar-link">
                <i class="fa-solid fa-diagram-project"></i> Projects
            </a>
            <a href="gallery.php" class="sidebar-link">
                <i class="fa-solid fa-images"></i> Gallery
            </a>
            <a href="leads.php" class="sidebar-link">
                <i class="fa-solid fa-inbox"></i> Leads
                <?php if ($leadBadgeCount > 0): ?>
                <span class="badge-count"><?= $leadBadgeCount ?></span>
                <?php endif; ?>
            </a>

            <!-- SETTINGS -->
            <div class="sidebar-section-label">Settings</div>
            <a href="company-profile.php" class="sidebar-link">
                <i class="fa-solid fa-building"></i> Company Profile
            </a>
        </nav>

        <!-- Sidebar Footer: User Info + Logout -->
        <div class="sidebar-footer">
            <div class="sidebar-user">
                <div class="sidebar-avatar">
                    <?= strtoupper(substr($currentAdmin['username'], 0, 1)) ?>
                </div>
                <div class="sidebar-user-info">
                    <div class="name"><?= htmlspecialchars($currentAdmin['username']) ?></div>
                    <div class="role"><?= htmlspecialchars($currentAdmin['role']) ?></div>
                </div>
            </div>
            <a href="logout.php" class="btn-logout">
                <i class="fa-solid fa-right-from-bracket"></i>
                Sign Out
            </a>
        </div>
    </aside>

    <!-- Mobile Overlay -->
    <div class="admin-sidebar-overlay" id="sidebarOverlay"></div>

    <!-- ═══════════════════════════════════════════
         MAIN CONTENT
    ═══════════════════════════════════════════ -->
    <main class="admin-main">

        <!-- TOPBAR -->
        <div class="admin-topbar">
            <!-- Hamburger (mobile) -->
            <button class="topbar-btn d-lg-none" id="sidebarToggle" aria-label="Toggle sidebar">
                <i class="fa-solid fa-bars"></i>
            </button>

            <!-- Title + Breadcrumb -->
            <div class="topbar-title">
                Executive Dashboard
                <div class="breadcrumb-admin">
                    <a href="index.php">Home</a>
                    <i class="fa-solid fa-chevron-right"></i>
                    <span>Dashboard</span>
                </div>
            </div>

            <!-- Actions -->
            <div class="topbar-actions">
                <!-- Notification Bell -->
                <div class="topbar-btn" title="Notifications">
                    <i class="fa-solid fa-bell"></i>
                    <?php if ($newInquiries > 0): ?>
                    <span class="topbar-notif-dot"></span>
                    <?php endif; ?>
                </div>

                <!-- Admin Avatar -->
                <div class="topbar-btn" title="<?= htmlspecialchars($currentAdmin['username']) ?>">
                    <strong style="font-size:.82rem;color:var(--navy);">
                        <?= strtoupper(substr($currentAdmin['username'], 0, 2)) ?>
                    </strong>
                </div>
            </div>
        </div>

        <!-- PAGE CONTENT -->
        <div class="admin-content">

            <!-- ── KPI CARDS ─────────────────────────────────────── -->
            <div class="row g-3 mb-4">

                <!-- Total Revenue -->
                <div class="col-xl col-md-6">
                    <div class="kpi-card navy">
                        <div class="kpi-icon navy">
                            <i class="fa-solid fa-indian-rupee-sign"></i>
                        </div>
                        <div>
                            <div class="kpi-label">Total Revenue</div>
                            <div class="kpi-value"><?= format_currency($totalRevenue) ?></div>
                            <div class="kpi-change up">
                                <i class="fa-solid fa-arrow-trend-up"></i> Paid receipts
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pending Payments -->
                <div class="col-xl col-md-6">
                    <div class="kpi-card red">
                        <div class="kpi-icon red">
                            <i class="fa-solid fa-clock"></i>
                        </div>
                        <div>
                            <div class="kpi-label">Pending Payments</div>
                            <div class="kpi-value"><?= format_currency($pendingPayments) ?></div>
                            <div class="kpi-change down">
                                <i class="fa-solid fa-triangle-exclamation"></i> Unpaid / Partial
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Total Quotations -->
                <div class="col-xl col-md-6">
                    <div class="kpi-card gold">
                        <div class="kpi-icon gold">
                            <i class="fa-solid fa-file-lines"></i>
                        </div>
                        <div>
                            <div class="kpi-label">Total Quotations</div>
                            <div class="kpi-value"><?= number_format($totalQuotations) ?></div>
                            <div class="kpi-change" style="color:#64748b;">
                                <i class="fa-solid fa-layer-group"></i> All time
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Conversion Rate -->
                <div class="col-xl col-md-6">
                    <div class="kpi-card teal">
                        <div class="kpi-icon teal">
                            <i class="fa-solid fa-rotate"></i>
                        </div>
                        <div>
                            <div class="kpi-label">Conversion Rate</div>
                            <div class="kpi-value"><?= $conversionRate ?>%</div>
                            <div class="kpi-change up">
                                <i class="fa-solid fa-check-double"></i> Quote → Invoice
                            </div>
                        </div>
                    </div>
                </div>

                <!-- New Inquiries -->
                <div class="col-xl col-md-6">
                    <div class="kpi-card green">
                        <div class="kpi-icon green">
                            <i class="fa-solid fa-envelope-open-text"></i>
                        </div>
                        <div>
                            <div class="kpi-label">New Inquiries</div>
                            <div class="kpi-value"><?= number_format($newInquiries) ?></div>
                            <div class="kpi-change up">
                                <i class="fa-solid fa-star"></i> Awaiting response
                            </div>
                        </div>
                    </div>
                </div>
            </div><!-- /KPI row -->


            <!-- ── CHARTS ROW ──────────────────────────────────── -->
            <div class="row g-3 mb-4">

                <!-- Monthly Revenue Bar Chart -->
                <div class="col-lg-6">
                    <div class="admin-card h-100">
                        <div class="admin-card-header">
                            <h6><i class="fa-solid fa-chart-column"></i> Monthly Revenue</h6>
                            <span style="font-size:.75rem;color:#94a3b8;">Last 6 months</span>
                        </div>
                        <div class="admin-card-body">
                            <div class="chart-container">
                                <canvas id="revenueChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- GST Collection Line Chart -->
                <div class="col-lg-6">
                    <div class="admin-card h-100">
                        <div class="admin-card-header">
                            <h6><i class="fa-solid fa-chart-line"></i> GST Collection</h6>
                            <span style="font-size:.75rem;color:#94a3b8;">Last 6 months</span>
                        </div>
                        <div class="admin-card-body">
                            <div class="chart-container">
                                <canvas id="gstChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div><!-- /charts row -->


            <!-- ── 3 TABLES ROW ───────────────────────────────── -->
            <div class="row g-3">

                <!-- Recent Invoices -->
                <div class="col-xl-4 col-lg-6">
                    <div class="admin-card">
                        <div class="admin-card-header">
                            <h6><i class="fa-solid fa-file-invoice-dollar"></i> Recent Invoices</h6>
                            <a href="invoices.php" style="font-size:.78rem;color:var(--teal);">View all</a>
                        </div>
                        <div style="overflow-x:auto;">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Invoice #</th>
                                        <th>Client</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php if (empty($recentInvoices)): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-4">No invoices yet</td></tr>
                                <?php else: ?>
                                    <?php foreach ($recentInvoices as $inv): ?>
                                    <tr>
                                        <td><code style="font-size:.78rem;"><?= htmlspecialchars($inv['invoice_number']) ?></code></td>
                                        <td style="max-width:100px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                            <?= htmlspecialchars($inv['client_name'] ?? '—') ?>
                                        </td>
                                        <td><?= format_currency($inv['grand_total']) ?></td>
                                        <td>
                                            <span class="badge-status <?= paymentBadgeClass($inv['payment_status']) ?>">
                                                <?= ucfirst($inv['payment_status']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="invoice-view.php?id=<?= $inv['id'] ?>" class="btn-action view">
                                                <i class="fa-solid fa-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Pending Quotations -->
                <div class="col-xl-4 col-lg-6">
                    <div class="admin-card">
                        <div class="admin-card-header">
                            <h6><i class="fa-solid fa-file-lines"></i> Pending Quotations</h6>
                            <a href="quotations.php" style="font-size:.78rem;color:var(--teal);">View all</a>
                        </div>
                        <div style="overflow-x:auto;">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Quote #</th>
                                        <th>Client</th>
                                        <th>Amount</th>
                                        <th>Valid Until</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php if (empty($pendingQuotations)): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-4">No pending quotations</td></tr>
                                <?php else: ?>
                                    <?php foreach ($pendingQuotations as $q): ?>
                                    <tr>
                                        <td><code style="font-size:.78rem;"><?= htmlspecialchars($q['quotation_number']) ?></code></td>
                                        <td style="max-width:90px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                            <?= htmlspecialchars($q['client_name'] ?? '—') ?>
                                        </td>
                                        <td><?= format_currency($q['grand_total']) ?></td>
                                        <td style="font-size:.8rem;color:<?= (strtotime($q['valid_until']) < time()) ? '#ef4444' : '#22c55e' ?>;">
                                            <?= date('d M', strtotime($q['valid_until'])) ?>
                                        </td>
                                        <td>
                                            <a href="quotation-convert.php?id=<?= $q['id'] ?>" class="btn-action edit" title="Convert to Invoice">
                                                <i class="fa-solid fa-rotate"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Latest Leads -->
                <div class="col-xl-4 col-lg-12">
                    <div class="admin-card">
                        <div class="admin-card-header">
                            <h6><i class="fa-solid fa-inbox"></i> Latest Leads</h6>
                            <a href="leads.php" style="font-size:.78rem;color:var(--teal);">View all</a>
                        </div>
                        <div style="overflow-x:auto;">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Service</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php if (empty($latestLeads)): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-4">No leads yet</td></tr>
                                <?php else: ?>
                                    <?php foreach ($latestLeads as $lead): ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight:600;"><?= htmlspecialchars($lead['name']) ?></div>
                                            <div style="font-size:.75rem;color:#94a3b8;"><?= htmlspecialchars($lead['phone']) ?></div>
                                        </td>
                                        <td style="max-width:90px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:.82rem;">
                                            <?= htmlspecialchars($lead['service_required'] ?? '—') ?>
                                        </td>
                                        <td>
                                            <span class="badge-status <?= leadBadgeClass($lead['status']) ?>">
                                                <?= ucfirst($lead['status']) ?>
                                            </span>
                                        </td>
                                        <td style="font-size:.78rem;color:#94a3b8;">
                                            <?= date('d M', strtotime($lead['created_at'])) ?>
                                        </td>
                                        <td>
                                            <a href="leads.php?view=<?= $lead['id'] ?>" class="btn-action view">
                                                <i class="fa-solid fa-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div><!-- /tables row -->

        </div><!-- /admin-content -->
    </main>
</div><!-- /admin-wrapper -->

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// ─── Sidebar Mobile Toggle ─────────────────────────────────────────────────
const sidebar  = document.getElementById('adminSidebar');
const overlay  = document.getElementById('sidebarOverlay');
const toggleBtn = document.getElementById('sidebarToggle');

function openSidebar()  { sidebar.classList.add('open');  overlay.classList.add('show'); }
function closeSidebar() { sidebar.classList.remove('open'); overlay.classList.remove('show'); }

if (toggleBtn) toggleBtn.addEventListener('click', openSidebar);
overlay.addEventListener('click', closeSidebar);

// ─── Revenue Bar Chart ─────────────────────────────────────────────────────
const revenueLabels = <?= json_encode($revenueLabels ?: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun']) ?>;
const revenueData   = <?= json_encode(array_map('floatval', $revenueData ?: [0, 0, 0, 0, 0, 0])) ?>;

new Chart(document.getElementById('revenueChart'), {
    type: 'bar',
    data: {
        labels: revenueLabels,
        datasets: [{
            label: 'Revenue (₹)',
            data: revenueData,
            backgroundColor: 'rgba(13,138,114,.75)',
            borderColor: '#0D8A72',
            borderWidth: 2,
            borderRadius: 6,
            borderSkipped: false,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: ctx => ' ₹' + ctx.parsed.y.toLocaleString('en-IN')
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                grid: { color: '#F1F5F9' },
                ticks: {
                    callback: v => '₹' + (v >= 100000 ? (v/100000).toFixed(1)+'L' : v.toLocaleString('en-IN')),
                    font: { size: 11 }
                }
            },
            x: { grid: { display: false }, ticks: { font: { size: 11 } } }
        }
    }
});

// ─── GST Line Chart ────────────────────────────────────────────────────────
const gstLabels = <?= json_encode($gstLabels ?: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun']) ?>;
const gstData   = <?= json_encode(array_map('floatval', $gstData ?: [0, 0, 0, 0, 0, 0])) ?>;

new Chart(document.getElementById('gstChart'), {
    type: 'line',
    data: {
        labels: gstLabels,
        datasets: [{
            label: 'GST Collected (₹)',
            data: gstData,
            borderColor: '#D4AF37',
            backgroundColor: 'rgba(212,175,55,.1)',
            borderWidth: 2.5,
            pointBackgroundColor: '#D4AF37',
            pointRadius: 5,
            pointHoverRadius: 7,
            fill: true,
            tension: 0.4,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: ctx => ' ₹' + ctx.parsed.y.toLocaleString('en-IN')
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                grid: { color: '#F1F5F9' },
                ticks: {
                    callback: v => '₹' + v.toLocaleString('en-IN'),
                    font: { size: 11 }
                }
            },
            x: { grid: { display: false }, ticks: { font: { size: 11 } } }
        }
    }
});
</script>
</body>
</html>
