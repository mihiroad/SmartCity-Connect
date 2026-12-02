<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/config.php';

if (!empty($_SESSION['user_id'])) {
    requireLogin();
    redirectByRole($_SESSION['role']);
}

$error = '';
$_SESSION['login_csrf'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['login_csrf'], $token)) {
        $error = 'Invalid request. Please refresh and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || $password === '' || strlen($password) > 4096) {
        $error = 'Please enter a valid email and password.';
    } else {
        // Persistent limit per email and client IP; do not trust forwarded headers.
        $key = hash('sha256', $email . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO login_attempts (attempt_key) VALUES (?) ON DUPLICATE KEY UPDATE attempt_key = attempt_key');
            $stmt->execute([$key]);
            $stmt = $pdo->prepare('SELECT failed_attempts, UNIX_TIMESTAMP(locked_until) AS locked_until, UNIX_TIMESTAMP(last_attempt) AS last_attempt, UNIX_TIMESTAMP(NOW()) AS now_ts FROM login_attempts WHERE attempt_key = ? FOR UPDATE');
            $stmt->execute([$key]);
            $attempt = $stmt->fetch(PDO::FETCH_ASSOC);
            $now = (int) $attempt['now_ts'];
            if ((int) $attempt['locked_until'] > $now) {
                $minutes = (int) ceil(((int) $attempt['locked_until'] - $now) / 60);
                $error = "Too many failed attempts. Try again in $minutes minute(s).";
                $pdo->commit();
            } else {
                $count = (int) $attempt['failed_attempts'];
                if ($attempt['locked_until'] !== null || $now - (int) $attempt['last_attempt'] >= 900) {
                    $count = 0;
                }
                $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $valid = password_verify($password, $user['password'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
                if ($user && $valid && $user['status'] === 'active' && in_array($user['role'], ['citizen','officer','admin'], true)) {
                    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE attempt_key = ?');
                    $stmt->execute([$key]);
                    $pdo->commit();
                    session_regenerate_id(true);
                    unset($_SESSION['login_csrf']);
                    foreach (['user_id','name','email','role','department_id'] as $field) {
                        $_SESSION[$field] = $user[$field];
                    }
                    redirectByRole($user['role']);
                } else {
                    $count++;
                    $stmt = $pdo->prepare('UPDATE login_attempts SET failed_attempts = ?, last_attempt = NOW(), locked_until = IF(? >= 5, DATE_ADD(NOW(), INTERVAL 15 MINUTE), NULL) WHERE attempt_key = ?');
                    $stmt->execute([$count, $count, $key]);
                    $pdo->commit();
                    $error = $count >= 5 ? 'Too many failed attempts. Try again in 15 minutes.' : 'Invalid email or password, or account unavailable.';
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('Login error: ' . $e->getMessage());
            $error = 'Login temporarily unavailable. Please try again later.';
        }
    }
}
?>


<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Login | SmartCity Connect</title>

    <!-- Common CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-layout.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-navbar.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-footer.css">

    <!-- Login CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/login.css">

    <!-- Font Awesome -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body class="sc-public">

<?php include __DIR__ . '/config/navbar.php'; ?>

<main class="login-page">

    <section class="lg-section">

        <div class="sc-container">

            <!-- Breadcrumb -->

            <div class="lg-breadcrumb">

                <a href="<?= BASE_URL ?>index.php">

                    <i class="fa-solid fa-house"></i>

                    Home

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>Login</span>

            </div>

            <div class="lg-container">

                <!-- ========================================
                     LEFT SIDE - BRAND INFORMATION
                ========================================= -->

                <div class="lg-brand-panel">

                    <div class="lg-decoration lg-circle-one"></div>

                    <div class="lg-decoration lg-circle-two"></div>

                    <div class="lg-brand-content">

                        <div class="lg-brand">

                            <div class="lg-brand-icon">

                                <i class="fa-solid fa-city"></i>

                            </div>

                            <div>

                                <h3>SmartCity Connect</h3>

                                <small>CITIZEN REPORTING PORTAL</small>

                            </div>

                        </div>

                        <span class="lg-brand-label">

                            <i class="fa-solid fa-leaf"></i>

                            TOGETHER FOR A BETTER CITY

                        </span>

                        <h1>

                            Smarter Cities.

                            <span>Better Living.</span>

                        </h1>

                        <p class="lg-brand-description">

                            Connect with your community,
                            report civic problems and
                            contribute towards a cleaner,
                            safer and smarter city.

                        </p>

                        <div class="lg-feature-list">

                            <div class="lg-feature">

                                <div class="lg-feature-icon">

                                    <i class="fa-solid fa-file-circle-plus"></i>

                                </div>

                                <div>

                                    <h4>Report Civic Problems</h4>

                                    <p>Submit local issues easily.</p>

                                </div>

                            </div>

                            <div class="lg-feature">

                                <div class="lg-feature-icon">

                                    <i class="fa-solid fa-magnifying-glass"></i>

                                </div>

                                <div>

                                    <h4>Track Complaint Progress</h4>

                                    <p>Stay informed at every stage.</p>

                                </div>

                            </div>

                            <div class="lg-feature">

                                <div class="lg-feature-icon">

                                    <i class="fa-solid fa-bell"></i>

                                </div>

                                <div>

                                    <h4>Stay Updated</h4>

                                    <p>Receive important notifications.</p>

                                </div>

                            </div>

                            <div class="lg-feature">

                                <div class="lg-feature-icon">

                                    <i class="fa-solid fa-shield-halved"></i>

                                </div>

                                <div>

                                    <h4>Role-Based Access</h4>

                                    <p>Dedicated dashboards for every role.</p>

                                </div>

                            </div>

                        </div>

                        <!-- City Illustration -->

                        <div class="lg-city-illustration"
                             aria-hidden="true">

                            <i class="fa-solid fa-tree"></i>

                            <i class="fa-solid fa-building"></i>

                            <i class="fa-solid fa-building-columns"></i>

                            <i class="fa-solid fa-city"></i>

                            <i class="fa-solid fa-building"></i>

                            <i class="fa-solid fa-tree"></i>

                        </div>

                        <div class="lg-brand-footer">

                            <i class="fa-solid fa-hand-holding-heart"></i>

                            Your City. Your Responsibility.

                        </div>

                    </div>

                </div>

                <!-- ========================================
                     RIGHT SIDE - LOGIN FORM
                ========================================= -->

                <div class="lg-form-panel">

                    <div class="lg-form-content">

                        <div class="lg-login-icon">

                            <i class="fa-solid fa-right-to-bracket"></i>

                        </div>

                        <span class="lg-form-label">

                            ACCOUNT LOGIN

                        </span>

                        <h2>Welcome Back!</h2>

                        <p class="lg-form-description">

                            Sign in to your SmartCity Connect
                            account to continue.

                        </p>

                        <!-- Login Error -->

                        <?php if ($error !== ''): ?>

                            <div class="lg-error"
                                 role="alert">

                                <i class="fa-solid fa-circle-exclamation"></i>

                                <div>

                                    <strong>Unable to Sign In</strong>

                                    <p>

                                        <?= htmlspecialchars(
                                            $error,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>

                                    </p>

                                </div>

                            </div>

                        <?php endif; ?>

                        <!-- Login Form -->

                        <form method="POST"
                              action="<?= BASE_URL ?>login.php"
                              id="lgLoginForm">

                            <!-- CSRF Token -->

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= htmlspecialchars(
                                    $_SESSION['login_csrf'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>">

                            <!-- Email Address -->

                            <div class="lg-form-group">

                                <label for="lgEmail">

                                    Email Address

                                    <span>*</span>

                                </label>

                                <div class="lg-input-wrapper">

                                    <i class="fa-regular fa-envelope lg-input-icon"></i>

                                    <input
                                        type="email"
                                        id="lgEmail"
                                        name="email"
                                        placeholder="Enter your email address"
                                        value="<?= htmlspecialchars(
                                            $email ?? '',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                        maxlength="254"
                                        autocomplete="username"
                                        required>

                                </div>

                            </div>

                            <!-- Password -->

                            <div class="lg-form-group">

                                <label for="lgPassword">

                                    Password

                                    <span>*</span>

                                </label>

                                <div class="lg-input-wrapper">

                                    <i class="fa-solid fa-lock lg-input-icon"></i>

                                    <input
                                        type="password"
                                        id="lgPassword"
                                        name="password"
                                        placeholder="Enter your password"
                                        autocomplete="current-password"
                                        required>

                                    <button
                                        type="button"
                                        class="lg-password-toggle"
                                        id="lgPasswordToggle"
                                        aria-label="Show password"
                                        aria-controls="lgPassword"
                                        aria-pressed="false">

                                        <i class="fa-regular fa-eye"></i>

                                    </button>

                                </div>

                                <!-- Caps Lock Warning -->

                                <div class="lg-caps-warning"
                                     id="lgCapsWarning"
                                     hidden>

                                    <i class="fa-solid fa-triangle-exclamation"></i>

                                    Caps Lock is enabled.

                                </div>

                            </div>

                            <!-- Login Button -->

                            <button
                                type="submit"
                                class="lg-submit-btn"
                                id="lgSubmitButton">

                                <i class="fa-solid fa-right-to-bracket"></i>

                                <span>Sign In</span>

                                <i class="fa-solid fa-arrow-right lg-submit-arrow"></i>

                            </button>

                        </form>

                        <!-- Registration Link -->

                        <div class="lg-register-link">

                            Don't have an account?

                            <a href="<?= BASE_URL ?>register.php">

                                Register Now

                            </a>

                        </div>

                        <!-- Divider -->

                        <div class="lg-divider">

                            <span></span>

                            <small>UNIFIED ACCOUNT ACCESS</small>

                            <span></span>

                        </div>

                        <!-- User Roles -->

                        <div class="lg-role-grid">

                            <div class="lg-role-card">

                                <div class="lg-role-icon citizen">

                                    <i class="fa-solid fa-users"></i>

                                </div>

                                <strong>Citizen</strong>

                            </div>

                            <div class="lg-role-card">

                                <div class="lg-role-icon officer">

                                    <i class="fa-solid fa-user-gear"></i>

                                </div>

                                <strong>Officer</strong>

                            </div>

                            <div class="lg-role-card">

                                <div class="lg-role-icon admin">

                                    <i class="fa-solid fa-user-shield"></i>

                                </div>

                                <strong>Admin</strong>

                            </div>

                        </div>

                        <div class="lg-role-note">

                            <i class="fa-solid fa-circle-info"></i>

                            You will be automatically redirected
                            to your assigned dashboard after login.

                        </div>

                        <!-- Help Link -->

                        <div class="lg-help">

                            <i class="fa-solid fa-headset"></i>

                            Need assistance?

                            <a href="<?= BASE_URL ?>contact.php">

                                Contact Support

                            </a>

                        </div>

                    </div>

                </div>

            </div>

            <div class="lg-bottom-note">

                <i class="fa-solid fa-shield-halved"></i>

                SmartCity Connect — Citizen Problem Reporting System

            </div>

        </div>

    </section>

</main>

<!-- Common Footer -->

<?php include __DIR__ . '/config/footer.php'; ?>

<!-- Common JavaScript -->

<script src="<?= BASE_URL ?>assets/js/public-navbar.js"></script>

<script src="<?= BASE_URL ?>assets/js/public-footer.js"></script>

<script src="<?= BASE_URL ?>assets/js/public-layout.js"></script>

<!-- Login JavaScript -->

<script src="<?= BASE_URL ?>assets/js/login.js"></script>

</body>

</html>
