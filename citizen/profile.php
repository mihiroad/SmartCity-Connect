<?php
require_once __DIR__ . "/../includes/auth.php";
requireRole("citizen");

$user_id = $_SESSION['user_id'];

$success = "";
$error = "";
if (empty($_SESSION['profile_csrf'])) {
    $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['profile_csrf'], $token)) {
        http_response_code(403);
        exit('Invalid security token. Reload the profile page.');
    }
}
function profileInput($key) {
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}


// Fetch citizen details
$stmt = $pdo->prepare(
    "SELECT * FROM users WHERE user_id = ? AND role = 'citizen'"
);

$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    die("Citizen account not found.");
}

if ($user['status'] !== 'active') {
    session_destroy();
    header("Location: ../login.php");
    exit();
}

try {
// Update profile
if (isset($_POST['update_profile'])) {

    $name = trim(profileInput('name'));
    $email = trim(profileInput('email'));
    $mobile = trim(profileInput('mobile'));

    if ($name === "" || $email === "" || $mobile === "") {
        $error = "All fields are required.";
    }
    elseif (mb_strlen($name) > 100 || mb_strlen($email) > 150) {
        $error = "Name or email is too long.";
    }
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Enter a valid email address.";
    }
    elseif (!preg_match('/^[0-9]{10,15}$/', $mobile)) {
        $error = "Enter a valid mobile number.";
    }
    else {

        // Check duplicate email
        $check = $pdo->prepare(
            "SELECT user_id FROM users
             WHERE email = ? AND user_id != ?"
        );

        $check->execute([$email, $user_id]);

        if ($check->fetch()) {

            $error = "Email address already exists.";

        } else {

            $stmt = $pdo->prepare(
                "UPDATE users
                 SET name = ?, email = ?, mobile = ?
                 WHERE user_id = ? AND role = 'citizen'"
            );

            if ($stmt->execute([$name, $email, $mobile, $user_id])) {

                $success = "Profile updated successfully!";

                $user['name'] = $name;
                $user['email'] = $email;
                $user['mobile'] = $mobile;
                $_SESSION['name'] = $name;
                $_SESSION['email'] = $email;

            } else {
                $error = "Unable to update profile.";
            }
        }
    }
}

// Change password
elseif (isset($_POST['change_password'])) {

    $current_password = profileInput('current_password');
    $new_password = profileInput('new_password');
    $confirm_password = profileInput('confirm_password');

    if (
        $current_password === "" ||
        $new_password === "" ||
        $confirm_password === ""
    ) {

        $error = "All password fields are required.";

    }
    elseif (!password_verify($current_password, $user['password'])) {

        $error = "Current password is incorrect.";

    }
    elseif (strlen($new_password) < 8) {

        $error = "Password must contain at least 8 characters.";

    }
    elseif (strlen($new_password) > 72 || strpos($new_password, "\0") !== false) {
        $error = "Password must be at most 72 bytes and contain no null characters.";
    }
    elseif ($new_password !== $confirm_password) {

        $error = "New passwords do not match.";

    }
    else {

        $hashed_password = password_hash(
            $new_password,
            PASSWORD_DEFAULT
        );

        $stmt = $pdo->prepare(
            "UPDATE users
             SET password = ?
             WHERE user_id = ? AND role = 'citizen'"
        );

        if ($stmt->execute([$hashed_password, $user_id])) {

            $success = "Password changed successfully!";
            $user['password'] = $hashed_password;
            session_regenerate_id(true);
            $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));

        } else {

            $error = "Unable to change password.";

        }
    }
}

} catch (PDOException $ex) {
    error_log("Citizen profile: " . $ex->getMessage());
    $error = "Unable to save changes. Please try again.";
}

