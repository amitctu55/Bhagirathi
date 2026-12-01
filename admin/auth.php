<?php
/**
 * auth.php — Session Guard Include
 * Bhagirathi Enterprises Admin Panel
 *
 * Include this at the top of every protected admin page.
 * Verifies an active admin session and loads the current admin record.
 *
 * Provides: $currentAdmin (array)
 */

require_once dirname(__DIR__) . '/includes/security.php';
start_secure_session();

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/rbac.php';
require_once dirname(__DIR__) . '/includes/work-order-ledger.php';
require_once dirname(__DIR__) . '/includes/payment-ledger.php';
require_once dirname(__DIR__) . '/includes/cms-content.php';
require_once dirname(__DIR__) . '/includes/inventory-ledger.php';

// Redirect unauthenticated visitors to the login page
if (!is_logged_in()) {
    redirect(BASE_URL . '/admin/login.php');
}

// Fetch the current admin record from the database
$pdo  = get_pdo();
$stmt = $pdo->prepare("SELECT * FROM admins WHERE id = ? AND is_active = 1 LIMIT 1");
$stmt->execute([$_SESSION['admin_id']]);
$currentAdmin = $stmt->fetch();

// If the admin no longer exists or is deactivated, destroy session and redirect
if (!$currentAdmin) {
    session_destroy();
    redirect(BASE_URL . '/admin/login.php');
}

// Keep session username in sync with DB
$_SESSION['admin_username'] = $currentAdmin['username'];
$_SESSION['admin_role']     = $currentAdmin['role'];

// Load effective module permissions (role preset + per-user overrides)
$currentPermissions = get_user_effective_permissions($pdo, $currentAdmin);

// Enforce Role-Based Access Control on every protected admin page
enforce_rbac((string)$currentAdmin['role'], basename($_SERVER['PHP_SELF']));
