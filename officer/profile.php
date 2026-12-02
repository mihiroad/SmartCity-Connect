
<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('officer');

$officerId = (int) $_SESSION['user_id'];

function opE($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

if (empty($_SESSION['officer_profile_csrf'])) {
    $_SESSION['officer_profile_csrf'] = bin2hex(random_bytes(32));
}

$success = $_SESSION['officer_profile_success'] ?? '';
$error = $_SESSION['officer_profile_error'] ?? '';

unset(
    $_SESSION['officer_profile_success'],
    $_SESSION['officer_profile_error']
);

function opRedirect()
{
    header('Location: ' . BASE_URL . 'officer/profile.php');
    exit;
}

// Fetch officer profile
function getOfficerProfile($pdo, $officerId)
{
    $stmt = $pdo->prepare("
        SELECT
            u.user_id,
            u.name,
            u.email,
            u.mobile,
            u.password,
            u.role,
            u.status,
            u.department_id,
            u.created_at,
            d.department_name

        FROM users u

        LEFT JOIN departments d
            ON u.department_id = d.department_id

        WHERE u.user_id = :user_id
          AND u.role = 'officer'
          AND u.status = 'active'

        LIMIT 1
    ");

    $stmt->execute([
        ':user_id' => $officerId
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}
try {

    $officer = getOfficerProfile($pdo, $officerId);

    if (!$officer) {
        http_response_code(403);
        exit('Officer account unavailable.');
    }

} catch (PDOException $e) {

    error_log('Officer Profile: ' . $e->getMessage());

    http_response_code(500);
    exit('Unable to load profile.');
}

// Handle profile updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['officer_profile_csrf'], $token)
    ) {
        $_SESSION['officer_profile_error'] =
            'Invalid security token.';

        opRedirect();
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {

        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $mobile = trim((string)($_POST['mobile'] ?? ''));

        if (strlen($name) < 3 || strlen($name) > 100) {

            $_SESSION['officer_profile_error'] =
                'Name must contain 3 to 100 characters.';

            opRedirect();
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $_SESSION['officer_profile_error'] =
                'Please enter a valid email address.';

            opRedirect();
        }

        if (!preg_match('/^[6-9][0-9]{9}$/', $mobile)) {

            $_SESSION['officer_profile_error'] =
                'Enter a valid 10-digit mobile number.';

            opRedirect();
        }

        try {

            // Check duplicate email
            $checkStmt = $pdo->prepare("
                SELECT user_id
                FROM users
                WHERE email = :email
                  AND user_id != :user_id
                LIMIT 1
            ");

            $checkStmt->execute([
                ':email' => $email,
                ':user_id' => $officerId
            ]);

            if ($checkStmt->fetch()) {

                $_SESSION['officer_profile_error'] =
                    'This email address is already registered.';

                opRedirect();
            }

            // Update profile
            $updateStmt = $pdo->prepare("
                UPDATE users
                SET
                    name = :name,
                    email = :email,
                    mobile = :mobile
                WHERE user_id = :user_id
                  AND role = 'officer'
                  AND status = 'active'
            ");

            $updateStmt->execute([
                ':name' => $name,
                ':email' => $email,
                ':mobile' => $mobile,
                ':user_id' => $officerId
            ]);

            $_SESSION['name'] = $name;
            $_SESSION['email'] = $email;

            $_SESSION['officer_profile_success'] =
                'Profile updated successfully.';

        } catch (PDOException $e) {

            error_log('Officer Profile Update: ' . $e->getMessage());

            $_SESSION['officer_profile_error'] =
                'Unable to update profile.';
        }

        opRedirect();
    }

    if ($action === 'change_password') {

        $currentPassword =
            (string)($_POST['current_password'] ?? '');

        $newPassword =
            (string)($_POST['new_password'] ?? '');

        $confirmPassword =
            (string)($_POST['confirm_password'] ?? '');

        if (!password_verify(
            $currentPassword,
            $officer['password']
        )) {

            $_SESSION['officer_profile_error'] =
                'Current password is incorrect.';

            opRedirect();
        }

        if (strlen($newPassword) < 8) {

            $_SESSION['officer_profile_error'] =
                'New password must contain at least 8 characters.';

            opRedirect();
        }

        if ($newPassword !== $confirmPassword) {

            $_SESSION['officer_profile_error'] =
                'New password and confirm password do not match.';

            opRedirect();
        }

        if (password_verify(
            $newPassword,
            $officer['password']
        )) {

            $_SESSION['officer_profile_error'] =
                'New password must be different from current password.';

            opRedirect();
        }

        try {

            $hashedPassword = password_hash(
                $newPassword,
                PASSWORD_DEFAULT
            );

            $updateStmt = $pdo->prepare("
                UPDATE users
                SET password = :password
                WHERE user_id = :user_id
                  AND role = 'officer'
                  AND status = 'active'
            ");

            $updateStmt->execute([
                ':password' => $hashedPassword,
                ':user_id' => $officerId
            ]);

            session_regenerate_id(true);

            $_SESSION['officer_profile_success'] =
                'Password changed successfully.';

        } catch (PDOException $e) {

            error_log('Officer Password Update: ' . $e->getMessage());

            $_SESSION['officer_profile_error'] =
                'Unable to change password.';
        }

        opRedirect();
    }

    $_SESSION['officer_profile_error'] = 'Invalid action.';
    opRedirect();
}

// Profile statistics
$totalAssigned = 0;
$totalResolved = 0;

try {

    $statsStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_assigned,

            COALESCE(SUM(
                CASE WHEN status = 'resolved'
                THEN 1 ELSE 0 END
            ), 0) AS total_resolved

        FROM complaints
        WHERE assigned_officer_id = :officer_id
    ");

    $statsStmt->execute([
        ':officer_id' => $officerId
    ]);

    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    $totalAssigned = (int)($stats['total_assigned'] ?? 0);
    $totalResolved = (int)($stats['total_resolved'] ?? 0);

} catch (PDOException $e) {
    error_log('Officer Profile Stats: ' . $e->getMessage());
}

$officerName = $officer['name'];
$initial = strtoupper(substr($officerName, 0, 1));


// ========================================
// OFFICER PROFILE STATISTICS
// ========================================

$opStats = [
    'total' => 0,
    'pending' => 0,
    'in_progress' => 0,
    'resolved' => 0
];

$opStatsError = '';

try {

    $opStatsStmt = $pdo->prepare("
        SELECT

            COUNT(*) AS total,

            COALESCE(SUM(
                CASE WHEN status IN (
                    'pending',
                    'verified',
                    'assigned',
                    'reopened'
                )
                THEN 1 ELSE 0 END
            ), 0) AS pending,

            COALESCE(SUM(
                CASE WHEN status = 'in_progress'
                THEN 1 ELSE 0 END
            ), 0) AS in_progress,

            COALESCE(SUM(
                CASE WHEN status IN (
                    'resolved',
                    'closed'
                )
                THEN 1 ELSE 0 END
            ), 0) AS resolved

        FROM complaints

        WHERE assigned_officer_id = ?
    ");

    $opStatsStmt->execute([$officerId]);

    $opStats = $opStatsStmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log(
        'Officer Profile Statistics: ' . $e->getMessage()
    );

    $opStatsError = 'Unable to load complaint statistics.';
}

$opTotal = (int) $opStats['total'];

$opPending = (int) $opStats['pending'];

$opInProgress = (int) $opStats['in_progress'];

$opResolved = (int) $opStats['resolved'];

$opResolutionRate = $opTotal > 0
    ? (int) round(($opResolved / $opTotal) * 100)
    : 0;

$opInitial = mb_strtoupper(
    mb_substr($officer['name'] ?? 'O', 0, 1)
);

$opDepartment = $officer['department_name']
    ?? 'Not Assigned';

$opJoiningTimestamp = strtotime(
    $officer['created_at'] ?? ''
);

$opJoiningDate = $opJoiningTimestamp !== false
    ? date('d M Y', $opJoiningTimestamp)
    : 'Not available';

$opDisplayId = 'OF' . str_pad(
    (string) $officerId,
    4,
    '0',
    STR_PAD_LEFT
);
?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Profile | SmartCity Connect</title>

    <!-- Common Officer Layout -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/officer-layout.css">

    <!-- Profile CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/officer-profile.css">

    <!-- Font Awesome -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body class="officer-body">

<div class="officer-layout">

    <!-- Common Sidebar -->

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="officer-main">

        <!-- Common Header -->

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="officer-content">

            <!-- ========================================
                 BREADCRUMB
            ========================================= -->

            <div class="op-breadcrumb">

                <a href="<?= BASE_URL ?>officer/dashboard.php">

                    <i class="fa-solid fa-house"></i>

                    Dashboard

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>My Profile</span>

            </div>

            <!-- ========================================
                 PAGE HEADING
            ========================================= -->

            <div class="op-page-heading">

                <div>

                    <h2>My Profile</h2>

                    <p>

                        Manage your personal information
                        and account settings.

                    </p>

                </div>

                <a href="<?= BASE_URL ?>officer/dashboard.php"
                   class="officer-btn officer-btn-outline">

                    <i class="fa-solid fa-arrow-left"></i>

                    Dashboard

                </a>

            </div>

            <!-- ========================================
                 ALERT MESSAGES
            ========================================= -->

            <?php if ($success !== ''): ?>

                <div class="officer-alert success"
                     role="status">

                    <i class="fa-solid fa-circle-check"></i>

                    <?= opE($success) ?>

                </div>

            <?php endif; ?>

            <?php if ($error !== ''): ?>

                <div class="officer-alert error"
                     role="alert">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= opE($error) ?>

                </div>

            <?php endif; ?>

            <!-- ========================================
                 PROFILE BANNER
            ========================================= -->

            <section class="op-profile-banner">

                <div class="op-banner-left">

                    <div class="op-profile-avatar">

                        <?= opE($opInitial) ?>

                        <span class="op-avatar-status"></span>

                    </div>

                    <div class="op-banner-info">

                        <span class="op-role-label">

                            <i class="fa-solid fa-shield-halved"></i>

                            CITY OFFICER

                        </span>

                        <h2><?= opE($officer['name']) ?></h2>

                        <p>

                            <i class="fa-regular fa-envelope"></i>

                            <?= opE($officer['email']) ?>

                        </p>

                        <div class="op-banner-meta">

                            <span>

                                <i class="fa-solid fa-building"></i>

                                <?= opE($opDepartment) ?>

                            </span>

                            <span>

                                <i class="fa-regular fa-calendar"></i>

                                Joined <?= opE($opJoiningDate) ?>

                            </span>

                        </div>

                    </div>

                </div>

                <div class="op-banner-right">

                    <div class="op-active-badge">

                        <i class="fa-solid fa-circle-check"></i>

                        Active Account

                    </div>

                    <div class="op-officer-id">

                        <small>Officer ID</small>

                        <strong>#<?= opE($opDisplayId) ?></strong>

                    </div>

                </div>

            </section>

            <!-- ========================================
                 COMPLAINT STATISTICS
            ========================================= -->

            <?php if ($opStatsError !== ''): ?>

                <div class="officer-alert error">

                    <?= opE($opStatsError) ?>

                </div>

            <?php else: ?>

                <div class="op-stats-grid">

                    <div class="op-stat-card">

                        <div class="op-stat-icon green">

                            <i class="fa-solid fa-clipboard-list"></i>

                        </div>

                        <div>

                            <p>Total Assigned</p>

                            <h3><?= $opTotal ?></h3>

                            <small>All complaints</small>

                        </div>

                    </div>

                    <div class="op-stat-card">

                        <div class="op-stat-icon orange">

                            <i class="fa-solid fa-hourglass-half"></i>

                        </div>

                        <div>

                            <p>Pending Tasks</p>

                            <h3><?= $opPending ?></h3>

                            <small>Waiting for action</small>

                        </div>

                    </div>

                    <div class="op-stat-card">

                        <div class="op-stat-icon blue">

                            <i class="fa-solid fa-spinner"></i>

                        </div>

                        <div>

                            <p>In Progress</p>

                            <h3><?= $opInProgress ?></h3>

                            <small>Currently working</small>

                        </div>

                    </div>

                    <div class="op-stat-card">

                        <div class="op-stat-icon teal">

                            <i class="fa-solid fa-circle-check"></i>

                        </div>

                        <div>

                            <p>Resolved</p>

                            <h3><?= $opResolved ?></h3>

                            <small>Completed tasks</small>

                        </div>

                    </div>

                </div>

            <?php endif; ?>

            <!-- ========================================
                 PROFILE CONTENT GRID
            ========================================= -->

            <div class="op-grid">

                <div class="op-main-column">

                    <!-- ========================================
                         PERSONAL INFORMATION
                    ========================================= -->

                    <section class="op-card">

                        <div class="op-card-heading">

                            <div class="op-heading-icon">

                                <i class="fa-regular fa-user"></i>

                            </div>

                            <div>

                                <h3>Personal Information</h3>

                                <p>Update your basic account details</p>

                            </div>

                        </div>

                        <form method="POST"
                              action="<?= BASE_URL ?>officer/profile.php">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= opE($_SESSION['officer_profile_csrf']) ?>">

                            <input type="hidden"
                                   name="action"
                                   value="update_profile">

                            <div class="op-form-grid">

                                <!-- Full Name -->

                                <div class="officer-form-group">

                                    <label for="name">

                                        Full Name

                                        <span class="op-required">*</span>

                                    </label>

                                    <div class="op-input-wrapper">

                                        <i class="fa-regular fa-user"></i>

                                        <input type="text"
                                               id="name"
                                               name="name"
                                               class="officer-form-control"
                                               value="<?= opE($officer['name']) ?>"
                                               minlength="3"
                                               maxlength="100"
                                               required>

                                    </div>

                                </div>

                                <!-- Email -->

                                <div class="officer-form-group">

                                    <label for="email">

                                        Email Address

                                        <span class="op-required">*</span>

                                    </label>

                                    <div class="op-input-wrapper">

                                        <i class="fa-regular fa-envelope"></i>

                                        <input type="email"
                                               id="email"
                                               name="email"
                                               class="officer-form-control"
                                               value="<?= opE($officer['email']) ?>"
                                               maxlength="150"
                                               required>

                                    </div>

                                </div>

                                <!-- Mobile -->

                                <div class="officer-form-group">

                                    <label for="mobile">

                                        Mobile Number

                                        <span class="op-required">*</span>

                                    </label>

                                    <div class="op-input-wrapper">

                                        <i class="fa-solid fa-phone"></i>

                                        <input type="tel"
                                               id="mobile"
                                               name="mobile"
                                               class="officer-form-control"
                                               value="<?= opE($officer['mobile']) ?>"
                                               pattern="[6-9][0-9]{9}"
                                               maxlength="10"
                                               inputmode="numeric"
                                               required>

                                    </div>

                                </div>

                                <!-- Account Role -->

                                <div class="officer-form-group">

                                    <label for="role">

                                        Account Role

                                    </label>

                                    <div class="op-input-wrapper">

                                        <i class="fa-solid fa-user-shield"></i>

                                        <input type="text"
                                               id="role"
                                               class="officer-form-control op-readonly"
                                               value="City Officer"
                                               readonly>

                                    </div>

                                </div>

                                <!-- Department -->

                                <div class="officer-form-group op-full">

                                    <label for="department">

                                        Assigned Department

                                    </label>

                                    <div class="op-input-wrapper">

                                        <i class="fa-solid fa-building"></i>

                                        <input type="text"
                                               id="department"
                                               class="officer-form-control op-readonly"
                                               value="<?= opE($opDepartment) ?>"
                                               readonly>

                                    </div>

                                    <small class="op-field-help">

                                        Department can only be changed
                                        by the administrator.

                                    </small>

                                </div>

                            </div>

                            <div class="op-form-actions">

                                <button type="reset"
                                        class="officer-btn officer-btn-outline">

                                    <i class="fa-solid fa-rotate-left"></i>

                                    Reset

                                </button>

                                <button type="submit"
                                        class="officer-btn officer-btn-primary">

                                    <i class="fa-solid fa-floppy-disk"></i>

                                    Save Changes

                                </button>

                            </div>

                        </form>

                    </section>

                    <!-- ========================================
                         CHANGE PASSWORD
                    ========================================= -->

                    <section class="op-card">

                        <div class="op-card-heading">

                            <div class="op-heading-icon">

                                <i class="fa-solid fa-lock"></i>

                            </div>

                            <div>

                                <h3>Change Password</h3>

                                <p>Manage your account password</p>

                            </div>

                        </div>

                        <form method="POST"
                              id="opPasswordForm"
                              action="<?= BASE_URL ?>officer/profile.php">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= opE($_SESSION['officer_profile_csrf']) ?>">

                            <input type="hidden"
                                   name="action"
                                   value="change_password">

                            <!-- Current Password -->

                            <div class="officer-form-group">

                                <label for="current_password">

                                    Current Password

                                    <span class="op-required">*</span>

                                </label>

                                <div class="op-password-wrapper">

                                    <i class="fa-solid fa-lock"></i>

                                    <input type="password"
                                           id="current_password"
                                           name="current_password"
                                           class="officer-form-control"
                                           placeholder="Enter current password"
                                           autocomplete="current-password"
                                           required>

                                    <button type="button"
                                            class="op-password-toggle"
                                            data-target="current_password"
                                            aria-label="Show password">

                                        <i class="fa-regular fa-eye"></i>

                                    </button>

                                </div>

                            </div>

                            <div class="op-form-grid">

                                <!-- New Password -->

                                <div class="officer-form-group">

                                    <label for="new_password">

                                        New Password

                                        <span class="op-required">*</span>

                                    </label>

                                    <div class="op-password-wrapper">

                                        <i class="fa-solid fa-key"></i>

                                        <input type="password"
                                               id="new_password"
                                               name="new_password"
                                               class="officer-form-control"
                                               placeholder="New password"
                                               minlength="8"
                                               autocomplete="new-password"
                                               required>

                                        <button type="button"
                                                class="op-password-toggle"
                                                data-target="new_password"
                                                aria-label="Show password">

                                            <i class="fa-regular fa-eye"></i>

                                        </button>

                                    </div>

                                    <small class="op-field-help">

                                        Minimum 8 characters

                                    </small>

                                </div>

                                <!-- Confirm Password -->

                                <div class="officer-form-group">

                                    <label for="confirm_password">

                                        Confirm Password

                                        <span class="op-required">*</span>

                                    </label>

                                    <div class="op-password-wrapper">

                                        <i class="fa-solid fa-key"></i>

                                        <input type="password"
                                               id="confirm_password"
                                               name="confirm_password"
                                               class="officer-form-control"
                                               placeholder="Confirm password"
                                               minlength="8"
                                               autocomplete="new-password"
                                               required>

                                        <button type="button"
                                                class="op-password-toggle"
                                                data-target="confirm_password"
                                                aria-label="Show password">

                                            <i class="fa-regular fa-eye"></i>

                                        </button>

                                    </div>

                                    <small id="opPasswordMatch"
                                           class="op-password-match"
                                           aria-live="polite"></small>

                                </div>

                            </div>

                            <!-- Password Guidelines -->

                            <div class="op-password-info">

                                <div class="op-password-info-icon">

                                    <i class="fa-solid fa-shield-halved"></i>

                                </div>

                                <div>

                                    <h4>Password Guidelines</h4>

                                    <p>

                                        Use at least 8 characters and
                                        choose a password different
                                        from your current password.

                                    </p>

                                </div>

                            </div>

                            <div class="op-form-actions">

                                <button type="submit"
                                        class="officer-btn officer-btn-primary">

                                    <i class="fa-solid fa-key"></i>

                                    Update Password

                                </button>

                            </div>

                        </form>

                    </section>

                </div>

                <!-- ========================================
                     RIGHT SIDE COLUMN
                ========================================= -->

                <div class="op-side-column">

                    <!-- Account Overview -->

                    <section class="op-card">

                        <div class="op-card-heading">

                            <div class="op-heading-icon">

                                <i class="fa-solid fa-id-card"></i>

                            </div>

                            <div>

                                <h3>Account Overview</h3>

                                <p>Your officer account details</p>

                            </div>

                        </div>

                        <div class="op-account-row">

                            <span>Officer ID</span>

                            <strong>#<?= opE($opDisplayId) ?></strong>

                        </div>

                        <div class="op-account-row">

                            <span>Account Role</span>

                            <strong>Officer</strong>

                        </div>

                        <div class="op-account-row">

                            <span>Account Status</span>

                            <span class="op-account-active">

                                <i class="fa-solid fa-circle"></i>

                                Active

                            </span>

                        </div>

                        <div class="op-account-row">

                            <span>Member Since</span>

                            <strong><?= opE($opJoiningDate) ?></strong>

                        </div>

                        <div class="op-department-box">

                            <div class="op-department-icon">

                                <i class="fa-solid fa-building"></i>

                            </div>

                            <div>

                                <small>Assigned Department</small>

                                <h4><?= opE($opDepartment) ?></h4>

                            </div>

                        </div>

                    </section>

                    <!-- ========================================
                         PERFORMANCE OVERVIEW
                    ========================================= -->

                    <?php if ($opStatsError === ''): ?>

                        <section class="op-card">

                            <div class="op-card-heading">

                                <div class="op-heading-icon">

                                    <i class="fa-solid fa-chart-pie"></i>

                                </div>

                                <div>

                                    <h3>Performance Overview</h3>

                                    <p>Complaint resolution summary</p>

                                </div>

                            </div>

                            <div class="op-resolution-ring"
                                 style="--progress: <?= $opResolutionRate ?>%;"
                                 role="img"
                                 aria-label="Resolution rate <?= $opResolutionRate ?> percent">

                                <div class="op-resolution-center">

                                    <strong>

                                        <?= $opResolutionRate ?>%

                                    </strong>

                                    <span>Resolved</span>

                                </div>

                            </div>

                            <div class="op-performance-description">

                                <h4>Resolution Rate</h4>

                                <p>

                                    <?php if ($opTotal > 0): ?>

                                        You have resolved
                                        <?= $opResolved ?>
                                        out of <?= $opTotal ?>
                                        assigned complaints.

                                    <?php else: ?>

                                        No complaints have been
                                        assigned to you yet.

                                    <?php endif; ?>

                                </p>

                            </div>

                            <div class="op-performance-row">

                                <span>

                                    <i class="fa-solid fa-circle green"></i>

                                    Resolved Complaints

                                </span>

                                <strong><?= $opResolved ?></strong>

                            </div>

                            <div class="op-performance-row">

                                <span>

                                    <i class="fa-solid fa-circle gray"></i>

                                    Other Complaints

                                </span>

                                <strong>

                                    <?= max(0, $opTotal - $opResolved) ?>

                                </strong>

                            </div>

                            <a href="<?= BASE_URL ?>officer/complaints.php"
                               class="officer-btn officer-btn-outline op-full-btn">

                                View My Complaints

                                <i class="fa-solid fa-arrow-right"></i>

                            </a>

                        </section>

                    <?php endif; ?>

                    <!-- ========================================
                         QUICK LINKS
                    ========================================= -->

                    <section class="op-card">

                        <div class="op-card-heading">

                            <div class="op-heading-icon">

                                <i class="fa-solid fa-bolt"></i>

                            </div>

                            <div>

                                <h3>Quick Links</h3>

                                <p>Access important pages</p>

                            </div>

                        </div>

                        <a href="<?= BASE_URL ?>officer/dashboard.php"
                           class="op-quick-link">

                            <div class="op-quick-icon">

                                <i class="fa-solid fa-table-columns"></i>

                            </div>

                            <div>

                                <strong>Dashboard</strong>

                                <small>View your overview</small>

                            </div>

                            <i class="fa-solid fa-chevron-right"></i>

                        </a>

                        <a href="<?= BASE_URL ?>officer/complaints.php"
                           class="op-quick-link">

                            <div class="op-quick-icon">

                                <i class="fa-solid fa-clipboard-list"></i>

                            </div>

                            <div>

                                <strong>My Complaints</strong>

                                <small>Manage assigned tasks</small>

                            </div>

                            <i class="fa-solid fa-chevron-right"></i>

                        </a>

                        <a href="<?= BASE_URL ?>notifications.php"
                           class="op-quick-link">

                            <div class="op-quick-icon">

                                <i class="fa-regular fa-bell"></i>

                            </div>

                            <div>

                                <strong>Notifications</strong>

                                <small>Check latest updates</small>

                            </div>

                            <i class="fa-solid fa-chevron-right"></i>

                        </a>

                    </section>

                    <!-- Help Card -->

                    <section class="op-help-card">

                        <div class="op-help-icon">

                            <i class="fa-solid fa-headset"></i>

                        </div>

                        <h3>Need Assistance?</h3>

                        <p>

                            Contact your administrator for
                            department changes, account access
                            or complaint assignment issues.

                        </p>

                    </section>

                </div>

            </div>

            <!-- Footer -->

            <footer class="officer-footer">

                &copy; <?= date('Y') ?> SmartCity Connect.
                All rights reserved.

            </footer>

        </section>

    </main>

</div>

<!-- Common Officer JavaScript -->

<script src="<?= BASE_URL ?>assets/js/officer-layout.js"></script>

<!-- Profile JavaScript -->

<script>

document.addEventListener("DOMContentLoaded", function () {

    // ========================================
    // SHOW / HIDE PASSWORD
    // ========================================

    const toggleButtons = document.querySelectorAll(
        ".op-password-toggle"
    );

    toggleButtons.forEach(function (button) {

        button.addEventListener("click", function () {

            const input = document.getElementById(
                button.dataset.target
            );

            const icon = button.querySelector("i");

            if (!input || !icon) {
                return;
            }

            const isHidden = input.type === "password";

            input.type = isHidden
                ? "text"
                : "password";

            icon.classList.toggle(
                "fa-eye",
                !isHidden
            );

            icon.classList.toggle(
                "fa-eye-slash",
                isHidden
            );

            button.setAttribute(
                "aria-label",
                isHidden
                    ? "Hide password"
                    : "Show password"
            );

        });

    });

    // ========================================
    // PASSWORD MATCH VALIDATION
    // ========================================

    const newPassword = document.getElementById(
        "new_password"
    );

    const confirmPassword = document.getElementById(
        "confirm_password"
    );

    const matchMessage = document.getElementById(
        "opPasswordMatch"
    );

    const passwordForm = document.getElementById(
        "opPasswordForm"
    );

    function checkPasswordMatch() {

        if (!confirmPassword.value) {

            matchMessage.textContent = "";

            matchMessage.className = "op-password-match";

            confirmPassword.setCustomValidity("");

            return;
        }

        if (
            newPassword.value === confirmPassword.value
        ) {

            matchMessage.textContent =
                "Passwords match.";

            matchMessage.className =
                "op-password-match success";

            confirmPassword.setCustomValidity("");

        } else {

            matchMessage.textContent =
                "Passwords do not match.";

            matchMessage.className =
                "op-password-match error";

            confirmPassword.setCustomValidity(
                "Passwords do not match."
            );
        }

    }

    if (newPassword && confirmPassword && matchMessage) {

        newPassword.addEventListener(
            "input",
            checkPasswordMatch
        );

        confirmPassword.addEventListener(
            "input",
            checkPasswordMatch
        );
    }

    // ========================================
    // PASSWORD UPDATE CONFIRMATION
    // ========================================

    if (passwordForm) {

        passwordForm.addEventListener(
            "submit",
            function (event) {

                if (
                    newPassword.value !==
                    confirmPassword.value
                ) {

                    event.preventDefault();

                    checkPasswordMatch();

                    confirmPassword.focus();

                    return;
                }

                if (!window.confirm(
                    "Are you sure you want to change your password?"
                )) {

                    event.preventDefault();
                }

            }
        );

    }

});

</script>

</body>

</html>