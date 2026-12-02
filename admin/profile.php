<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');

// ========================================
// INITIALIZE VARIABLES
// ========================================

$errors = [];
$success = '';

// ========================================
// CSRF TOKEN
// ========================================

if (
    empty($_SESSION['profile_csrf']) ||
    !is_string($_SESSION['profile_csrf'])
) {
    $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));
}

// ========================================
// HELPER FUNCTION
// ========================================

function profileE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// ========================================
// CURRENT ADMIN ID
// ========================================

$adminId = (int) $_SESSION['user_id'];

try {
    $stmt = $pdo->prepare("
        SELECT user_id, name, email, mobile, password, role, status
        FROM users
        WHERE user_id = :id
          AND role = 'admin'
          AND status = 'active'
        LIMIT 1
    ");

    $stmt->execute([':id' => $adminId]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        http_response_code(403);
        exit("Active administrator account not found.");
    }

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Unable to load administrator profile.");
}

$name = $admin['name'];
$email = $admin['email'];
$mobile = $admin['mobile'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['profile_csrf'], $token)
    ) {
        $errors[] = "Invalid security token. Refresh the page.";

    } elseif ($action === 'update_profile') {

        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $mobile = trim($_POST['mobile'] ?? '');

        if (mb_strlen($name) < 3 || mb_strlen($name) > 100) {
            $errors[] = "Full name must contain 3 to 100 characters.";
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Enter a valid email address.";
        }

        if (!preg_match('/^[6-9][0-9]{9}$/', $mobile)) {
            $errors[] = "Enter a valid 10-digit mobile number.";
        }

        if (empty($errors)) {
            try {
                $checkStmt = $pdo->prepare("
                    SELECT user_id
                    FROM users
                    WHERE email = :email
                      AND user_id != :id
                    LIMIT 1
                ");

                $checkStmt->execute([
                    ':email' => $email,
                    ':id' => $adminId
                ]);

                if ($checkStmt->fetch()) {
                    $errors[] = "This email address is already registered.";
                } else {
                    $updateStmt = $pdo->prepare("
                        UPDATE users
                        SET name = :name,
                            email = :email,
                            mobile = :mobile
                        WHERE user_id = :id
                          AND role = 'admin'
                    ");

                    $updateStmt->execute([
                        ':name' => $name,
                        ':email' => $email,
                        ':mobile' => $mobile,
                        ':id' => $adminId
                    ]);

                    $_SESSION['name'] = $name;
                    $_SESSION['email'] = $email;

                    $_SESSION['profile_success'] =
                        "Profile updated successfully.";

                    header("Location: " . BASE_URL . "admin/profile.php");
                    exit;
                }

            } catch (PDOException $e) {
                error_log($e->getMessage());
                $errors[] = "Unable to update profile.";
            }
        }

    } elseif ($action === 'change_password') {

        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (!password_verify($currentPassword, $admin['password'])) {
            $errors[] = "Current password is incorrect.";
        }

        if (strlen($newPassword) < 8) {
            $errors[] = "New password must contain at least 8 characters.";
        }

        if ($newPassword !== $confirmPassword) {
            $errors[] = "New password and confirmation do not match.";
        }

        if (
            $newPassword !== '' &&
            password_verify($newPassword, $admin['password'])
        ) {
            $errors[] = "New password must be different from your current password.";
        }

        if (empty($errors)) {
            try {
                $passwordHash = password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

                $updateStmt = $pdo->prepare("
                    UPDATE users
                    SET password = :password
                    WHERE user_id = :id
                      AND role = 'admin'
                ");

                $updateStmt->execute([
                    ':password' => $passwordHash,
                    ':id' => $adminId
                ]);

                $_SESSION['profile_success'] =
                    "Password changed successfully.";

                header("Location: " . BASE_URL . "admin/profile.php");
                exit;

            } catch (PDOException $e) {
                error_log($e->getMessage());
                $errors[] = "Unable to change password.";
            }
        }

    } else {
        $errors[] = "Invalid form action.";
    }
}

$success = $_SESSION['profile_success'] ?? '';
unset($_SESSION['profile_success']);

$initial = strtoupper(
    function_exists('mb_substr')
        ? mb_substr($admin['name'], 0, 1)
        : substr($admin['name'], 0, 1)
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Profile | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

          <link rel="stylesheet"
      href="<?= BASE_URL ?>admin/assets/css/profile.css">
</head>

<body>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content ap-page">

            <div class="welcome-section">
                <div>
                    <h1>Admin Profile</h1>
                    <p>Manage your personal information and account security.</p>
                </div>
            </div>

            <?php if ($success): ?>
                <div class="success-message">
                    <i class="fa-solid fa-circle-check"></i>
                    <?= profileE($success) ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
                <div class="error-message">
                    <?php foreach ($errors as $error): ?>
                        <p><?= profileE($error) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Profile Overview -->

            <div class="admin-profile-overview">

                <div class="admin-profile-avatar">
                    <?= profileE($initial) ?>
                </div>

                <div class="admin-profile-identity">
                    <h2><?= profileE($admin['name']) ?></h2>
                    <p><?= profileE($admin['email']) ?></p>

                    <span class="admin-profile-role">
                        <i class="fa-solid fa-shield-halved"></i>
                        System Administrator
                    </span>
                </div>

                <div class="admin-profile-status">
                    <span class="account-status active">
                        <i class="fa-solid fa-circle-check"></i>
                        Active Account
                    </span>
                </div>

            </div>

            <!-- Edit Profile -->

            <div class="admin-profile-card">

                <div class="admin-profile-card-heading">
                    <div class="admin-profile-card-icon">
                        <i class="fa-solid fa-user-pen"></i>
                    </div>

                    <div>
                        <h2>Personal Information</h2>
                        <p>Update your administrator account details.</p>
                    </div>
                </div>

                <form method="POST"
                      action="<?= BASE_URL ?>admin/profile.php">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= profileE($_SESSION['profile_csrf']) ?>">

                    <input type="hidden"
                           name="action"
                           value="update_profile">

                    <div class="admin-profile-form-grid">

                        <div class="admin-profile-field">
                            <label for="name">Full Name <span>*</span></label>

                            <input type="text"
                                   id="name"
                                   name="name"
                                   value="<?= profileE($name) ?>"
                                   minlength="3"
                                   maxlength="100"
                                   required>
                        </div>

                        <div class="admin-profile-field">
                            <label for="email">Email Address <span>*</span></label>

                            <input type="email"
                                   id="email"
                                   name="email"
                                   value="<?= profileE($email) ?>"
                                   required>
                        </div>

                        <div class="admin-profile-field">
                            <label for="mobile">Mobile Number <span>*</span></label>

                            <input type="tel"
                                   id="mobile"
                                   name="mobile"
                                   value="<?= profileE($mobile) ?>"
                                   pattern="[6-9][0-9]{9}"
                                   maxlength="10"
                                   required>
                        </div>

                        <div class="admin-profile-field">
                            <label for="role">Account Role</label>

                            <input type="text"
                                   id="role"
                                   value="Administrator"
                                   disabled>
                        </div>

                    </div>

                    <div class="admin-profile-form-actions">
                        <button type="submit" class="admin-profile-save-btn">
                            <i class="fa-solid fa-floppy-disk"></i>
                            Save Profile Changes
                        </button>
                    </div>

                </form>
            </div>

            <!-- Change Password -->

            <div class="admin-profile-card">

                <div class="admin-profile-card-heading">
                    <div class="admin-profile-card-icon">
                        <i class="fa-solid fa-lock"></i>
                    </div>

                    <div>
                        <h2>Change Password</h2>
                        <p>Keep your administrator account secure.</p>
                    </div>
                </div>

                <form method="POST"
                      action="<?= BASE_URL ?>admin/profile.php"
                      autocomplete="off">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= profileE($_SESSION['profile_csrf']) ?>">

                    <input type="hidden"
                           name="action"
                           value="change_password">

                    <div class="admin-profile-form-grid">

                        <div class="admin-profile-field full-width">
                            <label for="current_password">
                                Current Password <span>*</span>
                            </label>

                            <div class="admin-password-wrap">
                                <input type="password"
                                       id="current_password"
                                       name="current_password"
                                       placeholder="Enter your current password"
                                       autocomplete="current-password"
                                       required>

                                <button type="button"
                                        class="admin-password-toggle"
                                        data-target="current_password"
                                        aria-label="Show password">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="admin-profile-field">
                            <label for="new_password">
                                New Password <span>*</span>
                            </label>

                            <div class="admin-password-wrap">
                                <input type="password"
                                       id="new_password"
                                       name="new_password"
                                       placeholder="Minimum 8 characters"
                                       autocomplete="new-password"
                                       minlength="8"
                                       required>

                                <button type="button"
                                        class="admin-password-toggle"
                                        data-target="new_password"
                                        aria-label="Show password">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="admin-profile-field">
                            <label for="confirm_password">
                                Confirm New Password <span>*</span>
                            </label>

                            <div class="admin-password-wrap">
                                <input type="password"
                                       id="confirm_password"
                                       name="confirm_password"
                                       placeholder="Confirm your new password"
                                       autocomplete="new-password"
                                       minlength="8"
                                       required>

                                <button type="button"
                                        class="admin-password-toggle"
                                        data-target="confirm_password"
                                        aria-label="Show password">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </div>
                        </div>

                    </div>

                    <div class="admin-security-note">
                        <i class="fa-solid fa-circle-info"></i>
                        Use a strong, unique password containing at least 8 characters.
                    </div>

                    <div class="admin-profile-form-actions">
                        <button type="submit" class="admin-profile-save-btn">
                            <i class="fa-solid fa-key"></i>
                            Update Password
                        </button>
                    </div>

                </form>
            </div>

        </section>

    </main>

</div>

<script>
document.querySelectorAll('.admin-password-toggle').forEach(function(button) {
    button.addEventListener('click', function() {
        const input = document.getElementById(this.dataset.target);
        const icon = this.querySelector('i');

        if (!input) return;

        const showPassword = input.type === 'password';

        input.type = showPassword ? 'text' : 'password';

        icon.className = showPassword
            ? 'fa-regular fa-eye-slash'
            : 'fa-regular fa-eye';

        this.setAttribute(
            'aria-label',
            showPassword ? 'Hide password' : 'Show password'
        );
    });
});
</script>

<script src="<?= BASE_URL ?>admin/assets/js/profile.js"></script>

</body>
</html>
