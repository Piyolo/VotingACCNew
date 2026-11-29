<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/student_records.php';

startSecureSession();

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . appUrl('student/dashboard.php'));
    exit;
}

$pdo = getDbConnection();
$yearLevelNames = $pdo->query('SELECT name FROM year_levels ORDER BY sort_order, name')->fetchAll(PDO::FETCH_COLUMN);
$csrfToken = csrfToken();
$error = '';
$success = false;
$student = null;
$postedStudentId = trim($_POST['student_id'] ?? '');
$postedYearLevel = trim($_POST['year_level'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Session expired. Please try again.';
    } elseif (isRateLimited($pdo, 'register', 5, 600)) {
        $error = 'Too many attempts. Please wait a few minutes and try again, or contact the election administrator.';
    } elseif (!validateStudentIdFormat($postedStudentId)) {
        $error = 'Student ID must be exactly 9 digits.';
    } else {
        $action = $_POST['action'] ?? 'lookup';
        if ($action === 'lookup') {
            recordAttempt($pdo, 'register');
            $lookup = loadStudentActivationRecord($pdo, $postedStudentId);
            if ($lookup['ok']) {
                $student = $lookup['student'];
                $postedYearLevel = (string) $student['year_level'];
            } else {
                $error = $lookup['error'];
            }
        } elseif ($action === 'activate') {
            $password = $_POST['password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';
            if ($postedYearLevel === '' || $password === '' || $confirm === '') {
                $error = 'Please choose your year level and enter both passwords.';
            } elseif (($policyError = passwordPolicyError($password)) !== null) {
                $error = $policyError;
            } elseif ($password !== $confirm) {
                $error = 'Passwords do not match.';
            } else {
                recordAttempt($pdo, 'register');
                $lookup = loadStudentActivationRecord($pdo, $postedStudentId);
                if (!$lookup['ok']) {
                    $error = $lookup['error'];
                } else {
                    $student = $lookup['student'];
                    $activation = activateStudentRecord(
                        $pdo,
                        $postedStudentId,
                        $password,
                        $postedYearLevel,
                        !empty($_POST['confirm_year_level'])
                    );
                    if ($activation['ok']) {
                        $success = true;
                        header('Refresh: 2; URL=' . appUrl('student/login.php') . '?registered=1');
                    } else {
                        $error = $activation['error'];
                    }
                }
            }
        } else {
            $error = 'Invalid activation step. Please start again with your Student ID.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>accvote | Activate account</title>
    <link rel="icon" href="../assets/logo.png" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@500;600;700;800&family=Inter:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/theme.css?v=20261129">
    <link rel="stylesheet" href="../assets/auth.css?v=20261129">
</head>
<body class="auth-page auth-register">
<a class="skip-link" href="#main-content">Skip to main content</a>
<main class="page-center auth-shell" id="main-content">
    <aside class="auth-brand-panel" aria-label="School identity and account activation">
        <div class="auth-brand-lockup">
            <span class="logo-frame"><img src="../assets/logo.png" alt="Aklan Catholic College logo" class="logo" width="64" height="64"></span>
            <span>
                <span class="auth-wordmark">accvote.</span>
                <span class="auth-school-name">Aklan Catholic College</span>
            </span>
        </div>
        <div class="auth-brand-copy">
            <p class="auth-brand-kicker">Account activation</p>
            <p class="auth-brand-title">Start with your school record.</p>
            <p class="auth-brand-description">Use the Student ID already on the school roster. Your official enrollment details are filled in for you.</p>
            <ol class="auth-brand-points">
                <li>Your ID must already be in the voter roster.</li>
                <li>Official identity details stay read-only.</li>
                <li>Only your year level can be corrected.</li>
            </ol>
        </div>
    </aside>

    <section class="auth-form-panel" aria-labelledby="activationTitle">
        <div class="auth-panel-bar">
            <a href="<?= h(appUrl('public/landingpage.php')) ?>">&larr; Back to Home</a>
        </div>

        <div class="card activation-card<?= $error ? ' has-error' : '' ?>">
            <h1 class="card-title" id="activationTitle">Activate your account</h1>
            <p class="subtitle">Confirm your school record, then create a password for your student account.</p>

            <?php if ($error): ?>
                <div class="alert alert-error"><?= h($error) ?></div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="success-msg">Account activated. Redirecting you to the login page…</div>
            <?php elseif ($student): ?>
                <div class="activation-progress" aria-label="Activation progress">
                    <span class="complete">1 · ID confirmed</span>
                    <span class="current">2 · Set password</span>
                </div>
                <form method="POST" action="<?= h(appUrl('student/register.php')) ?>" class="form" id="activationForm">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="action" value="activate">
                    <input type="hidden" name="student_id" value="<?= h($student['student_id']) ?>">
                    <input type="hidden" name="confirm_year_level" id="confirmYearLevel" value="0">

                    <fieldset class="official-record">
                        <legend>Official student record</legend>
                        <div class="official-field">
                            <label for="official_name">Full name</label>
                            <input type="text" id="official_name" value="<?= h($student['name']) ?>" readonly aria-readonly="true">
                        </div>
                        <div class="official-field">
                            <label for="official_faculty">Faculty</label>
                            <input type="text" id="official_faculty" value="<?= h($student['department']) ?>" readonly aria-readonly="true">
                        </div>
                        <div class="official-field">
                            <label for="official_program">Program</label>
                            <input type="text" id="official_program" value="<?= h($student['program']) ?>" readonly aria-readonly="true">
                        </div>
                        <div class="official-field">
                            <label for="official_started">School year started</label>
                            <input type="text" id="official_started" value="<?= h($student['school_year_label']) ?>" readonly aria-readonly="true">
                        </div>
                    </fieldset>

                    <div class="form-field">
                        <label for="year_level">Current year level</label>
                        <select id="year_level" name="year_level" required data-original="<?= h($student['year_level']) ?>">
                            <?php foreach ($yearLevelNames as $name): ?>
                                <option value="<?= h($name) ?>" <?= $postedYearLevel === $name ? 'selected' : '' ?>><?= h($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="field-hint">Only your year level can be corrected here. You can update it later from the dashboard when no election is ongoing.</p>
                    </div>

                    <div class="form-field">
                        <label for="password">New password</label>
                        <div class="password-field">
                            <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
                            <button type="button" class="toggle-password-btn" data-target="password" aria-label="Show password" aria-pressed="false">
                                <svg class="icon-eye" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11-7 11-7-4-7-11-7-4-7-11-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="icon-eye-off" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94a10.94 10.94 0 0 1-5.94 2.06C7 20 3 13 3 13a20.3 20.3 0 0 1 5.06-5.94M9.9 4.24A10.4 10.4 0 0 1 12 4c7 0 11 7 11 7a20.3 20.3 0 0 1-2.16 3.19M14.12 14.12a1 1 0 0 1-4.24 4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                            </button>
                        </div>
                        <div class="pw-meter" aria-hidden="true">
                            <div class="pw-meter-bar"><div class="pw-meter-fill" id="pwMeterFill"></div></div>
                            <span class="pw-meter-label" id="pwMeterLabel">Min. 8 characters with letters &amp; numbers</span>
                        </div>
                    </div>

                    <div class="form-field">
                        <label for="confirm_password">Confirm password</label>
                        <div class="password-field">
                            <input type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password">
                            <button type="button" class="toggle-password-btn" data-target="confirm_password" aria-label="Show password" aria-pressed="false">
                                <svg class="icon-eye" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11-7 11-7-4-7-11-7-4-7-11-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="icon-eye-off" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94a10.94 10.94 0 0 1-5.94 2.06C7 20 3 13 3 13a20.3 20.3 0 0 1 5.06-5.94M9.9 4.24A10.4 10.4 0 0 1 12 4c7 0 11 7 11 7a20.3 20.3 0 0 1-2.16 3.19M14.12 14.12a1 1 0 0 1-4.24 4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary">Activate account</button>
                </form>
                <div class="footer-links"><a href="<?= h(appUrl('student/register.php')) ?>">Use a different Student ID</a></div>
            <?php else: ?>
                <form method="POST" action="<?= h(appUrl('student/register.php')) ?>" class="form" id="lookupForm">
                    <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                    <input type="hidden" name="action" value="lookup">
                    <div class="form-field">
                        <label for="student_id">Student ID</label>
                        <input type="text" id="student_id" name="student_id" required autofocus autocomplete="username" inputmode="numeric" pattern="\d{9}" maxlength="9" placeholder="9-digit Student ID" value="<?= h($postedStudentId) ?>">
                        <p class="field-hint">Your ID must already be included in the administrator’s voter roster.</p>
                    </div>
                    <button type="submit" class="btn btn-primary">Find my record</button>
                </form>
                <div class="register-cta">Already activated? <a href="<?= h(appUrl('student/login.php')) ?>">Log in instead</a></div>
            <?php endif; ?>
        </div>
    </section>
</main>
<?php if ($student): ?>
<div class="auth-dialog-backdrop" id="yearLevelConfirm" hidden>
    <div class="auth-dialog" role="alertdialog" aria-modal="true" aria-labelledby="yearLevelConfirmTitle" aria-describedby="yearLevelConfirmMessage">
        <p class="auth-dialog-kicker">Account activation</p>
        <h2 id="yearLevelConfirmTitle">Confirm your year level</h2>
        <p id="yearLevelConfirmMessage">Your school record lists <strong id="yearLevelOriginal"><?= h($student['year_level']) ?></strong>. You selected <strong id="yearLevelSelected"><?= h($postedYearLevel) ?></strong>.</p>
        <p class="auth-dialog-note">Update your year level before activating? You can change it later only when no election is ongoing.</p>
        <div class="auth-dialog-actions">
            <button type="button" class="btn auth-dialog-cancel" data-year-level-choice="cancel">Keep original level</button>
            <button type="button" class="btn btn-primary" data-year-level-choice="confirm">Update &amp; activate</button>
        </div>
    </div>
</div>
<?php endif; ?>
<script>
    document.querySelectorAll('.toggle-password-btn').forEach(function (button) {
        button.addEventListener('click', function () {
            const input = document.getElementById(this.dataset.target);
            if (!input) return;
            const visible = input.type === 'text';
            input.type = visible ? 'password' : 'text';
            this.classList.toggle('is-visible', !visible);
            this.setAttribute('aria-pressed', String(!visible));
            this.setAttribute('aria-label', visible ? 'Show password' : 'Hide password');
        });
    });

    const activationForm = document.getElementById('activationForm');
    const levelSelect = document.getElementById('year_level');
    const levelConfirmation = document.getElementById('confirmYearLevel');
    const yearLevelConfirm = document.getElementById('yearLevelConfirm');
    if (activationForm && levelSelect && levelConfirmation && yearLevelConfirm) {
        const yearLevelOriginal = document.getElementById('yearLevelOriginal');
        const yearLevelSelected = document.getElementById('yearLevelSelected');
        const cancelChoice = yearLevelConfirm.querySelector('[data-year-level-choice="cancel"]');
        const confirmChoice = yearLevelConfirm.querySelector('[data-year-level-choice="confirm"]');
        const dialog = yearLevelConfirm.querySelector('[role="alertdialog"]');
        let confirmedLevel = '';

        function closeYearLevelConfirm() {
            yearLevelConfirm.hidden = true;
            document.body.classList.remove('dialog-open');
            document.removeEventListener('keydown', onYearLevelKeydown);
            levelSelect.focus();
        }

        function onYearLevelKeydown(e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                closeYearLevelConfirm();
                return;
            }
            if (e.key !== 'Tab') return;
            const focusable = [cancelChoice, confirmChoice].filter(button => button && !button.disabled);
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        }

        activationForm.addEventListener('submit', function (event) {
            levelConfirmation.value = '0';
            if (levelSelect.value !== levelSelect.dataset.original && levelSelect.value !== confirmedLevel) {
                event.preventDefault();
                confirmedLevel = '';
                if (yearLevelOriginal) yearLevelOriginal.textContent = levelSelect.dataset.original;
                if (yearLevelSelected) yearLevelSelected.textContent = levelSelect.value;
                yearLevelConfirm.hidden = false;
                document.body.classList.add('dialog-open');
                document.addEventListener('keydown', onYearLevelKeydown);
                cancelChoice.focus();
                return;
            }
            if (levelSelect.value === confirmedLevel) levelConfirmation.value = '1';
        });

        cancelChoice.addEventListener('click', function () {
            confirmedLevel = '';
            levelSelect.value = levelSelect.dataset.original;
            closeYearLevelConfirm();
        });
        confirmChoice.addEventListener('click', function () {
            confirmedLevel = levelSelect.value;
            levelConfirmation.value = '1';
            closeYearLevelConfirm();
            activationForm.requestSubmit();
        });
        yearLevelConfirm.addEventListener('click', function (e) {
            if (e.target === yearLevelConfirm) {
                confirmedLevel = '';
                closeYearLevelConfirm();
            }
        });
        dialog.addEventListener('click', function (e) {
            e.stopPropagation();
        });
    }

    const passwordInput = document.getElementById('password');
    const meterFill = document.getElementById('pwMeterFill');
    const meterLabel = document.getElementById('pwMeterLabel');
    if (passwordInput && meterFill && meterLabel) {
        passwordInput.addEventListener('input', function () {
            const value = this.value;
            let score = 0;
            if (value.length >= 8) score++;
            if (/[A-Za-z]/.test(value) && /\d/.test(value)) score++;
            if (value.length >= 12) score++;
            if (/[^A-Za-z0-9]/.test(value) && value.length >= 8) score++;
            const labels = {1: 'Weak', 2: 'Okay', 3: 'Good', 4: 'Strong'};
            meterFill.style.width = (score * 25) + '%';
            meterFill.className = 'pw-meter-fill pw-' + Math.max(score, 1);
            const valid = value.length >= 8 && /[A-Za-z]/.test(value) && /\d/.test(value);
            meterLabel.textContent = value === '' ? 'Min. 8 characters with letters & numbers' : labels[Math.max(score, 1)] + (valid ? ' — meets requirements' : ' — needs 8+ characters with letters & numbers');
        });
    }
</script>
</body>
</html>
