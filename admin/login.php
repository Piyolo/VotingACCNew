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
    <link rel="stylesheet" href="../assets/auth.css?v=20261129">
</head>
<body class="auth-page auth-admin">
<a class="skip-link" href="#main-content">Skip to main content</a>
<main class="page-center auth-shell" id="main-content">
    <aside class="auth-brand-panel" aria-label="School identity and election administration">
        <div class="auth-brand-lockup">
            <span class="logo-frame"><img src="../assets/logo.png" alt="Aklan Catholic College logo" class="logo" width="64" height="64"></span>
            <span>
                <span class="auth-wordmark">accvote.</span>
                <span class="auth-school-name">Aklan Catholic College</span>
            </span>
        </div>
        <div class="auth-brand-copy">
            <p class="auth-brand-kicker">Election administration</p>
            <p class="auth-brand-title">One place for every election.</p>
            <p class="auth-brand-description">Manage schedules, student records, and verified results from the school election workspace.</p>
            <ol class="auth-brand-points">
                <li>Configure positions before voting opens.</li>
                <li>Keep student records and access current.</li>
                <li>Publish results from confirmed submissions.</li>
            </ol>
        </div>
    </aside>

    <section class="auth-form-panel" aria-labelledby="adminLoginTitle">
        <div class="auth-panel-bar">
            <a href="<?= appUrl('public/landingpage.php') ?>">&larr; Back to Home</a>
        </div>

        <div class="card" id="loginCard">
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
                    <input type="password" id="password" name="password" required autocomplete="current-password">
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
