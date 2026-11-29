<?php
/**
 * clients.php — Client CRM Management
 * Bhagirathi Enterprises Admin Panel
 *
 * Features:
 *  - DataTables listing of all clients
 *  - Add/Edit via Bootstrap Offcanvas form (AJAX)
 *  - Delete with confirm dialog (AJAX)
 *  - GSTIN JS validation (15-char regex)
 *  - Shipping same-as-billing auto-copy
 */

require_once __DIR__ . '/auth.php';

$pdo = get_pdo();

// ─── CSRF Token ───────────────────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// ─── AJAX Handler ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {

    // CSRF check for all AJAX calls
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        send_json_response('error', 'Invalid CSRF token.');
    }

    $action = $_POST['ajax_action'];

    // ── Save Client (Insert or Update) ────────────────────────────────────────
    if ($action === 'save_client') {
        $id                      = (int) ($_POST['client_id'] ?? 0);
        $business_name           = sanitize_input($_POST['business_name'] ?? '');
        $contact_person          = sanitize_input($_POST['contact_person'] ?? '');
        $phone                   = sanitize_input($_POST['phone'] ?? '');
        $email                   = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
        $billing_address         = sanitize_input($_POST['billing_address'] ?? '');
        $billing_city            = sanitize_input($_POST['billing_city'] ?? '');
        $billing_state           = sanitize_input($_POST['billing_state'] ?? '');
        $billing_state_code      = sanitize_input($_POST['billing_state_code'] ?? '');
        $billing_pincode         = sanitize_input($_POST['billing_pincode'] ?? '');
        $shipping_address        = sanitize_input($_POST['shipping_address'] ?? '');
        $shipping_city           = sanitize_input($_POST['shipping_city'] ?? '');
        $shipping_state          = sanitize_input($_POST['shipping_state'] ?? '');
        $shipping_state_code     = sanitize_input($_POST['shipping_state_code'] ?? '');
        $shipping_pincode        = sanitize_input($_POST['shipping_pincode'] ?? '');
        $gstin                   = strtoupper(sanitize_input($_POST['gstin'] ?? ''));
        $pan                     = strtoupper(sanitize_input($_POST['pan'] ?? ''));
        $client_type             = in_array($_POST['client_type'] ?? '', ['B2B','B2C']) ? $_POST['client_type'] : 'B2C';
        $status                  = in_array($_POST['status'] ?? '', ['active','inactive']) ? $_POST['status'] : 'active';
        $notes                   = sanitize_input($_POST['notes'] ?? '');

        if (empty($business_name)) {
            send_json_response('error', 'Business name is required.');
        }

        // Validate GSTIN if provided
        if (!empty($gstin) && !validate_gstin($gstin)) {
            send_json_response('error', 'Invalid GSTIN format. Must be 15 alphanumeric characters.');
        }

        try {
            if ($id > 0) {
                // UPDATE
                $stmt = $pdo->prepare(
                    "UPDATE clients SET
                        business_name=?, contact_person=?, phone=?, email=?,
                        billing_address=?, billing_city=?, billing_state=?, billing_state_code=?, billing_pincode=?,
                        shipping_address=?, shipping_city=?, shipping_state=?, shipping_state_code=?, shipping_pincode=?,
                        gstin=?, pan=?, client_type=?, status=?, notes=?, updated_at=NOW()
                     WHERE id=?"
                );
                $stmt->execute([
                    $business_name, $contact_person, $phone, $email,
                    $billing_address, $billing_city, $billing_state, $billing_state_code, $billing_pincode,
                    $shipping_address, $shipping_city, $shipping_state, $shipping_state_code, $shipping_pincode,
                    $gstin, $pan, $client_type, $status, $notes, $id
                ]);
                send_json_response('success', 'Client updated successfully.', ['id' => $id]);
            } else {
                // INSERT
                $stmt = $pdo->prepare(
                    "INSERT INTO clients
                        (business_name, contact_person, phone, email,
                         billing_address, billing_city, billing_state, billing_state_code, billing_pincode,
                         shipping_address, shipping_city, shipping_state, shipping_state_code, shipping_pincode,
                         gstin, pan, client_type, status, notes, created_at, updated_at)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())"
                );
                $stmt->execute([
                    $business_name, $contact_person, $phone, $email,
                    $billing_address, $billing_city, $billing_state, $billing_state_code, $billing_pincode,
                    $shipping_address, $shipping_city, $shipping_state, $shipping_state_code, $shipping_pincode,
                    $gstin, $pan, $client_type, $status, $notes
                ]);
                send_json_response('success', 'Client added successfully.', ['id' => (int)$pdo->lastInsertId()]);
            }
        } catch (PDOException $e) {
            error_log('[Bhagirathi Clients] ' . $e->getMessage());
            send_json_response('error', 'Database error: ' . $e->getMessage());
        }
    }

    // ── Fetch single client for editing ──────────────────────────────────────
    if ($action === 'get_client') {
        $id = (int) ($_POST['client_id'] ?? 0);
        try {
            $stmt = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
            $stmt->execute([$id]);
            $client = $stmt->fetch();
            if ($client) {
                send_json_response('success', 'OK', ['client' => $client]);
            } else {
                send_json_response('error', 'Client not found.');
            }
        } catch (PDOException $e) {
            send_json_response('error', 'Database error.');
        }
    }

    // ── Delete Client ─────────────────────────────────────────────────────────
    if ($action === 'delete_client') {
        $id = (int) ($_POST['client_id'] ?? 0);
        try {
            $stmt = $pdo->prepare("DELETE FROM clients WHERE id = ?");
            $stmt->execute([$id]);
            send_json_response('success', 'Client deleted successfully.');
        } catch (PDOException $e) {
            error_log('[Bhagirathi Clients] Delete: ' . $e->getMessage());
            send_json_response('error', 'Cannot delete — client may have linked invoices.');
        }
    }
}