// Escape output
function e($value) {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

// ========================================
// CITIZEN COMPLAINT STATISTICS
// ========================================

$totalComplaints = 0;
$activeComplaints = 0;
$resolvedComplaints = 0;
$rejectedComplaints = 0;

try {

    $statsStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,

            COALESCE(SUM(
                CASE WHEN status IN (
                    'pending',
                    'verified',
                    'assigned',
                    'in_progress',
                    'reopened'
                )
                THEN 1 ELSE 0 END
            ), 0) AS active,

            COALESCE(SUM(
                CASE WHEN status IN (
                    'resolved',
                    'closed'
                )
                THEN 1 ELSE 0 END
            ), 0) AS resolved,

            COALESCE(SUM(
                CASE WHEN status = 'rejected'
                THEN 1 ELSE 0 END
            ), 0) AS rejected

        FROM complaints

        WHERE user_id = ?
    ");

    $statsStmt->execute([$user_id]);

    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    $totalComplaints = (int) $stats['total'];

    $activeComplaints = (int) $stats['active'];

    $resolvedComplaints = (int) $stats['resolved'];

    $rejectedComplaints = (int) $stats['rejected'];

} catch (PDOException $ex) {

    error_log(
        'Profile Statistics Error: ' . $ex->getMessage()
    );
}

// Profile Initial

$profileInitial = mb_strtoupper(
    mb_substr($user['name'], 0, 1)
);

// Joining Date

$joiningDate = !empty($user['created_at'])
    ? date('d M Y', strtotime($user['created_at']))
    : 'Not available';

// Resolution Percentage

$resolutionRate = $totalComplaints > 0
    ? round(($resolvedComplaints / $totalComplaints) * 100)
    : 0;
?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Profile | SmartCity Connect</title>

    <!-- Common Citizen CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/citizen-layout.css">

    <!-- Profile CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/citizen-profile.css">

    <!-- Font Awesome -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body class="citizen-body">

<div class="citizen-layout">

    <!-- Common Sidebar -->

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="citizen-main">

        <!-- Common Header -->

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="citizen-content">

            <!-- Breadcrumb -->

            <div class="cp-breadcrumb">

                <a href="<?= BASE_URL ?>citizen/dashboard.php">

                    <i class="fa-solid fa-house"></i>

                    Dashboard

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>My Profile</span>

            </div>

            <!-- Page Heading -->

            <div class="cp-heading">

                <h2>My Profile</h2>

                <p>
                    Manage your personal information
                    and account preferences.
                </p>

            </div>

            <!-- Success Message -->

            <?php if (!empty($success)): ?>

                <div class="cp-alert cp-success"
                     role="status">

                    <i class="fa-solid fa-circle-check"></i>

                    <?= e($success) ?>

                </div>

            <?php endif; ?>

            <!-- Error Message -->

            <?php if (!empty($error)): ?>

                <div class="cp-alert cp-error"
                     role="alert">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= e($error) ?>

                </div>

            <?php endif; ?>

            <!-- ========================================
                 PROFILE BANNER
            ========================================= -->

            <div class="cp-profile-card">

                <div class="cp-cover">

                    <div class="cp-cover-decoration"></div>

                    <div class="cp-cover-content">

                        <i class="fa-solid fa-city"></i>

                        <span>SmartCity Connect</span>

                    </div>

                </div>

                <div class="cp-profile-body">

                    <div class="cp-avatar">

                        <?= e($profileInitial) ?>

                    </div>

                    <div class="cp-profile-info">

                        <h2><?= e($user['name']) ?></h2>

                        <p>

                            <i class="fa-regular fa-envelope"></i>

                            <?= e($user['email']) ?>

                        </p>

                        <div class="cp-profile-badges">

                            <span class="cp-role-badge">

                                <i class="fa-solid fa-user"></i>

                                Citizen

                            </span>

                            <span class="cp-active-badge">

                                <i class="fa-solid fa-circle"></i>

                                Active Account

                            </span>

                        </div>

                    </div>

                    <div class="cp-member-since">

                        <div class="cp-member-icon">

                            <i class="fa-regular fa-calendar-check"></i>

                        </div>

                        <div>

                            <span>Member Since</span>

                            <strong><?= e($joiningDate) ?></strong>

                        </div>

                    </div>

                </div>

            </div>

            <!-- ========================================
                 COMPLAINT STATISTICS
            ========================================= -->

            <div class="cp-stats-grid">

                <div class="cp-stat-card">

                    <div class="cp-stat-icon green">

                        <i class="fa-solid fa-clipboard-list"></i>

                    </div>

                    <div>

                        <p>Total Complaints</p>

                        <h3><?= $totalComplaints ?></h3>

                        <small>All reported problems</small>

                    </div>

                </div>

                <div class="cp-stat-card">

                    <div class="cp-stat-icon orange">

                        <i class="fa-solid fa-hourglass-half"></i>

                    </div>

                    <div>

                        <p>Active Complaints</p>

                        <h3><?= $activeComplaints ?></h3>

                        <small>Awaiting resolution</small>

                    </div>

                </div>

                <div class="cp-stat-card">

                    <div class="cp-stat-icon blue">

                        <i class="fa-solid fa-circle-check"></i>

                    </div>

                    <div>

                        <p>Resolved Complaints</p>

                        <h3><?= $resolvedComplaints ?></h3>

                        <small>Successfully completed</small>

                    </div>

                </div>

                <div class="cp-stat-card">

                    <div class="cp-stat-icon red">

                        <i class="fa-solid fa-circle-xmark"></i>

                    </div>

                    <div>

                        <p>Rejected Complaints</p>

                        <h3><?= $rejectedComplaints ?></h3>

                        <small>Rejected reports</small>

                    </div>

                </div>

            </div>

            <!-- ========================================
                 MAIN PROFILE GRID
            ========================================= -->

            <div class="cp-main-grid">

                <!-- LEFT COLUMN -->

                <div class="cp-left-column">

                    <!-- Personal Information -->

                    <div class="cp-card">

                        <div class="cp-card-header">

                            <div class="cp-card-icon">

                                <i class="fa-regular fa-user"></i>

                            </div>

                            <div>

                                <h3>Personal Information</h3>

                                <p>
                                    Update your personal and contact details.
                                </p>

                            </div>

                        </div>

                        <div class="cp-card-body">

                            <form method="POST"
                                  class="cp-form">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= e($_SESSION['profile_csrf']) ?>">

                                <!-- Full Name -->

                                <div class="cp-form-group">

                                    <label for="cpName">

                                        Full Name

                                        <span>*</span>

                                    </label>

                                    <div class="cp-input-wrapper">

                                        <i class="fa-regular fa-user"></i>

                                        <input type="text"
                                               id="cpName"
                                               name="name"
                                               value="<?= e($user['name']) ?>"
                                               placeholder="Enter full name"
                                               maxlength="100"
                                               autocomplete="name"
                                               required>

                                    </div>

                                </div>

                                <!-- Email -->

                                <div class="cp-form-group">

                                    <label for="cpEmail">

                                        Email Address

                                        <span>*</span>

                                    </label>

                                    <div class="cp-input-wrapper">

                                        <i class="fa-regular fa-envelope"></i>

                                        <input type="email"
                                               id="cpEmail"
                                               name="email"
                                               value="<?= e($user['email']) ?>"
                                               placeholder="Enter email address"
                                               maxlength="150"
                                               autocomplete="email"
                                               required>

                                    </div>

                                </div>

                                <!-- Mobile -->

                                <div class="cp-form-group">

                                    <label for="cpMobile">

                                        Mobile Number

                                        <span>*</span>

                                    </label>

                                    <div class="cp-input-wrapper">

                                        <i class="fa-solid fa-phone"></i>

                                        <input type="tel"
                                               id="cpMobile"
                                               name="mobile"
                                               value="<?= e($user['mobile']) ?>"
                                               placeholder="Enter mobile number"
                                               minlength="10"
                                               maxlength="15"
                                               pattern="[0-9]{10,15}"
                                               inputmode="numeric"
                                               autocomplete="tel"
                                               required>

                                    </div>

                                </div>

                                <!-- Account Role -->

                                <div class="cp-form-group">

                                    <label for="cpRole">

                                        Account Role

                                    </label>

                                    <div class="cp-input-wrapper cp-readonly">

                                        <i class="fa-solid fa-user-tag"></i>

                                        <input type="text"
                                               id="cpRole"
                                               value="Citizen"
                                               readonly>

                                        <i class="fa-solid fa-lock cp-lock-icon"></i>

                                    </div>

                                    <small class="cp-field-help">

                                        Your account role cannot be changed.

                                    </small>

                                </div>

                                <div class="cp-form-actions">

                                    <button type="submit"
                                            name="update_profile"
                                            class="cp-primary-btn">

                                        <i class="fa-solid fa-floppy-disk"></i>

                                        Save Changes

                                    </button>

                                </div>

                            </form>

                        </div>

                    </div>

                    <!-- ========================================
                         CHANGE PASSWORD
                    ========================================= -->

                    <div class="cp-card">

                        <div class="cp-card-header">

                            <div class="cp-card-icon">

                                <i class="fa-solid fa-lock"></i>

                            </div>

                            <div>

                                <h3>Change Password</h3>

                                <p>
                                    Update your account password.
                                </p>

                            </div>

                        </div>

                        <div class="cp-card-body">

                            <form method="POST"
                                  class="cp-form"
                                  id="cpPasswordForm">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= e($_SESSION['profile_csrf']) ?>">

                                <!-- Current Password -->

                                <div class="cp-form-group">

                                    <label for="currentPassword">

                                        Current Password

                                        <span>*</span>

                                    </label>

                                    <div class="cp-input-wrapper">

                                        <i class="fa-solid fa-lock"></i>

                                        <input type="password"
                                               id="currentPassword"
                                               name="current_password"
                                               placeholder="Enter current password"
                                               autocomplete="current-password"
                                               required>

                                        <button type="button"
                                                class="cp-password-toggle"
                                                data-target="currentPassword"
                                                aria-label="Show password"
                                                aria-pressed="false">

                                            <i class="fa-regular fa-eye"></i>

                                        </button>

                                    </div>

                                </div>

                                <!-- New Password -->

                                <div class="cp-form-group">

                                    <label for="newPassword">

                                        New Password

                                        <span>*</span>

                                    </label>

                                    <div class="cp-input-wrapper">

                                        <i class="fa-solid fa-key"></i>

                                        <input type="password"
                                               id="newPassword"
                                               name="new_password"
                                               placeholder="Enter new password"
                                               minlength="8"
                                               maxlength="72"
                                               autocomplete="new-password"
                                               required>

                                        <button type="button"
                                                class="cp-password-toggle"
                                                data-target="newPassword"
                                                aria-label="Show password"
                                                aria-pressed="false">

                                            <i class="fa-regular fa-eye"></i>

                                        </button>

                                    </div>

                                    <small class="cp-field-help">

                                        Minimum 8 characters required.

                                    </small>

                                </div>

                                <!-- Confirm Password -->

                                <div class="cp-form-group">

                                    <label for="confirmPassword">

                                        Confirm New Password

                                        <span>*</span>

                                    </label>

                                    <div class="cp-input-wrapper">

                                        <i class="fa-solid fa-shield-halved"></i>

                                        <input type="password"
                                               id="confirmPassword"
                                               name="confirm_password"
                                               placeholder="Confirm new password"
                                               minlength="8"
                                               maxlength="72"
                                               autocomplete="new-password"
                                               required>

                                        <button type="button"
                                                class="cp-password-toggle"
                                                data-target="confirmPassword"
                                                aria-label="Show password"
                                                aria-pressed="false">

                                            <i class="fa-regular fa-eye"></i>

                                        </button>

                                    </div>

                                    <small id="cpPasswordMatch"
                                           class="cp-password-match"
                                           aria-live="polite"></small>

                                </div>

                                <div class="cp-password-note">

                                    <i class="fa-solid fa-circle-info"></i>

                                    <p>
                                        Choose a strong and unique password
                                        that you do not use for other accounts.
                                    </p>

                                </div>

                                <div class="cp-form-actions">

                                    <button type="submit"
                                            name="change_password"
                                            class="cp-primary-btn">

                                        <i class="fa-solid fa-key"></i>

                                        Update Password

                                    </button>

                                </div>

                            </form>

                        </div>

                    </div>

                </div>

                <!-- ========================================
                     RIGHT COLUMN
                ========================================= -->

                <aside class="cp-right-column">

                    <!-- Account Overview -->

                    <div class="cp-card">

                        <div class="cp-card-header">

                            <div class="cp-card-icon">

                                <i class="fa-solid fa-id-card"></i>

                            </div>

                            <div>

                                <h3>Account Overview</h3>

                                <p>Your account details</p>

                            </div>

                        </div>

                        <div class="cp-card-body">

                            <div class="cp-overview-item">

                                <div class="cp-overview-icon">

                                    <i class="fa-solid fa-hashtag"></i>

                                </div>

                                <div>

                                    <span>Citizen ID</span>

                                    <strong>

                                        #CT<?= str_pad(
                                            (string) $user_id,
                                            5,
                                            '0',
                                            STR_PAD_LEFT
                                        ) ?>

                                    </strong>

                                </div>

                            </div>

                            <div class="cp-overview-item">

                                <div class="cp-overview-icon">

                                    <i class="fa-regular fa-user"></i>

                                </div>

                                <div>

                                    <span>Account Type</span>

                                    <strong>Citizen</strong>

                                </div>

                            </div>

                            <div class="cp-overview-item">

                                <div class="cp-overview-icon">

                                    <i class="fa-solid fa-circle-check"></i>

                                </div>

                                <div>

                                    <span>Account Status</span>

                                    <strong class="cp-status-text">

                                        Active

                                    </strong>

                                </div>

                            </div>

                            <div class="cp-overview-item">

                                <div class="cp-overview-icon">

                                    <i class="fa-regular fa-calendar"></i>

                                </div>

                                <div>

                                    <span>Registration Date</span>

                                    <strong><?= e($joiningDate) ?></strong>

                                </div>

                            </div>

                        </div>

                    </div>

                    <!-- ========================================
                         RESOLUTION OVERVIEW
                    ========================================= -->

                    <div class="cp-card">

                        <div class="cp-card-header">

                            <div class="cp-card-icon">

                                <i class="fa-solid fa-chart-pie"></i>

                            </div>

                            <div>

                                <h3>Complaint Overview</h3>

                                <p>Your reporting activity</p>

                            </div>

                        </div>

                        <div class="cp-card-body">

                            <div class="cp-resolution">

                                <div class="cp-progress-circle"
                                     style="--progress: <?= (int) $resolutionRate ?>%;">

                                    <div class="cp-progress-inner">

                                        <strong>

                                            <?= $resolutionRate ?>%

                                        </strong>

                                        <span>Resolved</span>

                                    </div>

                                </div>

                                <h4>Resolution Rate</h4>

                                <p>

                                    <?= $resolvedComplaints ?> of

                                    <?= $totalComplaints ?>

                                    complaints resolved.

                                </p>

                            </div>

                            <div class="cp-chart-legend">

                                <div>

                                    <span>

                                        <i class="cp-dot green"></i>

                                        Resolved

                                    </span>

                                    <strong>

                                        <?= $resolvedComplaints ?>

                                    </strong>

                                </div>

                                <div>

                                    <span>

                                        <i class="cp-dot orange"></i>

                                        Active

                                    </span>

                                    <strong>

                                        <?= $activeComplaints ?>

                                    </strong>

                                </div>

                                <div>

                                    <span>

                                        <i class="cp-dot red"></i>

                                        Rejected

                                    </span>

                                    <strong>

                                        <?= $rejectedComplaints ?>

                                    </strong>

                                </div>

                            </div>

                            <a href="<?= BASE_URL ?>citizen/my-complaints.php"
                               class="cp-outline-btn">

                                View My Complaints

                                <i class="fa-solid fa-arrow-right"></i>

                            </a>

                        </div>

                    </div>

                    <!-- Quick Actions -->

                    <div class="cp-card">

                        <div class="cp-card-header">

                            <div class="cp-card-icon">

                                <i class="fa-solid fa-bolt"></i>

                            </div>

                            <div>

                                <h3>Quick Actions</h3>

                                <p>Access important services</p>

                            </div>

                        </div>

                        <div class="cp-card-body cp-quick-actions">

                            <a href="<?= BASE_URL ?>citizen/report-complaint.php">

                                <i class="fa-solid fa-circle-plus"></i>

                                <span>Report a Problem</span>

                                <i class="fa-solid fa-chevron-right"></i>

                            </a>

                            <a href="<?= BASE_URL ?>citizen/track-complaint.php">

                                <i class="fa-solid fa-location-crosshairs"></i>

                                <span>Track Complaint</span>

                                <i class="fa-solid fa-chevron-right"></i>

                            </a>

                            <a href="<?= BASE_URL ?>notifications.php">

                                <i class="fa-regular fa-bell"></i>

                                <span>Notifications</span>

                                <i class="fa-solid fa-chevron-right"></i>

                            </a>

                            <a href="<?= BASE_URL ?>contact.php">

                                <i class="fa-solid fa-headset"></i>

                                <span>Contact Support</span>

                                <i class="fa-solid fa-chevron-right"></i>

                            </a>

                        </div>

                    </div>

                    <!-- Help Card -->

                    <div class="cp-help-card">

                        <i class="fa-solid fa-headset"></i>

                        <h3>Need Assistance?</h3>

                        <p>
                            Our support team is here to help
                            you with your account and complaints.
                        </p>

                        <a href="<?= BASE_URL ?>contact.php">

                            Contact Support

                            <i class="fa-solid fa-arrow-right"></i>

                        </a>

                    </div>

                </aside>

            </div>

            <footer class="cp-footer">

                &copy; <?= date('Y') ?> SmartCity Connect.
                All rights reserved.

            </footer>

        </section>

    </main>

