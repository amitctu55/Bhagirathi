<?php
/**
 * rbac.php — Granular Role-Based Access Control (RBAC) & Per-User Overrides
 * Bhagirathi Enterprises Admin Panel
 */

if (!defined('BASE_URL')) {
    http_response_code(403);
    exit('Direct access not permitted.');
}

/**
 * Human-readable role labels and badge styles.
 */
function get_role_meta(string $role): array
{
    return match ($role) {
        'super_admin' => ['label' => 'Super Admin',     'badge' => 'badge-converted'],
        'admin'       => ['label' => 'Administrator',   'badge' => 'badge-converted'],
        'management'  => ['label' => 'Management Team', 'badge' => 'badge-sent'],
        'accountant'  => ['label' => 'Accountant',      'badge' => 'badge-paid'],
        'finance'     => ['label' => 'Finance Team',    'badge' => 'badge-partial'],
        default       => ['label' => 'Staff',           'badge' => 'badge-draft'],
    };
}

/**
 * Canonical registry of all controllable admin modules & their PHP pages.
 *
 * @return array<string, array{label:string, section:string, pages:list<string>, write_pages:list<string>}>
 */
function get_rbac_modules(): array
{
    return [
        'dashboard'    => ['label' => 'Dashboard',          'section' => 'Overview',      'pages' => ['index.php'], 'write_pages' => []],
        'clients'      => ['label' => 'Clients / CRM',      'section' => 'Billing & ERP', 'pages' => ['clients.php'], 'write_pages' => []],
        'vendors'      => ['label' => 'Vendors / Suppliers','section' => 'Billing & ERP', 'pages' => ['vendors.php'], 'write_pages' => []],
        'catalog'      => ['label' => 'Item Catalog',       'section' => 'Billing & ERP', 'pages' => ['catalog.php'], 'write_pages' => []],
        'purchases'    => ['label' => 'Purchases',          'section' => 'Billing & ERP', 'pages' => ['purchases.php'], 'write_pages' => []],
        'stock'        => ['label' => 'Stock & Ledger',     'section' => 'Billing & ERP', 'pages' => ['stock.php'], 'write_pages' => []],
        'work_orders'  => ['label' => 'Work Orders',        'section' => 'Billing & ERP', 'pages' => ['work-orders.php', 'work-order-view.php', 'work-order-new.php'], 'write_pages' => ['work-order-new.php']],
        'quotations'   => ['label' => 'Quotations',         'section' => 'Billing & ERP', 'pages' => ['quotations.php', 'quotation-view.php', 'quotation-new.php', 'quotation-convert.php'], 'write_pages' => ['quotation-new.php', 'quotation-convert.php']],
        'invoices'     => ['label' => 'Tax Invoices',       'section' => 'Billing & ERP', 'pages' => ['invoices.php', 'invoice-view.php'], 'write_pages' => []],
        'payments'     => ['label' => 'Payments',           'section' => 'Billing & ERP', 'pages' => ['payments.php'], 'write_pages' => []],
        'reports'      => ['label' => 'GST Reports',        'section' => 'Billing & ERP', 'pages' => ['reports.php'], 'write_pages' => []],
        'services_cms' => ['label' => 'Services',           'section' => 'Website CMS',   'pages' => ['services-cms.php'], 'write_pages' => []],
        'projects_cms' => ['label' => 'Projects',           'section' => 'Website CMS',   'pages' => ['projects-cms.php'], 'write_pages' => []],
        'gallery_cms'  => ['label' => 'Gallery',            'section' => 'Website CMS',   'pages' => ['gallery-cms.php'], 'write_pages' => []],
        'leads'        => ['label' => 'Leads / Inquiries',  'section' => 'Website CMS',   'pages' => ['leads.php'], 'write_pages' => []],
        'frontend_cms' => ['label' => 'Frontend Page Editor','section' => 'Website CMS',  'pages' => ['frontend-cms.php'], 'write_pages' => []],
        'settings'     => ['label' => 'Company Profile',    'section' => 'Settings',      'pages' => ['settings.php'], 'write_pages' => []],
        'users'        => ['label' => 'Team & Roles',       'section' => 'Settings',      'pages' => ['users.php'], 'write_pages' => []],
    ];
}

/**
 * Default access levels ('none' | 'view' | 'full') per role.
 *
 * @return array<string, array<string, string>>
 */