// ─── Load All Clients for DataTables ─────────────────────────────────────────
try {
    $clients = $pdo->query(
        "SELECT id, business_name, contact_person, phone, email, gstin,
                billing_state, client_type, status, created_at
         FROM clients ORDER BY business_name ASC"
    )->fetchAll();
} catch (PDOException $e) {
    $clients = [];
}

// ─── Sidebar lead count ───────────────────────────────────────────────────────
try { $leadBadgeCount = (int)$pdo->query("SELECT COUNT(*) FROM leads WHERE status='new'")->fetchColumn(); }
catch (PDOException $e) { $leadBadgeCount = 0; }

// Indian GST States
$gstStates = [
    '01'=>'Jammu & Kashmir','02'=>'Himachal Pradesh','03'=>'Punjab','04'=>'Chandigarh',
    '05'=>'Uttarakhand','06'=>'Haryana','07'=>'Delhi','08'=>'Rajasthan','09'=>'Uttar Pradesh',
    '10'=>'Bihar','11'=>'Sikkim','12'=>'Arunachal Pradesh','13'=>'Nagaland','14'=>'Manipur',
    '15'=>'Mizoram','16'=>'Tripura','17'=>'Meghalaya','18'=>'Assam','19'=>'West Bengal',
    '20'=>'Jharkhand','21'=>'Odisha','22'=>'Chhattisgarh','23'=>'Madhya Pradesh',
    '24'=>'Gujarat','26'=>'Dadra and Nagar Haveli and Daman & Diu','27'=>'Maharashtra',
    '28'=>'Andhra Pradesh','29'=>'Karnataka','30'=>'Goa','31'=>'Lakshadweep',
    '32'=>'Kerala','33'=>'Tamil Nadu','34'=>'Puducherry','35'=>'Andaman & Nicobar Islands',
    '36'=>'Telangana','37'=>'Andhra Pradesh (New)'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clients — Bhagirathi Enterprises Admin</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap">
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="assets/css/admin.css">
</head>
<body>
<div class="admin-wrapper">

    <!-- ═══════════════ SIDEBAR ═══════════════ -->
    <aside class="admin-sidebar" id="adminSidebar">
        <div class="sidebar-brand">
            <img src="../assets/images/logo.png" alt="BE" onerror="this.style.display='none'">
            <div class="sidebar-brand-text">
                <div class="name">Bhagirathi Enterprises</div>
                <div class="sub">Admin Panel</div>
            </div>
        </div>
        <nav class="sidebar-nav">
            <div class="sidebar-section-label">Overview</div>
            <a href="index.php" class="sidebar-link"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>

            <div class="sidebar-section-label">Billing</div>
            <a href="clients.php" class="sidebar-link active"><i class="fa-solid fa-users"></i> Clients</a>
            <a href="catalog.php" class="sidebar-link"><i class="fa-solid fa-box-open"></i> Catalog</a>
            <a href="quotations.php" class="sidebar-link"><i class="fa-solid fa-file-lines"></i> Quotations</a>
            <a href="invoices.php" class="sidebar-link"><i class="fa-solid fa-file-invoice-dollar"></i> Invoices</a>
            <a href="payments.php" class="sidebar-link"><i class="fa-solid fa-credit-card"></i> Payments</a>
            <a href="reports.php" class="sidebar-link"><i class="fa-solid fa-chart-pie"></i> Reports</a>

            <div class="sidebar-section-label">Website CMS</div>
            <a href="services.php" class="sidebar-link"><i class="fa-solid fa-wrench"></i> Services</a>
            <a href="projects.php" class="sidebar-link"><i class="fa-solid fa-diagram-project"></i> Projects</a>
            <a href="gallery.php" class="sidebar-link"><i class="fa-solid fa-images"></i> Gallery</a>
            <a href="leads.php" class="sidebar-link">
                <i class="fa-solid fa-inbox"></i> Leads
                <?php if ($leadBadgeCount > 0): ?><span class="badge-count"><?= $leadBadgeCount ?></span><?php endif; ?>
            </a>

            <div class="sidebar-section-label">Settings</div>
            <a href="company-profile.php" class="sidebar-link"><i class="fa-solid fa-building"></i> Company Profile</a>
        </nav>
        <div class="sidebar-footer">
            <div class="sidebar-user">
                <div class="sidebar-avatar"><?= strtoupper(substr($currentAdmin['username'], 0, 1)) ?></div>
                <div class="sidebar-user-info">
                    <div class="name"><?= htmlspecialchars($currentAdmin['username']) ?></div>
                    <div class="role"><?= htmlspecialchars($currentAdmin['role']) ?></div>
                </div>
            </div>
            <a href="logout.php" class="btn-logout"><i class="fa-solid fa-right-from-bracket"></i> Sign Out</a>
        </div>
    </aside>

    <div class="admin-sidebar-overlay" id="sidebarOverlay"></div>

    <!-- ═══════════════ MAIN ═══════════════ -->
    <main class="admin-main">
        <div class="admin-topbar">
            <button class="topbar-btn d-lg-none" id="sidebarToggle"><i class="fa-solid fa-bars"></i></button>
            <div class="topbar-title">
                Client Management
                <div class="breadcrumb-admin">
                    <a href="index.php">Home</a>
                    <i class="fa-solid fa-chevron-right"></i>
                    <span>Clients</span>
                </div>
            </div>
            <div class="topbar-actions">
                <div class="topbar-btn"><i class="fa-solid fa-bell"></i></div>
                <div class="topbar-btn"><strong style="font-size:.82rem;"><?= strtoupper(substr($currentAdmin['username'],0,2)) ?></strong></div>
            </div>
        </div>

        <div class="admin-content">

            <!-- Page Header -->
            <div class="admin-page-header">
                <div>
                    <h1>Clients</h1>
                    <div class="breadcrumb-admin" style="margin-top:.3rem;">
                        <?= count($clients) ?> total clients
                    </div>
                </div>
                <button class="btn-admin-primary" data-bs-toggle="offcanvas" data-bs-target="#clientOffcanvas"
                        onclick="resetClientForm()">
                    <i class="fa-solid fa-plus"></i> Add Client
                </button>
            </div>

            <!-- Toast Notification -->
            <div class="position-fixed top-0 end-0 p-3" style="z-index:9999;">
                <div id="actionToast" class="toast align-items-center border-0" role="alert">
                    <div class="d-flex">
                        <div class="toast-body fw-semibold" id="toastMessage"></div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                    </div>
                </div>
            </div>

            <!-- Clients DataTable Card -->
            <div class="admin-card">
                <div class="admin-card-body">
                    <table id="clientsTable" class="admin-table w-100">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Business Name</th>
                                <th>Contact Person</th>
                                <th>Phone</th>
                                <th>GSTIN</th>
                                <th>State</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($clients as $i => $c): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= htmlspecialchars($c['business_name']) ?></strong></td>
                            <td><?= htmlspecialchars($c['contact_person'] ?? '—') ?></td>
                            <td><?= htmlspecialchars($c['phone'] ?? '—') ?></td>
                            <td>
                                <?php if ($c['gstin']): ?>
                                <code style="font-size:.8rem;"><?= htmlspecialchars($c['gstin']) ?></code>
                                <?php else: ?>
                                <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($c['billing_state'] ?? '—') ?></td>
                            <td>
                                <span class="badge-status <?= $c['client_type'] === 'B2B' ? 'badge-sent' : 'badge-draft' ?>">
                                    <?= htmlspecialchars($c['client_type']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge-status <?= $c['status'] === 'active' ? 'badge-paid' : 'badge-unpaid' ?>">
                                    <?= ucfirst($c['status']) ?>
                                </span>
                            </td>
                            <td>
                                <button class="btn-action edit" onclick="editClient(<?= $c['id'] ?>)" title="Edit">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                                <button class="btn-action delete ms-1" onclick="deleteClient(<?= $c['id'] ?>, '<?= htmlspecialchars(addslashes($c['business_name'])) ?>')" title="Delete">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div><!-- /admin-content -->
    </main>
</div><!-- /admin-wrapper -->


<!-- ═══════════════ OFFCANVAS: ADD / EDIT CLIENT ═══════════════ -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="clientOffcanvas" style="width:min(680px,100vw);">
    <div class="offcanvas-header" style="background:var(--navy);color:white;">
        <h5 class="offcanvas-title fw-bold" id="offcanvasTitle">
            <i class="fa-solid fa-user-plus me-2"></i> Add Client
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body p-4" style="background:#F8FAFC;">
        <form id="clientForm" novalidate>
            <input type="hidden" name="ajax_action" value="save_client">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="client_id" id="f_client_id" value="0">

            <!-- Business Info -->
            <div class="form-section">
                <div class="form-section-title">
                    <i class="fa-solid fa-building"></i> Business Information
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="admin-form-label">Business Name <span class="text-danger">*</span></label>
                        <input type="text" class="admin-form-control" name="business_name" id="f_business_name"
                               placeholder="e.g. ABC Pvt. Ltd." required>
                    </div>
                    <div class="col-md-6">
                        <label class="admin-form-label">Contact Person</label>
                        <input type="text" class="admin-form-control" name="contact_person" id="f_contact_person"
                               placeholder="Full name">
                    </div>
                    <div class="col-md-6">
                        <label class="admin-form-label">Phone</label>
                        <input type="tel" class="admin-form-control" name="phone" id="f_phone"
                               placeholder="+91 XXXXX XXXXX">
                    </div>
                    <div class="col-md-6">
                        <label class="admin-form-label">Email</label>
                        <input type="email" class="admin-form-control" name="email" id="f_email"
                               placeholder="email@company.com">
                    </div>
                    <div class="col-md-4">
                        <label class="admin-form-label">GSTIN</label>
                        <input type="text" class="admin-form-control" name="gstin" id="f_gstin"
                               placeholder="27AABCU9603R1ZM" maxlength="15" style="text-transform:uppercase;">
                        <div id="gstinFeedback" class="mt-1" style="font-size:.78rem;"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="admin-form-label">PAN</label>
                        <input type="text" class="admin-form-control" name="pan" id="f_pan"
                               placeholder="AABCU9603R" maxlength="10" style="text-transform:uppercase;">
                    </div>
                    <div class="col-md-2">
                        <label class="admin-form-label">Type</label>
                        <select class="admin-form-control" name="client_type" id="f_client_type">
                            <option value="B2C">B2C</option>
                            <option value="B2B">B2B</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="admin-form-label">Status</label>
                        <select class="admin-form-control" name="status" id="f_status">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Billing Address -->
            <div class="form-section">
                <div class="form-section-title">
                    <i class="fa-solid fa-location-dot"></i> Billing Address
                </div>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="admin-form-label">Address</label>
                        <input type="text" class="admin-form-control" name="billing_address" id="f_billing_address"
                               placeholder="Street / Area / Plot No.">
                    </div>
                    <div class="col-md-4">
                        <label class="admin-form-label">City</label>
                        <input type="text" class="admin-form-control" name="billing_city" id="f_billing_city">
                    </div>
                    <div class="col-md-5">
                        <label class="admin-form-label">State</label>
                        <select class="admin-form-control" name="billing_state_code" id="f_billing_state_code"
                                onchange="syncBillingState(this)">
                            <option value="">— Select State —</option>
                            <?php foreach ($gstStates as $code => $name): ?>
                            <option value="<?= $code ?>"><?= $code ?> — <?= htmlspecialchars($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" name="billing_state" id="f_billing_state">
                    </div>
                    <div class="col-md-3">
                        <label class="admin-form-label">Pincode</label>
                        <input type="text" class="admin-form-control" name="billing_pincode" id="f_billing_pincode"
                               maxlength="6" placeholder="4XXXXX">
                    </div>
                </div>
            </div>

            <!-- Shipping Address -->
            <div class="form-section">
                <div class="form-section-title">
                    <i class="fa-solid fa-truck"></i> Shipping Address
                    <label class="form-check d-flex align-items-center gap-2 ms-auto mb-0" style="font-weight:400;font-size:.82rem;cursor:pointer;">
                        <input type="checkbox" class="form-check-input" id="shippingSame" onchange="copyBillingToShipping(this)">
                        Same as billing
                    </label>
                </div>
                <div id="shippingFields" class="row g-3">
                    <div class="col-12">
                        <label class="admin-form-label">Address</label>
                        <input type="text" class="admin-form-control" name="shipping_address" id="f_shipping_address">
                    </div>
                    <div class="col-md-4">
                        <label class="admin-form-label">City</label>
                        <input type="text" class="admin-form-control" name="shipping_city" id="f_shipping_city">
                    </div>
                    <div class="col-md-5">
                        <label class="admin-form-label">State</label>
                        <select class="admin-form-control" name="shipping_state_code" id="f_shipping_state_code"
                                onchange="syncShippingState(this)">
                            <option value="">— Select State —</option>
                            <?php foreach ($gstStates as $code => $name): ?>
                            <option value="<?= $code ?>"><?= $code ?> — <?= htmlspecialchars($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="hidden" name="shipping_state" id="f_shipping_state">
                    </div>
                    <div class="col-md-3">
                        <label class="admin-form-label">Pincode</label>
                        <input type="text" class="admin-form-control" name="shipping_pincode" id="f_shipping_pincode" maxlength="6">
                    </div>
                </div>
            </div>

            <!-- Notes -->
            <div class="form-section">
                <div class="form-section-title"><i class="fa-solid fa-note-sticky"></i> Notes</div>
                <textarea class="admin-form-control" name="notes" id="f_notes" rows="3"
                          placeholder="Internal notes about this client…"></textarea>
            </div>

            <!-- Submit -->
            <div class="d-flex gap-2 justify-content-end">
                <button type="button" class="btn-admin-secondary" data-bs-dismiss="offcanvas">Cancel</button>
                <button type="submit" class="btn-admin-primary" id="clientSaveBtn">
                    <i class="fa-solid fa-floppy-disk"></i> Save Client
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Confirm Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background:var(--navy);color:white;">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-triangle-exclamation me-2"></i>Confirm Delete</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0">Are you sure you want to delete <strong id="deleteClientName"></strong>?</p>
                <p class="text-danger mt-2 mb-0" style="font-size:.85rem;">
                    <i class="fa-solid fa-circle-exclamation me-1"></i>
                    This may fail if the client has linked invoices or quotations.
                </p>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-danger btn-sm" id="confirmDeleteBtn">
                    <i class="fa-solid fa-trash me-1"></i>Delete
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>

<script>
// ─── Init DataTable ────────────────────────────────────────────────────────
$(document).ready(function () {
    $('#clientsTable').DataTable({
        pageLength: 15,
        order: [[1, 'asc']],
        columnDefs: [{ orderable: false, targets: 8 }],
        language: { search: '', searchPlaceholder: 'Search clients…' }
    });
});

// ─── Sidebar Toggle ────────────────────────────────────────────────────────
document.getElementById('sidebarToggle')?.addEventListener('click', () => {
    document.getElementById('adminSidebar').classList.toggle('open');
    document.getElementById('sidebarOverlay').classList.toggle('show');
});
document.getElementById('sidebarOverlay')?.addEventListener('click', () => {
    document.getElementById('adminSidebar').classList.remove('open');
    document.getElementById('sidebarOverlay').classList.remove('show');
});

// ─── Toast helper ──────────────────────────────────────────────────────────
function showToast(msg, success = true) {
    const el = document.getElementById('actionToast');
    el.className = 'toast align-items-center border-0 text-white ' + (success ? 'bg-success' : 'bg-danger');
    document.getElementById('toastMessage').textContent = msg;
    new bootstrap.Toast(el, { delay: 3000 }).show();
}

// ─── GSTIN live validation ─────────────────────────────────────────────────
document.getElementById('f_gstin').addEventListener('input', function () {
    const v = this.value.toUpperCase();
    this.value = v;
    const fb = document.getElementById('gstinFeedback');
    if (v.length === 0) { fb.textContent = ''; return; }
    const ok = /^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/.test(v);
    fb.textContent = ok ? '✓ Valid GSTIN' : (v.length < 15 ? v.length + '/15 chars' : '✗ Invalid GSTIN format');
    fb.style.color  = ok ? '#22c55e' : '#ef4444';
});

// ─── State sync helpers ────────────────────────────────────────────────────
const stateNames = <?= json_encode(array_values(array_map(fn($k,$v)=>['code'=>$k,'name'=>$v], array_keys($gstStates), $gstStates))) ?>;
const stateMap   = <?= json_encode($gstStates) ?>;

function syncBillingState(sel) {
    document.getElementById('f_billing_state').value = stateMap[sel.value] || '';
}
function syncShippingState(sel) {
    document.getElementById('f_shipping_state').value = stateMap[sel.value] || '';
}

// ─── Shipping same as billing ──────────────────────────────────────────────
function copyBillingToShipping(cb) {
    const fields = ['address','city','state_code','pincode'];
    const disable = cb.checked;
    fields.forEach(f => {
        const src  = document.getElementById('f_billing_' + f);
        const dst  = document.getElementById('f_shipping_' + f);
        if (disable) { dst.value = src.value; dst.disabled = true; }
        else          { dst.disabled = false; }
    });
    if (disable) {
        document.getElementById('f_shipping_state').value =
            document.getElementById('f_billing_state').value;
    }
}

// ─── Reset form for Add ────────────────────────────────────────────────────
function resetClientForm() {
    document.getElementById('clientForm').reset();
    document.getElementById('f_client_id').value = '0';
    document.getElementById('offcanvasTitle').innerHTML =
        '<i class="fa-solid fa-user-plus me-2"></i> Add Client';
    document.getElementById('gstinFeedback').textContent = '';
}

// ─── Load client into form for Edit ───────────────────────────────────────
function editClient(id) {
    $.post('clients.php', {
        ajax_action: 'get_client',
        client_id: id,
        csrf_token: '<?= $csrfToken ?>'
    }, function (res) {
        if (res.status !== 'success') { showToast(res.message, false); return; }
        const c = res.client;
        document.getElementById('f_client_id').value      = c.id;
        document.getElementById('f_business_name').value  = c.business_name  || '';
        document.getElementById('f_contact_person').value = c.contact_person || '';
        document.getElementById('f_phone').value          = c.phone          || '';
        document.getElementById('f_email').value          = c.email          || '';
        document.getElementById('f_gstin').value          = c.gstin          || '';
        document.getElementById('f_pan').value            = c.pan            || '';
        document.getElementById('f_client_type').value    = c.client_type    || 'B2C';
        document.getElementById('f_status').value         = c.status         || 'active';
        document.getElementById('f_notes').value          = c.notes          || '';
        // Billing
        document.getElementById('f_billing_address').value   = c.billing_address    || '';
        document.getElementById('f_billing_city').value      = c.billing_city       || '';
        document.getElementById('f_billing_state_code').value = c.billing_state_code || '';
        document.getElementById('f_billing_state').value     = c.billing_state      || '';
        document.getElementById('f_billing_pincode').value   = c.billing_pincode    || '';
        // Shipping
        document.getElementById('f_shipping_address').value   = c.shipping_address    || '';
        document.getElementById('f_shipping_city').value      = c.shipping_city       || '';
        document.getElementById('f_shipping_state_code').value = c.shipping_state_code || '';
        document.getElementById('f_shipping_state').value     = c.shipping_state      || '';
        document.getElementById('f_shipping_pincode').value   = c.shipping_pincode    || '';

        document.getElementById('offcanvasTitle').innerHTML =
            '<i class="fa-solid fa-pen me-2"></i> Edit Client';
        new bootstrap.Offcanvas(document.getElementById('clientOffcanvas')).show();
    }, 'json');
}

// ─── Delete Client ─────────────────────────────────────────────────────────
let deleteTargetId = null;
function deleteClient(id, name) {
    deleteTargetId = id;
    document.getElementById('deleteClientName').textContent = name;
    new bootstrap.Modal(document.getElementById('deleteModal')).show();
}

document.getElementById('confirmDeleteBtn').addEventListener('click', function () {
    if (!deleteTargetId) return;
    $.post('clients.php', {
        ajax_action: 'delete_client',
        client_id: deleteTargetId,
        csrf_token: '<?= $csrfToken ?>'
    }, function (res) {
        bootstrap.Modal.getInstance(document.getElementById('deleteModal')).hide();
        showToast(res.message, res.status === 'success');
        if (res.status === 'success') {
            setTimeout(() => location.reload(), 1200);
        }
    }, 'json');
});

// ─── Form Submit (AJAX) ────────────────────────────────────────────────────
document.getElementById('clientForm').addEventListener('submit', function (e) {
    e.preventDefault();
    const btn  = document.getElementById('clientSaveBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving…';

    $.post('clients.php', $(this).serialize(), function (res) {
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save Client';
        showToast(res.message, res.status === 'success');
        if (res.status === 'success') {
            bootstrap.Offcanvas.getInstance(document.getElementById('clientOffcanvas')).hide();
            setTimeout(() => location.reload(), 1000);
        }
    }, 'json').fail(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save Client';
        showToast('Request failed. Please try again.', false);
    });
});
</script>
</body>
</html>
