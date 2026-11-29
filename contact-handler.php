<?php
/**
 * contact-handler.php — Contact Form POST Endpoint
 * Bhagirathi Enterprises
 *
 * Accepts AJAX / form POST requests, validates and sanitises inputs,
 * then inserts a new inquiry record into the database.
 *
 * Expected POST fields:
 *   name    string  required
 *   phone   string  required  (10-digit Indian mobile)
 *   email   string  required
 *   subject string  optional
 *   message string  optional
 *
 * Returns JSON:
 *   { "status": "success"|"error", "message": "...", ...extra }
 */

// ─── Bootstrap ────────────────────────────────────────────────────────────────

// Security: prevent direct file execution without proper HTTP context
if (php_sapi_name() === 'cli') {
    exit('CLI execution not supported.');
}

// Prevent browser caching of API responses
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

// Start session if not already running (needed for CSRF / rate limiting later)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Load core dependencies
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

// ─── Method Guard ─────────────────────────────────────────────────────────────

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response('error', 'Method Not Allowed. Use POST.', ['allowed' => ['POST']]);
}

// ─── Collect & Sanitise Inputs ────────────────────────────────────────────────

// Read raw POST values (support both form-encoded and JSON body)
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (str_contains($contentType, 'application/json')) {
    // JSON body (e.g. fetch() with Content-Type: application/json)
    $raw   = json_decode(file_get_contents('php://input'), true) ?? [];
    $input = array_map('strval', $raw);
} else {
    // Standard form-encoded POST
    $input = $_POST;
}

$name    = sanitize_input($input['name']    ?? '');
$phone   = sanitize_input($input['phone']   ?? '');
$email   = sanitize_input($input['email']   ?? '');
$subject = sanitize_input($input['subject'] ?? '');
$message = sanitize_input($input['message'] ?? '');

// ─── Validation ───────────────────────────────────────────────────────────────

$errors = [];

// Name: required, min 2 chars
if (empty($name)) {
    $errors['name'] = 'Name is required.';
} elseif (mb_strlen($name) < 2) {
    $errors['name'] = 'Name must be at least 2 characters.';
}

// Phone: required, must be 10-digit Indian mobile number
if (empty($phone)) {
    $errors['phone'] = 'Phone number is required.';
} elseif (!preg_match('/^[6-9]\d{9}$/', preg_replace('/\D/', '', $phone))) {
    // Strip non-digits first, then validate 10-digit format starting with 6–9
    $errors['phone'] = 'Please enter a valid 10-digit Indian mobile number.';
}

// Email: required and must be valid
if (empty($email)) {
    $errors['email'] = 'Email address is required.';
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Please enter a valid email address.';
}

// If any validation errors, return them all at once
if (!empty($errors)) {
    send_json_response('error', 'Please fix the highlighted fields.', ['errors' => $errors]);
}

// ─── Database Insert ──────────────────────────────────────────────────────────

try {
    $pdo = get_pdo();

    $stmt = $pdo->prepare(
        'INSERT INTO inquiries
            (name, phone, email, subject, message, source, ip_address, created_at)
         VALUES
            (:name, :phone, :email, :subject, :message, :source, :ip_address, NOW())'
    );

    $stmt->execute([
        ':name'       => $name,
        ':phone'      => preg_replace('/\D/', '', $phone), // store digits only
        ':email'      => strtolower($email),               // normalise to lowercase
        ':subject'    => $subject,
        ':message'    => $message,
        ':source'     => 'contact-form',
        ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
    ]);

    $newId = $pdo->lastInsertId();

    // Log successful submission for monitoring
    error_log("[Bhagirathi] New inquiry #{$newId} from {$email} ({$phone})");

    // ── Optional: send notification email ─────────────────────────────────
    // Uncomment and configure once SMTP/PHPMailer is set up:
    //
    // $settings = get_company_settings();
    // $adminEmail = $settings['admin_email'] ?? 'admin@example.com';
    // mail($adminEmail, "New Inquiry: {$subject}", "Name: {$name}\nPhone: {$phone}\nEmail: {$email}\n\n{$message}");

    send_json_response('success', 'Thank you! We have received your enquiry and will contact you shortly.', [
        'inquiry_id' => (int) $newId,
    ]);

} catch (PDOException $e) {
    // Log internally but never expose DB details to the client
    error_log('[Bhagirathi] contact-handler DB error: ' . $e->getMessage());

    send_json_response('error', 'We could not process your request right now. Please try again later or call us directly.');
}