function get_default_role_matrix(): array
{
    $allFull = array_fill_keys(array_keys(get_rbac_modules()), 'full');

    return [
        'super_admin' => $allFull,
        'admin'       => $allFull,
        'management'  => $allFull,
        'accountant'  => [
            'dashboard'    => 'full',
            'clients'      => 'full',
            'vendors'      => 'full',
            'catalog'      => 'full',
            'purchases'    => 'full',
            'stock'        => 'full',
            'work_orders'  => 'full',
            'quotations'   => 'full',
            'invoices'     => 'full',
            'payments'     => 'full',
            'reports'      => 'full',
            'services_cms' => 'none',
            'projects_cms' => 'none',
            'gallery_cms'  => 'none',
            'leads'        => 'none',
            'frontend_cms' => 'none',
            'settings'     => 'none',
            'users'        => 'none',
        ],
        'finance'     => [
            'dashboard'    => 'full',
            'clients'      => 'view',
            'vendors'      => 'view',
            'catalog'      => 'none',
            'purchases'    => 'view',
            'stock'        => 'none',
            'work_orders'  => 'view',
            'quotations'   => 'view',
            'invoices'     => 'full',
            'payments'     => 'full',
            'reports'      => 'full',
            'services_cms' => 'none',
            'projects_cms' => 'none',
            'gallery_cms'  => 'none',
            'leads'        => 'none',
            'frontend_cms' => 'none',
            'settings'     => 'none',
            'users'        => 'none',
        ],
        'staff'       => [
            'dashboard'    => 'full',
            'clients'      => 'none',
            'catalog'      => 'none',
            'work_orders'  => 'none',
            'quotations'   => 'none',
            'invoices'     => 'none',
            'payments'     => 'none',
            'reports'      => 'none',
            'services_cms' => 'full',
            'projects_cms' => 'full',
            'gallery_cms'  => 'full',
            'leads'        => 'full',
            'frontend_cms' => 'full',
            'settings'     => 'none',
            'users'        => 'none',
        ],
    ];
}

/**
 * Load effective role preset permissions (DB overrides merged onto defaults).
 *
 * @return array<string, string>
 */
function get_effective_role_permissions(?PDO $pdo, string $role): array
{
    $defaults = get_default_role_matrix();
    $base     = $defaults[$role] ?? $defaults['staff'];
    if ($role === 'super_admin') {
        return $defaults['super_admin'];
    }

    if ($pdo) {
        try {
            $stmt = $pdo->prepare("SELECT permissions FROM role_permissions WHERE role = ? LIMIT 1");
            $stmt->execute([$role]);
            $json = $stmt->fetchColumn();
            if (is_string($json) && $json !== '') {
                $saved = json_decode($json, true);
                if (is_array($saved)) {
                    foreach ($base as $mod => $lvl) {
                        if (isset($saved[$mod]) && in_array($saved[$mod], ['none', 'view', 'full'], true)) {
                            $base[$mod] = $saved[$mod];
                        }
                    }
                }
            }
        } catch (PDOException $e) {
            error_log('[Bhagirathi RBAC] role_permissions query failed: ' . $e->getMessage());
        }
    }

    return $base;
}

/**
 * Compute effective permissions for a specific admin user (role preset + per-user overrides).
 *
 * @return array<string, string>
 */
function get_user_effective_permissions(?PDO $pdo, array $admin): array
{
    $role = (string)($admin['role'] ?? 'staff');
    if ($role === 'super_admin') {
        return get_default_role_matrix()['super_admin'];
    }

    $perms = get_effective_role_permissions($pdo, $role);
    if (!empty($admin['permissions']) && is_string($admin['permissions'])) {
        $overrides = json_decode($admin['permissions'], true);
        if (is_array($overrides)) {
            foreach ($perms as $mod => $lvl) {
                if (isset($overrides[$mod]) && in_array($overrides[$mod], ['none', 'view', 'full'], true)) {
                    $perms[$mod] = $overrides[$mod];
                }
            }
        }
    }

    return $perms;
}

/**
 * Resolve which module key + minimum required access level a given page/request needs.
 *
 * @return array{module:string|null, level:string}
 */
