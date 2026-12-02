<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit-helper.php';

requireRole('admin');

// ========================================
// CSRF TOKEN
// ========================================

if (empty($_SESSION['add_officer_csrf'])) {
    $_SESSION['add_officer_csrf'] = bin2hex(random_bytes(32));
}

function officerE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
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
// FETCH ACTIVE DEPARTMENTS
// ========================================

try {

    $stmt = $pdo->query("
        SELECT department_id, department_name
        FROM departments
        WHERE status = 'active'
        ORDER BY department_name ASC
    ");

    $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log($e->getMessage());

    $errors[] = 'Unable to load departments.';
}

// ========================================
// HANDLE FORM SUBMISSION
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    $name = trim($_POST['name'] ?? '');

    $email = strtolower(trim($_POST['email'] ?? ''));

    $mobile = trim($_POST['mobile'] ?? '');

    $password = $_POST['password'] ?? '';

    $confirmPassword = $_POST['confirm_password'] ?? '';

    $status = $_POST['status'] ?? 'active';

    $departmentId = filter_var(
        $_POST['department_id'] ?? '',
        FILTER_VALIDATE_INT
    );


    // CSRF validation

    if (
        !is_string($token) ||
        !hash_equals(
            $_SESSION['add_officer_csrf'],
            $token
        )
    ) {
        $errors[] = 'Invalid security token. Refresh the page.';
    }


    // Name validation

    if (
        mb_strlen($name) < 3 ||
        mb_strlen($name) > 100
    ) {
        $errors[] = 'Full name must contain 3 to 100 characters.';
    }


    // Email validation

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }


    // Mobile validation

    if (!preg_match('/^[6-9][0-9]{9}$/', $mobile)) {
        $errors[] = 'Enter a valid 10-digit mobile number.';
    }


    // Password validation

    if (
        strlen($password) < 8 ||
        strlen($password) > 72
    ) {
        $errors[] = 'Password must contain 8 to 72 bytes.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Password and confirm password do not match.';
    }


    // Account status validation

    if (!in_array(
        $status,
        ['active', 'blocked'],
        true
    )) {
        $errors[] = 'Invalid account status.';
    }


    // Department ID validation

    if (!$departmentId || $departmentId < 1) {
        $errors[] = 'Please select a valid department.';
    }


    // ========================================
    // CREATE OFFICER
    // ========================================

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();


            // Check active department

            $checkDepartment = $pdo->prepare("
                SELECT department_id
                FROM departments
                WHERE department_id = ?
                AND status = 'active'
                FOR UPDATE
            ");

            $checkDepartment->execute([
                $departmentId
            ]);

            if (!$checkDepartment->fetch()) {

                throw new RuntimeException(
                    'Selected department is unavailable or inactive.'
                );
            }


            // Check duplicate email

            $checkStmt = $pdo->prepare("
                SELECT user_id
                FROM users
                WHERE email = ?
                LIMIT 1
            ");

            $checkStmt->execute([$email]);

            if ($checkStmt->fetch()) {

                throw new RuntimeException(
                    'This email address is already registered.'
                );
            }


            // Hash password

            $passwordHash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );


            // Insert officer with department

            $insertStmt = $pdo->prepare("
                INSERT INTO users
                (
                    department_id,
                    name,
                    email,
                    mobile,
                    password,
                    role,
                    status
                )
                VALUES
                (
                    ?, ?, ?, ?, ?, 'officer', ?
                )
            ");

            $insertStmt->execute([

                $departmentId,

                $name,

                $email,

                $mobile,

                $passwordHash,

                $status

            ]);

// Record new officer activity

$newOfficerId = (int) $pdo->lastInsertId();

if (!createAuditLog(
    $pdo,
    'Add Officer',
    'Officer ID: ' . $newOfficerId .
    ' | Name: ' . $name
)) {
    throw new RuntimeException(
        'Unable to record officer activity.'
    );
}
            $pdo->commit();


            // Generate fresh CSRF token

            $_SESSION['add_officer_csrf'] =
                bin2hex(random_bytes(32));


            // Success message

            $_SESSION['officer_success'] =
                'New officer account created successfully.';


            header(
                'Location: ' . BASE_URL .
                'admin/manage_officers.php'
            );

            exit;


        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            $errors[] = 'Unable to create officer. Please check the database.';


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

            $errors[] = 'Something went wrong. Please try again.';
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

    <title>Add Officer | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css?v=3">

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

                    <h1>Add New Officer</h1>

                    <p>
                        Create an officer account and assign
                        a city department.
                    </p>

                </div>

            </div>


            <div class="officer-form-card department-officer-form">


                <!-- Form Heading -->

                <div class="officer-form-heading">

                    <div class="officer-form-icon">

                        <i class="fa-solid fa-user-plus"></i>

                    </div>

                    <div>

                        <h2>Officer Registration</h2>

                        <p>
                            Enter officer details and department information.
                        </p>

                    </div>

                </div>


                <!-- Error Messages -->

                <?php if (!empty($errors)): ?>

                    <div class="officer-error-box">

                        <strong>Please correct the following:</strong>

                        <ul>

                            <?php foreach ($errors as $error): ?>

                                <li><?= officerE($error) ?></li>

                            <?php endforeach; ?>

                        </ul>

                    </div>

                <?php endif; ?>


                <!-- Registration Form -->

                <form method="POST" class="officer-form">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= officerE(
                               $_SESSION['add_officer_csrf']
                           ) ?>">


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
                                placeholder="Enter officer full name"
                                value="<?= officerE($name) ?>"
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
                                placeholder="Enter email address"
                                value="<?= officerE($email) ?>"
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
                                placeholder="Enter mobile number"
                                value="<?= officerE($mobile) ?>"
                                required
                            >

                        </div>


                        <!-- Department -->

                        <div class="officer-form-group">

                            <label for="department_id">

                                Department *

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

                                        <?= officerE(
                                            $department['department_name']
                                        ) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>


                            <small class="department-help">

                                <i class="fa-solid fa-circle-info"></i>

                                Only active departments are available.

                            </small>

                        </div>


                        <!-- Password -->

                        <div class="officer-form-group">

                            <label for="password">

                                Password *

                            </label>

                            <input
                                type="password"
                                id="password"
                                name="password"
                                minlength="8"
                                maxlength="72"
                                autocomplete="new-password"
                                placeholder="Minimum 8 characters"
                                required
                            >

                        </div>


                        <!-- Confirm Password -->

                        <div class="officer-form-group">

                            <label for="confirm_password">

                                Confirm Password *

                            </label>

                            <input
                                type="password"
                                id="confirm_password"
                                name="confirm_password"
                                minlength="8"
                                maxlength="72"
                                autocomplete="new-password"
                                placeholder="Confirm password"
                                required
                            >

                        </div>


                        <!-- Account Status -->

                        <div class="officer-form-group">

                            <label for="status">

                                Account Status

                            </label>

                            <select name="status" id="status">

                                <option value="active"
                                    <?= $status === 'active'
                                        ? 'selected' : '' ?>>

                                    Active

                                </option>


                                <option value="blocked"
                                    <?= $status === 'blocked'
                                        ? 'selected' : '' ?>>

                                    Blocked

                                </option>

                            </select>

                        </div>


                        <!-- Role -->

                        <div class="officer-form-group">

                            <label>Account Role</label>

                            <input
                                type="text"
                                value="Officer"
                                readonly
                            >

                        </div>

                    </div>


                    <!-- No Active Departments -->

                    <?php if (empty($departments)): ?>

                        <div class="department-warning">

                            <i class="fa-solid fa-triangle-exclamation"></i>

                            No active departments available.

                            <a href="<?= BASE_URL ?>admin/manage_departments.php">

                                Manage Departments

                            </a>

                        </div>

                    <?php endif; ?>


                    <!-- Form Actions -->

                    <div class="officer-form-actions">

                        <a href="<?= BASE_URL ?>admin/manage_officers.php"
                           class="department-cancel-officer">

                            Cancel

                        </a>


                        <button
                            type="submit"
                            class="department-create-officer"
                            <?= empty($departments)
                                ? 'disabled'
                                : '' ?>
                        >

                            <i class="fa-solid fa-user-plus"></i>

                            Create Officer

                        </button>

                    </div>

                </form>

            </div>

        </section>

    </main>

</div>
<script src="<?= BASE_URL ?>admin/assets/js/officer-form.js"></script>
</body>

</html>