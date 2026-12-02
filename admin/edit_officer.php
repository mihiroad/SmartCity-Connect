<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit-helper.php';

requireRole('admin');

// ========================================
// HELPER FUNCTIONS
// ========================================

function editOfficerE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function editOfficerInput($key)
{
    $value = $_POST[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}


// ========================================
// CSRF TOKEN
// ========================================

if (empty($_SESSION['edit_officer_csrf'])) {

    $_SESSION['edit_officer_csrf'] =
        bin2hex(random_bytes(32));
}


// ========================================
// GET OFFICER ID
// ========================================

$officerId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$officerId || $officerId < 1) {

    header(
        'Location: ' . BASE_URL .
        'admin/manage_officers.php'
    );

    exit;
}


// ========================================
// DEFAULT VALUES
// ========================================

$errors = [];

$name = '';
$email = '';
$mobile = '';
$status = 'active';
$departmentId = '';

$departments = [];


// ========================================
// FETCH OFFICER DETAILS
// ========================================

try {

    $stmt = $pdo->prepare("
        SELECT
            user_id,
            department_id,
            name,
            email,
            mobile,
            status
        FROM users
        WHERE user_id = ?
        AND role = 'officer'
        LIMIT 1
    ");

    $stmt->execute([$officerId]);

    $officer = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$officer) {

        http_response_code(404);

        exit('Officer not found.');
    }

    $name = $officer['name'];

    $email = $officer['email'];

    $mobile = $officer['mobile'] ?? '';

    $status = $officer['status'];

    $departmentId = $officer['department_id'] ?? '';

    $originalDepartmentId =
        (int) ($officer['department_id'] ?? 0);


    // ========================================
    // FETCH DEPARTMENTS
    // ========================================

    $stmt = $pdo->prepare("
        SELECT
            department_id,
            department_name,
            status
        FROM departments
        WHERE status = 'active'
        OR department_id = ?
        ORDER BY department_name ASC
    ");

    $stmt->execute([
        $originalDepartmentId
    ]);

    $departments = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );


} catch (PDOException $e) {

    error_log($e->getMessage());

    http_response_code(500);

    exit('Unable to load officer details.');
}


