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

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';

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
