<?php
/**
 * logout.php — Admin Session Termination
 * Bhagirathi Enterprises Admin Panel
 *
 * Destroys the session, clears the remember-me cookie,
 * and redirects to the login page.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Clear remember-me cookie if it exists
if (isset($_COOKIE['admin_remember'])) {
    setcookie('admin_remember', '', time() - 3600, '/', '', false, true);
}

// Destroy the session completely
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}
session_destroy();

header('Location: login.php');
exit;