// ========================================
// HANDLE FORM SUBMISSION
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    $name = editOfficerInput('name');

    $email = strtolower(
        editOfficerInput('email')
    );

    $mobile = editOfficerInput('mobile');

    $status = editOfficerInput('status');

    $departmentId = filter_var(
        $_POST['department_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    $newPassword = $_POST['new_password'] ?? '';

    $confirmPassword = $_POST['confirm_password'] ?? '';


    // ========================================
    // CSRF VALIDATION
    // ========================================

    if (
        !is_string($token) ||
        !hash_equals(
            $_SESSION['edit_officer_csrf'],
            $token
        )
    ) {

        $errors[] =
            'Invalid security token. Refresh the page.';
    }


    // ========================================
    // VALIDATE NAME
    // ========================================

    if (
        mb_strlen($name) < 3 ||
        mb_strlen($name) > 100
    ) {

        $errors[] =
            'Full name must contain 3 to 100 characters.';
    }


    // ========================================
    // VALIDATE EMAIL
    // ========================================

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 150
    ) {

        $errors[] =
            'Enter a valid email address.';
    }


    // ========================================
    // VALIDATE MOBILE
    // ========================================

    if (!preg_match(
        '/^[6-9][0-9]{9}$/',
        $mobile
    )) {

        $errors[] =
            'Enter a valid 10-digit mobile number.';
    }


    // ========================================
    // VALIDATE ACCOUNT STATUS
    // ========================================

    if (!in_array(
        $status,
        ['active', 'blocked'],
        true
    )) {

        $errors[] =
            'Select a valid account status.';
    }


    // ========================================
    // VALIDATE DEPARTMENT
    // ========================================

    if (!$departmentId || $departmentId < 1) {

        $errors[] =
            'Please select a valid department.';
    }


    // ========================================
    // OPTIONAL PASSWORD CHANGE
    // ========================================

    if (
        !is_string($newPassword) ||
        !is_string($confirmPassword)
    ) {

        $errors[] = 'Invalid password input.';

    } elseif (
        $newPassword !== '' ||
        $confirmPassword !== ''
    ) {

        if (
            strlen($newPassword) < 8 ||
            strlen($newPassword) > 72 ||
            strpos($newPassword, "\0") !== false
        ) {

            $errors[] =
                'New password must contain 8 to 72 bytes and no null characters.';
        }

        if ($newPassword !== $confirmPassword) {

            $errors[] =
                'New password and confirm password do not match.';
        }
    }


    // ========================================
    // UPDATE OFFICER
    // ========================================

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();


            // Lock current officer record

            $stmt = $pdo->prepare("
                SELECT
                    user_id,
                    department_id
                FROM users
                WHERE user_id = ?
                AND role = 'officer'
                FOR UPDATE
            ");

            $stmt->execute([
                $officerId
            ]);

            $currentOfficer = $stmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$currentOfficer) {

                throw new RuntimeException(
                    'Officer no longer exists.'
                );
            }

            $currentDepartmentId =
                (int) (
                    $currentOfficer['department_id'] ?? 0
                );


            // ========================================
            // CHECK DEPARTMENT STATUS
            // ========================================

            $stmt = $pdo->prepare("
                SELECT
                    department_id,
                    department_name,
                    status
                FROM departments
                WHERE department_id = ?
                FOR UPDATE
            ");

            $stmt->execute([
                $departmentId
            ]);

            $selectedDepartment = $stmt->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$selectedDepartment) {

                throw new RuntimeException(
                    'Selected department does not exist.'
                );
            }


            // Allow existing inactive department
            // but prevent new inactive assignment

            if (
                (int) $departmentId !== $currentDepartmentId &&
                $selectedDepartment['status'] !== 'active'
            ) {

                throw new RuntimeException(
                    'Officer can only be transferred to an active department.'
                );
            }


            // ========================================
            // CHECK PENDING ASSIGNED COMPLAINTS
            // ========================================

            if (
                (int) $departmentId !== $currentDepartmentId
            ) {

                $stmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM complaints
                    WHERE assigned_officer_id = ?
                    AND status NOT IN (
                        'resolved',
                        'closed',
                        'rejected'
                    )
                ");

                $stmt->execute([
                    $officerId
                ]);

                $pendingComplaints =
                    (int) $stmt->fetchColumn();

                if ($pendingComplaints > 0) {

                    throw new RuntimeException(
                        'This officer has unresolved complaints. Reassign or resolve them before changing the department.'
                    );
                }
            }


            // ========================================
            // DUPLICATE EMAIL CHECK
            // ========================================

            $stmt = $pdo->prepare("
                SELECT user_id
                FROM users
                WHERE email = ?
                AND user_id != ?
                LIMIT 1
            ");

            $stmt->execute([

                $email,

                $officerId

            ]);

            if ($stmt->fetch()) {

                throw new RuntimeException(
                    'This email address is already registered.'
                );
            }


            // ========================================
            // UPDATE WITH NEW PASSWORD
            // ========================================

            if ($newPassword !== '') {

                $passwordHash = password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET
                        department_id = ?,
                        name = ?,
                        email = ?,
                        mobile = ?,
                        status = ?,
                        password = ?
                    WHERE user_id = ?
                    AND role = 'officer'
                ");

                $stmt->execute([

                    $departmentId,

                    $name,

                    $email,

                    $mobile,

                    $status,

                    $passwordHash,

                    $officerId

                ]);

            } else {

                // ========================================
                // UPDATE WITHOUT PASSWORD CHANGE
                // ========================================

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET
                        department_id = ?,
                        name = ?,
                        email = ?,
                        mobile = ?,
                        status = ?
                    WHERE user_id = ?
                    AND role = 'officer'
                ");

                $stmt->execute([

                    $departmentId,

                    $name,

                    $email,

                    $mobile,

                    $status,

                    $officerId

                ]);
            }

// Record officer update activity

if (!createAuditLog(
    $pdo,
    'Edit Officer',
    'Officer ID: ' . $officerId .
    ' | Name: ' . $name .
    ' | Account Status: ' . $status
)) {
    throw new RuntimeException(
        'Unable to record officer update.'
    );
}
            // Commit transaction

            $pdo->commit();


            // Refresh CSRF token

            $_SESSION['edit_officer_csrf'] =
                bin2hex(random_bytes(32));


            // Success message

            $_SESSION['officer_success'] =
                'Officer details updated successfully.';


            // Redirect

            header(
                'Location: ' . BASE_URL .
                'admin/manage_officers.php'
            );

            exit;


        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }

            error_log(
                'Officer update error: ' .
                $e->getMessage()
            );

            $errors[] =
                'Unable to update officer details.';


        } catch (RuntimeException $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }

            $errors[] = $e->getMessage();


        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }

            error_log($e->getMessage());

            $errors[] =
                'Something went wrong. Please try again.';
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

    <title>Edit Officer | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css?v=4">

          <link rel="stylesheet"
      href="<?= BASE_URL ?>admin/assets/css/officer-form.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content of-page">


            <!-- Page Heading -->

            <div class="welcome-section">

                <div>

                    <a href="<?= BASE_URL ?>admin/manage_officers.php"
                       class="back-link">

                        <i class="fa-solid fa-arrow-left"></i>

                        Back to Officers

                    </a>

                    <h1>Edit Officer</h1>

                    <p>
                        Update officer information,
                        department and account settings.
                    </p>

                </div>

            </div>


            <!-- Edit Officer Card -->

            <div class="officer-form-card department-officer-form">


                <!-- Card Heading -->

                <div class="officer-form-heading">

                    <div class="officer-form-icon">

                        <i class="fa-solid fa-user-pen"></i>

                    </div>

                    <div>

                        <h2>Edit Officer Information</h2>

                        <p>

                            Officer ID:
                            #<?= (int) $officerId ?>

                        </p>

                    </div>

                </div>


                <!-- Error Messages -->

                <?php if (!empty($errors)): ?>

                    <div class="officer-error-box">

                        <strong>
                            Please correct the following:
                        </strong>

                        <ul>

                            <?php foreach ($errors as $error): ?>

                                <li>

                                    <?= editOfficerE($error) ?>

                                </li>

                            <?php endforeach; ?>

                        </ul>

                    </div>

                <?php endif; ?>


                <!-- Edit Form -->

                <form method="POST"
                      action="?id=<?= (int) $officerId ?>"
                      class="officer-form">


                    <input type="hidden"
                           name="csrf_token"
                           value="<?= editOfficerE(
                               $_SESSION['edit_officer_csrf']
                           ) ?>">


                    <!-- Personal Information -->

                    <h3 class="officer-section-title">

                        <i class="fa-solid fa-user"></i>

                        Personal Information

                    </h3>


                    <div class="officer-form-grid">


                        <!-- Full Name -->

                        <div class="officer-form-group">

                            <label for="name">

                                Full Name *

                            </label>

                            <input
                                type="text"
                                id="name"
                                name="name"
                                minlength="3"
                                maxlength="100"
                                value="<?= editOfficerE($name) ?>"
                                required
                            >

                        </div>


                        <!-- Email -->

                        <div class="officer-form-group">

                            <label for="email">

                                Email Address *

                            </label>

                            <input
                                type="email"
                                id="email"
                                name="email"
                                maxlength="150"
                                value="<?= editOfficerE($email) ?>"
                                required
                            >

                        </div>


                        <!-- Mobile -->

                        <div class="officer-form-group">

                            <label for="mobile">

                                Mobile Number *

                            </label>

                            <input
                                type="tel"
                                id="mobile"
                                name="mobile"
                                maxlength="10"
                                pattern="[6-9][0-9]{9}"
                                value="<?= editOfficerE($mobile) ?>"
                                required
                            >

                        </div>


                        <!-- Role -->

                        <div class="officer-form-group">

                            <label>

                                Account Role

                            </label>

                            <input
                                type="text"
                                value="Officer"
                                readonly
                            >

                        </div>

                    </div>


                    <!-- Department Information -->

                    <h3 class="officer-section-title">

                        <i class="fa-solid fa-building"></i>

                        Department & Account Status

                    </h3>


                    <div class="officer-form-grid">


                        <!-- Department -->

                        <div class="officer-form-group">

                            <label for="department_id">

                                Assigned Department *

                            </label>

                            <select
                                id="department_id"
                                name="department_id"
                                required
                            >

                                <option value="">

                                    Select Department

                                </option>


                                <?php foreach ($departments as $department): ?>

                                    <option

                                        value="<?= (int)
                                            $department['department_id']
                                        ?>"

                                        <?= (string) $departmentId
                                            === (string) $department['department_id']
                                            ? 'selected'
                                            : '' ?>

                                    >

                                        <?= editOfficerE(
                                            $department['department_name']
                                        ) ?>

                                        <?= $department['status'] === 'inactive'
                                            ? ' (Inactive)'
                                            : '' ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>


                            <small class="department-help">

                                <i class="fa-solid fa-circle-info"></i>

                                New department assignments must be active.

                            </small>

                        </div>


                        <!-- Account Status -->

                        <div class="officer-form-group">

                            <label for="status">

                                Account Status *

                            </label>

                            <select
                                id="status"
                                name="status"
                                required
                            >

                                <option value="active"

                                    <?= $status === 'active'
                                        ? 'selected'
                                        : '' ?>

                                >

                                    Active

                                </option>


                                <option value="blocked"

                                    <?= $status === 'blocked'
                                        ? 'selected'
                                        : '' ?>

                                >

                                    Blocked

                                </option>

                            </select>

                        </div>

                    </div>


                    <!-- Department Transfer Information -->

                    <div class="officer-transfer-info">

                        <i class="fa-solid fa-circle-info"></i>

                        <div>

                            <strong>Department Transfer</strong>

                            <p>
                                Resolve or reassign all outstanding
                                complaints before transferring an
                                officer to another department.
                            </p>

                        </div>

                    </div>


                    <!-- Password Section -->

                    <h3 class="officer-section-title">

                        <i class="fa-solid fa-lock"></i>

                        Change Password

                        <span class="officer-optional">

                            Optional

                        </span>

                    </h3>


                    <p class="officer-password-note">

                        Leave both password fields empty if you
                        do not want to change the current password.

                    </p>


                    <div class="officer-form-grid">


                        <!-- New Password -->

                        <div class="officer-form-group">

                            <label for="new_password">

                                New Password

                            </label>

                            <div class="officer-password-wrapper">

                                <input
                                    type="password"
                                    id="new_password"
                                    name="new_password"
                                    minlength="8"
                                    maxlength="72"
                                    autocomplete="new-password"
                                    placeholder="Enter new password"
                                >

                                <button
                                    type="button"
                                    class="officer-password-toggle"
                                    onclick="toggleOfficerPassword('new_password', this)"
                                    aria-label="Show password"
                                >

                                    <i class="fa-solid fa-eye"></i>

                                </button>

                            </div>

                        </div>


                        <!-- Confirm Password -->

                        <div class="officer-form-group">

                            <label for="confirm_password">

                                Confirm New Password

                            </label>

                            <div class="officer-password-wrapper">

                                <input
                                    type="password"
                                    id="confirm_password"
                                    name="confirm_password"
                                    minlength="8"
                                    maxlength="72"
                                    autocomplete="new-password"
                                    placeholder="Confirm new password"
                                >

                                <button
                                    type="button"
                                    class="officer-password-toggle"
                                    onclick="toggleOfficerPassword('confirm_password', this)"
                                    aria-label="Show password"
                                >

                                    <i class="fa-solid fa-eye"></i>

                                </button>

                            </div>

                        </div>

                    </div>


                    <!-- Form Actions -->

                    <div class="officer-form-actions">

                        <a href="<?= BASE_URL ?>admin/manage_officers.php"
                           class="department-cancel-officer">

                            Cancel

                        </a>


                        <button
                            type="submit"
                            class="department-create-officer"
                        >

                            <i class="fa-solid fa-floppy-disk"></i>

                            Update Officer

                        </button>

                    </div>

                </form>

            </div>

        </section>

    </main>

</div>


<!-- Show / Hide Password -->

<script>

function toggleOfficerPassword(inputId, button) {

    const input = document.getElementById(inputId);

    const icon = button.querySelector('i');

    if (input.type === 'password') {

        input.type = 'text';

        icon.classList.remove('fa-eye');

        icon.classList.add('fa-eye-slash');

        button.setAttribute(
            'aria-label',
            'Hide password'
        );

    } else {

        input.type = 'password';

        icon.classList.remove('fa-eye-slash');

        icon.classList.add('fa-eye');

        button.setAttribute(
            'aria-label',
            'Show password'
        );
    }
}

</script>
<script src="<?= BASE_URL ?>admin/assets/js/officer-form.js"></script>
</body>

</html>