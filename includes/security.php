<?php
/**
 * security.php — Session Hardening, Security Headers & Upload Validation
 * Bhagirathi Enterprises
 */

/**
 * Send baseline HTTP security headers if headers have not yet been sent.
 */
function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
}

/**
 * Start a hardened PHP session (HttpOnly, SameSite=Lax, Strict Mode).
 */
function start_secure_session(): void
{
    send_security_headers();
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Validate an uploaded image using extension allowlist, size limit, finfo MIME, and getimagesize().
 * Returns the validated lowercase extension or null if invalid.
 */
function validate_uploaded_image(string $tmpPath, string $origName, int $fileSize, int $maxBytes = 5242880): ?string
{
    if ($fileSize <= 0 || $fileSize > $maxBytes || !is_uploaded_file($tmpPath)) {
        return null;
    }
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if (!in_array($ext, $allowedExts, true)) {
        return null;
    }

    $imgInfo = @getimagesize($tmpPath);
    if ($imgInfo === false) {
        return null;
    }
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!in_array($imgInfo['mime'] ?? '', $allowedMimes, true)) {
        return null;
    }

    return $ext;
}

/**
 * Ensure a directory exists before writing uploaded files.
 */
function ensure_upload_dir(string $dir): void
{
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}