</div>

<!-- Common Layout JavaScript -->

<script src="<?= BASE_URL ?>assets/js/citizen-layout.js"></script>

<script>

    // ========================================
    // SHOW / HIDE PASSWORD
    // ========================================

    document.querySelectorAll('.cp-password-toggle')
        .forEach(function (button) {

            button.addEventListener('click', function () {

                const input = document.getElementById(
                    button.dataset.target
                );

                const icon = button.querySelector('i');

                if (!input) {
                    return;
                }

                const showPassword =
                    input.type === 'password';

                input.type = showPassword
                    ? 'text'
                    : 'password';

                icon.classList.toggle(
                    'fa-eye',
                    !showPassword
                );

                icon.classList.toggle(
                    'fa-eye-slash',
                    showPassword
                );

                button.setAttribute(
                    'aria-label',
                    showPassword
                        ? 'Hide password'
                        : 'Show password'
                );

                button.setAttribute(
                    'aria-pressed',
                    String(showPassword)
                );

            });

        });

    // ========================================
    // PASSWORD MATCH VALIDATION
    // ========================================

    const newPassword = document.getElementById(
        'newPassword'
    );

    const confirmPassword = document.getElementById(
        'confirmPassword'
    );

    const passwordMatch = document.getElementById(
        'cpPasswordMatch'
    );

    function checkPasswordMatch() {

        if (confirmPassword.value === '') {

            passwordMatch.textContent = '';

            confirmPassword.setCustomValidity('');

            return;
        }

        if (newPassword.value === confirmPassword.value) {

            passwordMatch.textContent =
                'Passwords match.';

            passwordMatch.className =
                'cp-password-match matched';

            confirmPassword.setCustomValidity('');

        } else {

            passwordMatch.textContent =
                'Passwords do not match.';

            passwordMatch.className =
                'cp-password-match unmatched';

            confirmPassword.setCustomValidity(
                'Passwords do not match.'
            );
        }
    }

    newPassword.addEventListener(
        'input',
        checkPasswordMatch
    );

    confirmPassword.addEventListener(
        'input',
        checkPasswordMatch
    );

</script>

</body>

</html>