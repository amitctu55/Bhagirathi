<?php
/**
 * login.php — Admin Login Page
 * Bhagirathi Enterprises Admin Panel
 *
 * Features:
 *  - CSRF token generation and verification
 *  - bcrypt password verification
 *  - "Remember Me" cookie support
 *  - Session fixation prevention (session_regenerate_id)
 */

require_once dirname(__DIR__) . '/includes/security.php';
start_secure_session();

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';

// If already logged in, redirect to dashboard
if (is_logged_in()) {
    redirect(BASE_URL . '/admin/index.php');
}

$error   = '';
$success = '';

// ─── CSRF Token Generation ───────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// ─── POST Handler ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. CSRF validation
    $submittedToken = trim($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $submittedToken)) {
        $error = 'Invalid request. Please try again.';
    } else {
        // 2. Sanitise inputs
        $identifier = trim($_POST['identifier'] ?? '');  // username or email
        $password   = $_POST['password'] ?? '';

        if (empty($identifier) || empty($password)) {
            $error = 'Please enter your username/email and password.';
        } else {
            try {
                $pdo  = get_pdo();
                // Fetch admin by username OR email
                $stmt = $pdo->prepare(
                    "SELECT * FROM admins
                     WHERE (username = ? OR email = ?) AND is_active = 1
                     LIMIT 1"
                );
                $stmt->execute([$identifier, $identifier]);
                $admin = $stmt->fetch();

                if ($admin && password_verify($password, $admin['password'])) {
                    // 3. Prevent session fixation
                    session_regenerate_id(true);

                    // 4. Set session variables
                    $_SESSION['admin_id']       = $admin['id'];
                    $_SESSION['admin_username'] = $admin['username'];
                    $_SESSION['admin_role']     = $admin['role'];

                    // 5. Update last login timestamp
                    $upd = $pdo->prepare("UPDATE admins SET last_login = NOW() WHERE id = ?");
                    $upd->execute([$admin['id']]);

                    // 6. Remember Me — 30-day cookie
                    if (!empty($_POST['remember_me'])) {
                        $token      = bin2hex(random_bytes(32));
                        $expiry     = time() + (30 * 24 * 3600);
                        setcookie('admin_remember', $token, $expiry, '/', '', false, true);
                        // Store hashed token in DB for validation
                        $rem = $pdo->prepare("UPDATE admins SET remember_token = ? WHERE id = ?");
                        $rem->execute([hash('sha256', $token), $admin['id']]);
                    }

                    // 7. Redirect to dashboard
                    redirect(BASE_URL . '/admin/index.php');

                } else {
                    $error = 'Invalid username or password. Please try again.';
                }

            } catch (PDOException $e) {
                error_log('[Bhagirathi Admin Login] ' . $e->getMessage());
                $error = 'A database error occurred. Please try again later.';
            }
        }
    }

    // Regenerate CSRF token after every POST attempt
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $csrfToken = $_SESSION['csrf_token'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login — Bhagirathi Enterprises</title>
    <link rel="icon" type="image/png" href="../assets/images/logo.png">

    <!-- Bootstrap 5.3 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap">
    <!-- Admin CSS -->
    <link rel="stylesheet" href="assets/css/admin.css">

    <style>
        .login-box .form-label { font-weight: 600; font-size: .875rem; color: #374151; }
        .login-box .form-control {
            border: 1.5px solid #E2E8F0;
            border-radius: 8px;
            padding: .65rem 1rem;
            font-size: .9rem;
            transition: all .25s ease;
        }
        .login-box .form-control:focus {
            border-color: var(--teal);
            box-shadow: 0 0 0 3px rgba(13,138,114,.12);
        }
        .password-wrapper { position: relative; }
        .password-toggle {
            position: absolute;
            right: .9rem;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #94a3b8;
            cursor: pointer;
            padding: 0;
            line-height: 1;
            font-size: .95rem;
        }
        .password-toggle:hover { color: var(--teal); }
        .btn-login {
            background: linear-gradient(135deg, var(--teal), #0a7260);
            color: white;
            border: none;
            border-radius: 8px;
            padding: .75rem;
            font-weight: 700;
            font-size: .95rem;
            width: 100%;
            transition: all .25s ease;
            letter-spacing: .02em;
        }
        .btn-login:hover {
            background: linear-gradient(135deg, #10a688, var(--teal));
            box-shadow: 0 6px 20px rgba(13,138,114,.35);
            transform: translateY(-1px);
        }
        .login-divider {
            display: flex;
            align-items: center;
            gap: 1rem;
            color: #cbd5e1;
            font-size: .8rem;
            margin: 1.5rem 0;
        }
        .login-divider::before,
        .login-divider::after { content: ''; flex: 1; height: 1px; background: #E2E8F0; }
        .back-link {
            text-align: center;
            margin-top: 1.5rem;
            font-size: .82rem;
            color: rgba(255,255,255,.55);
        }
        .back-link a { color: var(--gold); font-weight: 600; }
        .back-link a:hover { color: var(--gold-light); }
        .login-logo-fallback {
            width: 56px; height: 56px;
            background: linear-gradient(135deg, var(--navy), var(--teal));
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto .75rem;
            font-family: var(--font-head);
            font-size: 1.3rem;
            color: var(--gold);
            font-weight: 700;
        }
    </style>
</head>
<body>
<div class="login-page">
    <div style="position:relative;z-index:1;width:100%;max-width:420px;">

        <!-- Login Box -->
        <div class="login-box">
            <!-- Logo / Brand -->
            <div class="login-logo">
                <img src="../assets/images/logo.png"
                     alt="Bhagirathi Enterprises"
                     onerror="this.style.display='none';document.getElementById('logo-fallback').style.display='flex';">
                <div id="logo-fallback" class="login-logo-fallback" style="display:none;">BE</div>
                <h2>Bhagirathi Enterprises</h2>
                <p>Management, Accountant &amp; Finance Portal</p>
            </div>

            <!-- Error / Success Alerts -->
            <?php if ($error): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 py-2 mb-4"
                 style="font-size:.875rem;border-radius:8px;">
                <i class="fa-solid fa-circle-exclamation"></i>
                <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>

            <?php if ($success): ?>
            <div class="alert alert-success d-flex align-items-center gap-2 py-2 mb-4"
                 style="font-size:.875rem;border-radius:8px;">
                <i class="fa-solid fa-circle-check"></i>
                <?= htmlspecialchars($success) ?>
            </div>
            <?php endif; ?>

            <!-- Login Form -->
            <form method="POST" action="" novalidate id="loginForm">
                <!-- CSRF Token -->
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">

                <!-- Username / Email -->
                <div class="mb-3">
                    <label for="identifier" class="form-label">
                        <i class="fa-solid fa-user me-1" style="color:var(--teal);"></i>
                        Username or Email
                    </label>
                    <input type="text"
                           class="form-control"
                           id="identifier"
                           name="identifier"
                           value="<?= htmlspecialchars($_POST['identifier'] ?? '') ?>"
                           placeholder="Enter username or email"
                           autocomplete="username"
                           required
                           autofocus>
                </div>

                <!-- Password -->
                <div class="mb-3">
                    <label for="password" class="form-label">
                        <i class="fa-solid fa-lock me-1" style="color:var(--teal);"></i>
                        Password
                    </label>
                    <div class="password-wrapper">
                        <input type="password"
                               class="form-control"
                               id="password"
                               name="password"
                               placeholder="Enter your password"
                               autocomplete="current-password"
                               required>
                        <button type="button" class="password-toggle" id="togglePassword" aria-label="Toggle password">
                            <i class="fa-solid fa-eye" id="toggleIcon"></i>
                        </button>
                    </div>
                </div>

                <!-- Remember Me -->
                <div class="d-flex align-items-center justify-content-between mb-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox"
                               id="remember_me" name="remember_me" value="1">
                        <label class="form-check-label" for="remember_me"
                               style="font-size:.85rem;color:#64748b;">
                            Remember me for 30 days
                        </label>
                    </div>
                </div>

                <!-- Submit -->
                <button type="submit" class="btn-login" id="loginBtn">
                    <i class="fa-solid fa-right-to-bracket me-2"></i>
                    Sign In to Admin Panel
                </button>
            </form>
        </div>

        <!-- Back to Website link (outside white box) -->
        <div class="back-link">
            <a href="<?= BASE_URL ?>/">
                <i class="fa-solid fa-arrow-left me-1"></i>
                Back to Website
            </a>
        </div>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Password visibility toggle
document.getElementById('togglePassword').addEventListener('click', function () {
    const pwd  = document.getElementById('password');
    const icon = document.getElementById('toggleIcon');
    if (pwd.type === 'password') {
        pwd.type = 'text';
        icon.className = 'fa-solid fa-eye-slash';
    } else {
        pwd.type = 'password';
        icon.className = 'fa-solid fa-eye';
    }
});

// Prevent double-submit on login
document.getElementById('loginForm').addEventListener('submit', function () {
    const btn = document.getElementById('loginBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i>Signing in…';
});
</script>
</body>
</html>