function resolve_page_requirement(string $page): array
{
    // Special case: quotation-new.php handles both Quotations and Invoices
    if ($page === 'quotation-new.php') {
        $isInv = (!empty($_GET['inv_id']) || (($_GET['doc_type'] ?? '') === 'invoice') || (($_POST['doc_type'] ?? '') === 'invoice'));
        return ['module' => $isInv ? 'invoices' : 'quotations', 'level' => 'full'];
    }

    foreach (get_rbac_modules() as $modKey => $info) {
        if (in_array($page, $info['pages'], true)) {
            $isWritePage = in_array($page, $info['write_pages'], true);
            $isWritePost = ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['action'] ?? '') !== 'get'));
            $reqLevel    = ($isWritePage || $isWritePost) ? 'full' : 'view';
            return ['module' => $modKey, 'level' => $reqLevel];
        }
    }

    return ['module' => null, 'level' => 'view'];
}

/**
 * Check if an access level satisfies a required level ('none' < 'view' < 'full').
 */
function access_level_allows(string $actual, string $required = 'view'): bool
{
    $rank = ['none' => 0, 'view' => 1, 'full' => 2];
    return ($rank[$actual] ?? 0) >= ($rank[$required] ?? 1);
}

/**
 * Check whether the user (or global $currentAdmin) can access a module at the given level.
 */
function can_access_module(string $moduleKey, string $required = 'view', ?array $admin = null): bool
{
    global $currentAdmin, $currentPermissions;
    $user = $admin ?? $currentAdmin ?? null;
    if (!$user) {
        return false;
    }
    if (($user['role'] ?? '') === 'super_admin') {
        return true;
    }
    $perms = is_array($currentPermissions ?? null) && $admin === null
        ? $currentPermissions
        : get_user_effective_permissions(function_exists('get_pdo') ? get_pdo() : null, $user);

    return access_level_allows($perms[$moduleKey] ?? 'none', $required);
}

/**
 * Check whether a role or current user can open a given page filename.
 */
function can_access_page(string $role, string $page): bool
{
    global $currentAdmin, $currentPermissions;
    $req = resolve_page_requirement($page);
    if ($req['module'] === null) {
        return true;
    }
    if ($currentAdmin && is_array($currentPermissions ?? null)) {
        return access_level_allows($currentPermissions[$req['module']] ?? 'none', $req['level']);
    }
    $perms = get_effective_role_permissions(function_exists('get_pdo') ? get_pdo() : null, $role);
    return access_level_allows($perms[$req['module']] ?? 'none', $req['level']);
}

/**
 * Explicit page guard helper (e.g., checkPageAccess('work_orders')).
 */
function checkPageAccess(string $moduleKey, string $requiredLevel = 'view'): void
{
    global $currentAdmin;
    $role = (string)($currentAdmin['role'] ?? 'staff');
    if (can_access_module($moduleKey, $requiredLevel)) {
        return;
    }
    render_rbac_denied($role, $moduleKey);
}

/**
 * Enforce access for the current request; aborts with HTTP 403 if denied.
 */
function enforce_rbac(string $role, string $page): void
{
    if ($role === 'super_admin') {
        return;
    }
    $req = resolve_page_requirement($page);
    if ($req['module'] === null) {
        return;
    }
    if (can_access_module($req['module'], $req['level'])) {
        return;
    }
    render_rbac_denied($role, $page);
}

/**
 * Render clean 403 Access Denied JSON or HTML response and exit.
 */
function render_rbac_denied(string $role, string $target): never
{
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
              strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' || $isAjax) {
        send_json_response('forbidden', 'Access denied for your role (' . get_role_meta($role)['label'] . ').');
    }

    http_response_code(403);
    $roleLabel = htmlspecialchars(get_role_meta($role)['label']);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>403 Access Denied | Bhagirathi Admin</title>'
       . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">'
       . '<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">'
       . '</head><body style="background:#f1f5f9;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:1rem;">'
       . '<div class="card border-0 shadow-sm" style="max-width:460px;width:100%;border-radius:14px;">'
       . '<div class="card-body p-4 text-center">'
       . '<div class="mb-3" style="font-size:2.5rem;color:#dc2626;"><i class="fas fa-shield-alt"></i></div>'
       . '<h4 class="fw-bold mb-2" style="color:#0B2239;">Access Restricted (403)</h4>'
       . '<p class="text-muted mb-3">Your account (<strong>' . $roleLabel . '</strong>) does not have permission to access <code>' . htmlspecialchars($target) . '</code>.</p>'
       . '<a href="index.php" class="btn btn-primary" style="background:#0B2239;border-color:#0B2239;"><i class="fas fa-arrow-left me-1"></i>Back to Dashboard</a>'
       . '</div></div></body></html>';
    exit;
}
