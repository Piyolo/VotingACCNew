<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/db.php';

startSecureSession();

// If already logged in, skip straight to the dashboard.
if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$justRegistered = isset($_GET['registered']);

// Opened before the POST branch because every query below runs through
// this handle; getDbConnection() caches the connection, so there is only
// ever one connection per request either way.
$pdo = getDbConnection();
syncElectionStatuses($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } else {
        if (isRateLimited($pdo, 'student_login')) {
            $error = 'Too many login attempts. Please wait a few minutes and try again.';
        } else {
        $studentId = trim($_POST['student_id'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($studentId === '' || $password === '') {
            $error = 'Please enter both ID and Password.';
        } else {
            recordAttempt($pdo, 'student_login');
            $stmt = $pdo->prepare('
            SELECT id, name, password, has_voted, registration_status, account_status,
                   school_year_id
            FROM users
            WHERE student_id = :student_id
        ');
            $stmt->execute(['student_id' => $studentId]);
            $user = $stmt->fetch();

            if ($user) {
                if ($user['registration_status'] === 'unregistered') {
                    $error = 'This account needs to be activated. Please <a href="register.php">register first</a>.';
                } elseif ($user['registration_status'] === 'suspended') {
                    $error = 'This account has been suspended. Please contact the election administrator.';
                } elseif (password_verify($password, $user['password'])) {
                    // ------------------------------------------------------
                    // LIFECYCLE GATE — "more than 4 years" = the 5th school
                    // year onward since the student started.
                    //
                    // account_status = 'normal' is the ONLY status where
                    // year_level is auto-computed from school_year_id on
                    // every login. The moment it's anything else
                    // (repeating/undergrad_repeating/suspended_repeating),
                    // the student has taken manual control of their own
                    // year_level (see update-account.php) — this gate never
                    // recomputes or overwrites it again.
                    //
                    // Past the 4-year window a 'normal' student is now
                    // AUTO-GRADUATED on the spot: account_status set to
                    // 'graduated', registration_status set to 'suspended',
                    // the final year level written to the record, and an
                    // activity_logs row added — then login is refused.
                    // (Earlier versions forced a declaration screen here
                    // instead of a declaration screen here — the school wants graduation automatic on the
                    // calendar-year rollover. A wrongly-graduated student is
                    // restored from the admin Students panel by picking a
                    // repeater Lifecycle Status + Active registration, which
                    // is exempt from this gate — or by correcting the start
                    // school year so the student is no longer past 4 years.)
                    // ------------------------------------------------------
                    $activeSchoolYear = getActiveSchoolYear($pdo);
                    $accountStatus = $user['account_status'] ?: 'normal';

                    if ($accountStatus === 'normal' && $user['school_year_id']) {
                        $syStmt = $pdo->prepare('SELECT start_year FROM school_years WHERE id = :id');
                        $syStmt->execute(['id' => $user['school_year_id']]);
                        $studentStartYear = $syStmt->fetchColumn();

                        if ($studentStartYear !== false) {
                            $yearLevelNames = $pdo->query('SELECT name FROM year_levels ORDER BY sort_order, name')->fetchAll(PDO::FETCH_COLUMN);
                            $computed = computeYearLevel((int) $studentStartYear, (int) $activeSchoolYear['start_year'], $yearLevelNames);

                            if (!$computed['blocked']) {
                                // Opportunistic refresh: keep the stored year_level
                                // in sync on every login rather than requiring
                                // a yearly bulk admin action — cheap, and always
                                // correct the moment the calendar rolls over.
                                // (This is what makes year levels go up by 1 on
                                // January 1 — the active school year flips on the
                                // calendar, so the recomputation bumps the level.)
                                if ($computed['label'] !== null) {
                                    $pdo->prepare('UPDATE users SET year_level = :yl WHERE id = :id')
                                        ->execute(['yl' => $computed['label'], 'id' => $user['id']]);
                                }
                            } else {
                                // Past the 4-year window with no status declared:
                                // auto-graduate + suspend in one write. The final
                                // level (last year_levels entry, e.g. "4th Year")
                                // is stored so the record reads as a graduate of
                                // the full program rather than a stale value.
                                $finalLevel = $yearLevelNames[count($yearLevelNames) - 1] ?? null;
                                $pdo->prepare("
                                    UPDATE users
                                    SET account_status = 'graduated',
                                        registration_status = 'suspended',
                                        year_level = :yl
                                    WHERE id = :id
                                ")->execute(['yl' => $finalLevel, 'id' => $user['id']]);

                                $pdo->prepare('INSERT INTO activity_logs (admin_username, action) VALUES (:u, :a)')
                                    ->execute([
                                        'u' => 'system',
                                        'a' => 'Auto-graduated student ' . $studentId . ' (past 4-year window); account suspended',
                                    ]);

                                $error = 'This account has graduated and can no longer log in to vote. '
                                    . 'If this is incorrect, please contact the election administrator.';
                            }
                        }
                    } elseif (in_array($accountStatus, ['dropped', 'graduated'], true)) {
                        $error = $accountStatus === 'dropped'
                            ? 'This account is no longer active. Please contact the election administrator.'
                            : 'This account has graduated and can no longer log in to vote.';
                    }
                    // repeating / undergrad_repeating / suspended_repeating:
                    // fall straight through — year_level is student-managed,
                    // nothing to check or recompute here.

                    if ($error === '') {
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['name'] = $user['name'];

                        // Always land on the dashboard, never straight to
                        // results.php. has_voted is a legacy "voted in at least
                        // one election, ever" flag — with multiple elections
                        // possibly running at once, a student who's voted in one
                        // may still have another to vote, and the dashboard
                        // (which shows real per-election status, plus its own
                        // Results tab) is the right landing spot either way.
                        header('Location: dashboard.php');
                        exit;
                    }
                } else {
                    $error = 'Invalid ID or Password.';
                }
            } else {
                $error = 'Invalid ID or Password.';
            }
        }
        }
    }
}

startSecureSession();
$csrfToken = csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title>accvote | Student sign in</title>
<link rel="icon" href="../assets/logo.png" type="image/png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/theme.css?v=20261129">
<link rel="stylesheet" href="../assets/auth.css?v=20261129">
</head>
<body class="auth-page auth-student">
<a class="skip-link" href="#main-content">Skip to main content</a>
<main class="page-center auth-shell" id="main-content">
    <aside class="auth-brand-panel" aria-label="School identity and student access">
        <div class="auth-brand-lockup">
            <span class="logo-frame"><img src="../assets/logo.png" alt="Aklan Catholic College logo" class="logo" width="64" height="64"></span>
            <span>
                <span class="auth-wordmark">accvote.</span>
                <span class="auth-school-name">Aklan Catholic College</span>
            </span>
        </div>
        <div class="auth-brand-copy">
            <p class="auth-brand-kicker">Student elections</p>
            <p class="auth-brand-title">Your campus. Your vote.</p>
            <p class="auth-brand-description">Sign in with your activated student account to review available elections and submit your ballot.</p>
            <ol class="auth-brand-points">
                <li>Use your school-issued Student ID.</li>
                <li>Review candidates before you confirm.</li>
                <li>Your ballot remains anonymous.</li>
            </ol>
        </div>
    </aside>

    <section class="auth-form-panel" aria-labelledby="loginTitle">
        <div class="auth-panel-bar">
            <a href="<?= appUrl('public/landingpage.php') ?>">&larr; Back to Home</a>
        </div>

        <div class="card<?= $error ? ' has-error' : '' ?>" id="loginCard">
            <h1 class="card-title" id="loginTitle">Student sign in</h1>
            <p class="subtitle">Use your activated account to access your ballot and published results.</p>

            <?php if ($justRegistered && !$error): ?>
                <div class="alert alert-success">Account activated! Please log in with your new password.</div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-error"><?= $error /* may contain a safe internal <a> link, see above */ ?></div>
            <?php endif; ?>

            <form method="POST" action="login.php" class="form" id="loginForm">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">

                <div class="form-field">
                    <label for="student_id">Student ID</label>
                    <input type="text" id="student_id" name="student_id" required autofocus autocomplete="username" inputmode="numeric" placeholder="9-digit Student ID">
                </div>

                <div class="form-field">
                    <label for="password">Password</label>
                    <div class="password-field">
                        <input type="password" id="password" name="password" required autocomplete="current-password">
                        <button type="button" class="toggle-password-btn" id="togglePasswordBtn" aria-label="Show password" aria-pressed="false">
                            <svg class="icon-eye" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            <svg class="icon-eye-off" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a20.3 20.3 0 0 1 5.06-5.94M9.9 4.24A10.4 10.4 0 0 1 12 4c7 0 11 7 11 7a20.3 20.3 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" id="submitBtn">
                    <span class="btn-spinner" aria-hidden="true"></span>
                    <span class="btn-label"><span>Sign in</span></span>
                </button>
            </form>

            <div class="register-cta">
                Not yet registered? <a href="register.php">Activate your account</a>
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
    const loginForm = document.getElementById('loginForm');

    if (loginForm && submitBtn) {
        loginForm.addEventListener('submit', function () {
            if (!loginForm.checkValidity()) return;
            submitBtn.classList.add('is-loading');
            submitBtn.disabled = true;
        });
    }
</script>
</body>
</html>
