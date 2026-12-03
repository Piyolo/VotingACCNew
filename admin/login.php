<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/db.php';

startSecureSession();

// If already logged in, go to dashboard
if (!empty($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Session expired. Please try again.';
    } else {
        $pdo = getDbConnection();

        if (isRateLimited($pdo, 'admin_login')) {
            $error = 'Too many login attempts. Please wait a few minutes and try again.';
        } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $error = 'Please enter both username and password.';
        } else {
            recordAttempt($pdo, 'admin_login');
            $stmt = $pdo->prepare('SELECT id, username, password_hash, role FROM admins WHERE username = :username');
            $stmt->execute(['username' => $username]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, $admin['password_hash'])) {
                session_regenerate_id(true);
                // A pre-auth CSRF token must not survive into the
                // privileged session, and one browser must not carry
                // a student AND an admin identity at once.
                unset($_SESSION['csrf_token']);
                unset($_SESSION['user_id'], $_SESSION['name']);
                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['admin_username'] = $admin['username'];
                $_SESSION['is_admin'] = true;
                // admins.role is deliberately NOT copied into the session:
                // nothing in the codebase checks it, and a stored-but-unused
                // privilege field invites someone to "gate" on it later
                // without wiring up real enforcement (audit finding #6).

                // Migrate the hash if PHP's default algorithm/cost
                // has moved on since it was created.
                if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
                    $rehash = $pdo->prepare('UPDATE admins SET password_hash = :hash WHERE id = :id');
                    $rehash->execute(['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $admin['id']]);
                }

                // Update last_login
                $update = $pdo->prepare('UPDATE admins SET last_login = NOW() WHERE id = :id');
                $update->execute(['id' => $admin['id']]);

                header('Location: dashboard.php');
                exit;
            }

            $error = 'Invalid username or password.';
        }
        }
    }
}

$csrfToken = csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="description" content="Aklan Catholic College student council election administration.">
    <link rel="icon" href="../assets/logo.png" type="image/png">
    <title>accvote | Admin sign in</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/theme.css?v=20261129">
    <link rel="stylesheet" href="../assets/auth.css?v=20261202">
</head>
<body class="auth-page auth-admin">
<a class="skip-link" href="#main-content">Skip to main content</a>
<main class="page-center auth-shell auth-solo" id="main-content">
    <section class="auth-form-panel" aria-labelledby="adminLoginTitle">
        <div class="card" id="loginCard">
            <p class="auth-eyebrow">Election office · staff access</p>
            <h1 class="card-title" id="adminLoginTitle">Admin sign in</h1>
            <p class="card-subtitle">Manage elections, student records, and results from one workspace.</p>

            <?php if ($error): ?>
                <div class="alert alert-error"><?= h($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="login.php" class="form" id="adminLoginForm">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">

                <div class="form-field">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" required autofocus autocomplete="username">
                </div>

                <div class="form-field">
                    <label for="password">Password</label>
                    <div class="password-field">
                        <input type="password" id="password" name="password" required autocomplete="current-password">
                        <button type="button" class="toggle-password-btn" id="togglePasswordBtn" aria-label="Show password" aria-pressed="false">
                            <svg class="icon-eye" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                            <svg class="icon-eye-off" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a20.3 20.3 0 0 1 5.06-5.94M9.9 4.24A10.4 10.4 0 0 1 12 4c7 0 11 7 11 7a20.3 20.3 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-primary" id="submitBtn">
                    <span class="btn-spinner" aria-hidden="true"></span>
                    <span class="btn-label"><span>Sign in</span></span>
                </button>
            </form>

            <div class="footer-links">
                <a href="../student/login.php">&larr; Student Login</a>
            </div>
        </div>
    </section>
</main>
<script>
    const togglePasswordBtn = document.getElementById('togglePasswordBtn');
    const passwordInput = document.getElementById('password');

    if (togglePasswordBtn && passwordInput) {
        togglePasswordBtn.addEventListener('click', function () {
            const isHidden = passwordInput.type === 'password';
            passwordInput.type = isHidden ? 'text' : 'password';
            this.classList.toggle('is-visible', isHidden);
            this.setAttribute('aria-pressed', String(isHidden));
            this.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });
    }

    const submitBtn = document.getElementById('submitBtn');
    const adminLoginForm = document.getElementById('adminLoginForm');

    if (adminLoginForm && submitBtn) {
        adminLoginForm.addEventListener('submit', function () {
            if (!adminLoginForm.checkValidity()) return;
            submitBtn.classList.add('is-loading');
            submitBtn.disabled = true;
        });
    }
</script>
</body>
</html>
