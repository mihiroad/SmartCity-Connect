<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit-helper.php';

requireRole('admin');


// ========================================
// HELPER FUNCTIONS
// ========================================

function departmentE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function departmentInput($source, $key)
{
    $value = $source[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}


// ========================================
// CSRF TOKEN
// ========================================

if (empty($_SESSION['department_csrf'])) {

    $_SESSION['department_csrf'] =
        bin2hex(random_bytes(32));

}

$csrfToken = $_SESSION['department_csrf'];


// ========================================
// HANDLE FORM SUBMISSION
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $token = $_POST['csrf_token'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals($csrfToken, $token)
        ) {

            throw new RuntimeException(
                'Invalid request. Please try again.'
            );

        }

        $action = departmentInput($_POST, 'action');

        $departmentId = filter_var(
            $_POST['department_id'] ?? 0,
            FILTER_VALIDATE_INT
        );

        if (!in_array(
            $action,
            ['add', 'edit', 'delete'],
            true
        )) {

            throw new RuntimeException('Invalid action.');

        }

        $pdo->beginTransaction();

        $oldDepartment = null;


        // Load existing department

        if ($action !== 'add') {

            if (!$departmentId || $departmentId < 1) {

                throw new RuntimeException(
                    'Invalid department ID.'
                );

            }

            $stmt = $pdo->prepare("
                SELECT *
                FROM departments
                WHERE department_id = ?
                FOR UPDATE
            ");

            $stmt->execute([$departmentId]);

            $oldDepartment = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$oldDepartment) {

                throw new RuntimeException(
                    'Department not found.'
                );

            }

        }


        // ========================================
        // ADD / EDIT DEPARTMENT
        // ========================================

        if ($action === 'add' || $action === 'edit') {

            $departmentName = departmentInput(
                $_POST,
                'department_name'
            );

            $description = departmentInput(
                $_POST,
                'description'
            );

            $status = departmentInput($_POST, 'status');


            // Validation

            if (
                mb_strlen($departmentName) < 2 ||
                mb_strlen($departmentName) > 100
            ) {

                throw new RuntimeException(
                    'Department name must contain 2 to 100 characters.'
                );

            }

            if (mb_strlen($description) > 1000) {

                throw new RuntimeException(
                    'Description cannot exceed 1000 characters.'
                );

            }

            if (!in_array(
                $status,
                ['active', 'inactive'],
                true
            )) {

                throw new RuntimeException(
                    'Invalid department status.'
                );

            }


            // Duplicate department check

            $stmt = $pdo->prepare("
                SELECT department_id
                FROM departments
                WHERE department_name = ?
                AND department_id != ?
                LIMIT 1
            ");

            $stmt->execute([
                $departmentName,
                $action === 'edit' ? $departmentId : 0
            ]);

            if ($stmt->fetch()) {

                throw new RuntimeException(
                    'This department already exists.'
                );

            }


            // ========================================
            // ADD DEPARTMENT
            // ========================================

            if ($action === 'add') {

                $stmt = $pdo->prepare("
                    INSERT INTO departments
                    (
                        department_name,
                        description,
                        status
                    )
                    VALUES (?, ?, ?)
                ");

                $stmt->execute([
                    $departmentName,
                    $description,
                    $status
                ]);

                $newDepartmentId = (int) $pdo->lastInsertId();

                $auditSaved = createAuditLog(
                    $pdo,
                    'Add Department',
                    'Department ID: ' . $newDepartmentId .
                    ' | Department Name: ' . $departmentName .
                    ' | Status: ' . $status
                );

                if (!$auditSaved) {

                    throw new RuntimeException(
                        'Unable to record department activity.'
                    );

                }

                $message = 'Department added successfully.';

            }


            // ========================================
            // EDIT DEPARTMENT
            // ========================================

            else {

                $stmt = $pdo->prepare("
                    UPDATE departments
                    SET
                        department_name = ?,
                        description = ?,
                        status = ?
                    WHERE department_id = ?
                ");

                $stmt->execute([
                    $departmentName,
                    $description,
                    $status,
                    $departmentId
                ]);

                if ($stmt->rowCount() > 0) {

                    $auditSaved = createAuditLog(
                        $pdo,
                        'Edit Department',
                        'Department ID: ' . $departmentId .
                        ' | Old Name: ' .
                            $oldDepartment['department_name'] .
                        ' | New Name: ' . $departmentName .
                        ' | Old Status: ' .
                            $oldDepartment['status'] .
                        ' | New Status: ' . $status
                    );

                    if (!$auditSaved) {

                        throw new RuntimeException(
                            'Unable to record department activity.'
                        );

                    }

                    $message =
                        'Department updated successfully.';

                } else {

                    $message = 'No changes were made.';

                }

            }

        }


        // ========================================
        // DELETE DEPARTMENT
        // ========================================

        else {

            // Check linked users

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM users
                WHERE department_id = ?
            ");

            $stmt->execute([$departmentId]);

            $linkedUsers = (int) $stmt->fetchColumn();


            // Check linked complaints

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM complaints
                WHERE department_id = ?
            ");

            $stmt->execute([$departmentId]);

            $linkedComplaints = (int) $stmt->fetchColumn();


            // Prevent deletion if department is in use

            if ($linkedUsers > 0 || $linkedComplaints > 0) {

                throw new RuntimeException(
                    'Cannot delete this department because users or complaints are linked to it. Set the department to inactive instead.'
                );

            }

            $stmt = $pdo->prepare("
                DELETE FROM departments
                WHERE department_id = ?
            ");

            $stmt->execute([$departmentId]);

            $auditSaved = createAuditLog(
                $pdo,
                'Delete Department',
                'Department ID: ' . $departmentId .
                ' | Department Name: ' .
                    $oldDepartment['department_name']
            );

            if (!$auditSaved) {

                throw new RuntimeException(
                    'Unable to record department deletion.'
                );

            }

            $message = 'Department deleted successfully.';

        }

        $pdo->commit();

        $_SESSION['department_success'] = $message;

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

        error_log($e->getMessage());

        $_SESSION['department_error'] =
            'Unable to complete the department request.';

    } catch (RuntimeException $e) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

        $_SESSION['department_error'] =
            $e->getMessage();

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

        error_log($e->getMessage());

        $_SESSION['department_error'] =
            'Something went wrong. Please try again.';

    }

    header(
        'Location: ' . BASE_URL .
        'admin/manage_departments.php'
    );

    exit;

}


// ========================================
// FLASH MESSAGES
// ========================================

$successMessage =
    $_SESSION['department_success'] ?? '';

$errorMessage =
    $_SESSION['department_error'] ?? '';

unset(
    $_SESSION['department_success'],
    $_SESSION['department_error']
);


// ========================================
// SEARCH AND FILTERS
// ========================================

$search = departmentInput($_GET, 'search');

$statusFilter = departmentInput($_GET, 'status');

if (!in_array(
    $statusFilter,
    ['', 'active', 'inactive'],
    true
)) {

    $statusFilter = '';

}


// ========================================
// DEFAULT VALUES
// ========================================

$departments = [];

$editDepartment = null;

$totalDepartments = 0;

$activeDepartments = 0;

$inactiveDepartments = 0;

$totalAssignedOfficers = 0;

$pageError = '';


// ========================================
// DATABASE QUERIES
// ========================================

try {

    // Department statistics

    $stmt = $pdo->query("
        SELECT

            COUNT(*) AS total,

            COALESCE(
                SUM(status = 'active'), 0
            ) AS active_count,

            COALESCE(
                SUM(status = 'inactive'), 0
            ) AS inactive_count

        FROM departments
    ");

    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

    $totalDepartments = (int) $stats['total'];

    $activeDepartments = (int) $stats['active_count'];

    $inactiveDepartments = (int) $stats['inactive_count'];


    // Assigned officers

    $totalAssignedOfficers = (int) $pdo->query("
        SELECT COUNT(*)
        FROM users u
        INNER JOIN departments d
            ON d.department_id = u.department_id
        WHERE u.role = 'officer'
    ")->fetchColumn();


    // Department list

    $sql = "
        SELECT

            d.*,

            (
                SELECT COUNT(*)
                FROM users u
                WHERE u.department_id = d.department_id
                AND u.role = 'officer'
            ) AS officer_count,

            (
                SELECT COUNT(*)
                FROM users u
                WHERE u.department_id = d.department_id
            ) AS linked_user_count,

            (
                SELECT COUNT(*)
                FROM users u
                WHERE u.department_id = d.department_id
                AND u.role = 'officer'
                AND u.status = 'active'
            ) AS active_officer_count,

            (
                SELECT COUNT(*)
                FROM complaints c
                WHERE c.department_id = d.department_id
            ) AS complaint_count,

            (
                SELECT COUNT(*)
                FROM complaints c
                WHERE c.department_id = d.department_id
                AND c.status IN ('resolved', 'closed')
            ) AS resolved_count

        FROM departments d

        WHERE 1 = 1
    ";

    $params = [];


    // Search

    if ($search !== '') {

        $sql .= "
            AND (
                d.department_name LIKE ?
                OR d.description LIKE ?
            )
        ";

        $params[] = '%' . $search . '%';

        $params[] = '%' . $search . '%';

    }


    // Status filter

    if ($statusFilter !== '') {

        $sql .= " AND d.status = ? ";

        $params[] = $statusFilter;

    }

    $sql .= " ORDER BY d.department_id DESC ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // ========================================
    // LOAD DEPARTMENT FOR EDITING
    // ========================================

    if (isset($_GET['edit'])) {

        $editId = filter_var(
            $_GET['edit'],
            FILTER_VALIDATE_INT
        );

        if ($editId && $editId > 0) {

            $stmt = $pdo->prepare("
                SELECT *
                FROM departments
                WHERE department_id = ?
                LIMIT 1
            ");

            $stmt->execute([$editId]);

            $editDepartment =
                $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$editDepartment) {

                $errorMessage = 'Department not found.';

            }

        } else {

            $errorMessage = 'Invalid department ID.';

        }

    }

} catch (PDOException $e) {

    error_log($e->getMessage());

    $pageError = 'Unable to load departments.';

}


// ========================================
// STATISTIC CARDS
// ========================================

$statCards = [

    [
        'title' => 'Total Departments',
        'value' => $totalDepartments,
        'icon' => 'fa-building',
        'color' => 'blue',
        'description' => 'All municipal departments'
    ],

    [
        'title' => 'Active Departments',
        'value' => $activeDepartments,
        'icon' => 'fa-circle-check',
        'color' => 'green',
        'description' => 'Available departments'
    ],

    [
        'title' => 'Inactive Departments',
        'value' => $inactiveDepartments,
        'icon' => 'fa-circle-pause',
        'color' => 'orange',
        'description' => 'Currently unavailable'
    ],

    [
        'title' => 'Assigned Officers',
        'value' => $totalAssignedOfficers,
        'icon' => 'fa-users',
        'color' => 'purple',
        'description' => 'Officers with departments'
    ]

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Departments | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/manage-departments.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content dp-page">


            <!-- PAGE HEADER -->

            <div class="admin-page-header">

                <div>

                    <div class="dp-breadcrumb">

                        <a href="<?= BASE_URL ?>admin/dashboard.php">
                            Dashboard
                        </a>

                        <i class="fa-solid fa-chevron-right"></i>

                        <span>Manage Departments</span>

                    </div>

                    <h1>Manage Departments</h1>

                    <p>
                        Manage municipal departments, officers
                        and complaint responsibilities.
                    </p>

                </div>

                <div class="admin-page-actions">

                    <a href="<?= BASE_URL ?>admin/manage_departments.php#departmentForm"
                       class="admin-btn admin-btn-primary">

                        <i class="fa-solid fa-plus"></i>

                        Add Department

                    </a>

                </div>

            </div>


            <!-- SUCCESS MESSAGE -->

            <?php if ($successMessage): ?>

                <div class="dp-alert success">

                    <i class="fa-solid fa-circle-check"></i>

                    <span>
                        <?= departmentE($successMessage) ?>
                    </span>

                </div>

            <?php endif; ?>


            <!-- ERROR MESSAGE -->

            <?php if ($errorMessage || $pageError): ?>

                <div class="dp-alert error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <span>

                        <?= departmentE($errorMessage) ?>

                        <?= departmentE($pageError) ?>

                    </span>

                </div>

            <?php endif; ?>


            <!-- STATISTIC CARDS -->

            <div class="dp-stats">

                <?php foreach ($statCards as $card): ?>

                    <div class="dp-stat-card">

                        <div class="dp-stat-icon <?= departmentE($card['color']) ?>">

                            <i class="fa-solid <?= departmentE($card['icon']) ?>"></i>

                        </div>

                        <div class="dp-stat-info">

                            <p>
                                <?= departmentE($card['title']) ?>
                            </p>

                            <h2>

                                <?= $pageError
                                    ? '—'
                                    : number_format($card['value']) ?>

                            </h2>

                            <small>

                                <?= departmentE($card['description']) ?>

                            </small>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>


            <!-- ADD / EDIT DEPARTMENT -->

            <div class="dp-panel" id="departmentForm">

                <div class="dp-panel-heading">

                    <div class="dp-heading-icon">

                        <i class="fa-solid <?= $editDepartment
                            ? 'fa-pen-to-square'
                            : 'fa-building-circle-check' ?>"></i>

                    </div>

                    <div>

                        <h2>

                            <?= $editDepartment
                                ? 'Edit Department'
                                : 'Add New Department' ?>

                        </h2>

                        <p>

                            <?= $editDepartment
                                ? 'Update department information.'
                                : 'Create a new municipal department.' ?>

                        </p>

                    </div>

                </div>


                <?php if ($editDepartment): ?>

                    <div class="dp-edit-notice">

                        <i class="fa-solid fa-circle-info"></i>

                        Editing:

                        <strong>

                            <?= departmentE(
                                $editDepartment['department_name']
                            ) ?>

                        </strong>

                    </div>

                <?php endif; ?>


                <form method="POST"
                      action="<?= BASE_URL ?>admin/manage_departments.php">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= departmentE($csrfToken) ?>">

                    <input type="hidden"
                           name="action"
                           value="<?= $editDepartment ? 'edit' : 'add' ?>">

                    <input type="hidden"
                           name="department_id"
                           value="<?= (int) ($editDepartment['department_id'] ?? 0) ?>">


                    <div class="dp-form-grid">


                        <!-- DEPARTMENT NAME -->

                        <div class="dp-form-group">

                            <label for="department_name">

                                Department Name

                                <span class="dp-required">*</span>

                            </label>

                            <input
                                type="text"
                                id="department_name"
                                name="department_name"
                                minlength="2"
                                maxlength="100"
                                placeholder="e.g. Road & Infrastructure Department"
                                required
                                value="<?= departmentE(
                                    $editDepartment['department_name'] ?? ''
                                ) ?>"
                            >

                            <small>

                                Enter a unique department name.

                            </small>

                        </div>


                        <!-- DEPARTMENT STATUS -->

                        <div class="dp-form-group">

                            <label for="department_status">

                                Department Status

                            </label>

                            <select name="status"
                                    id="department_status">

                                <option value="active"
                                    <?= ($editDepartment['status'] ?? 'active')
                                        === 'active' ? 'selected' : '' ?>>

                                    Active

                                </option>

                                <option value="inactive"
                                    <?= ($editDepartment['status'] ?? '')
                                        === 'inactive' ? 'selected' : '' ?>>

                                    Inactive

                                </option>

                            </select>

                            <small>

                                Active departments can receive new assignments.

                            </small>

                        </div>


                        <!-- DESCRIPTION -->

                        <div class="dp-form-group dp-full-width">

                            <label for="description">

                                Department Description

                            </label>

                            <textarea
                                name="description"
                                id="description"
                                rows="4"
                                maxlength="1000"
                                placeholder="Describe department responsibilities and services..."
                            ><?= departmentE(
                                $editDepartment['description'] ?? ''
                            ) ?></textarea>

                            <div class="dp-description-help">

                                <small>Optional department description.</small>

                                <small id="departmentCounter">

                                    0 / 1000

                                </small>

                            </div>

                        </div>

                    </div>


                    <!-- FORM ACTIONS -->

                    <div class="dp-form-actions">

                        <?php if ($editDepartment): ?>

                            <a href="<?= BASE_URL ?>admin/manage_departments.php"
                               class="admin-btn admin-btn-outline">

                                <i class="fa-solid fa-xmark"></i>

                                Cancel Editing

                            </a>

                        <?php endif; ?>

                        <button type="submit"
                                class="admin-btn admin-btn-primary"
                                <?= $pageError ? 'disabled' : '' ?>>

                            <i class="fa-solid <?= $editDepartment
                                ? 'fa-floppy-disk'
                                : 'fa-plus' ?>"></i>

                            <?= $editDepartment
                                ? 'Update Department'
                                : 'Add Department' ?>

                        </button>

                    </div>

                </form>

            </div>


            <!-- DEPARTMENT LIST -->

            <div class="dp-panel dp-list-panel">

                <div class="dp-panel-heading">

                    <div class="dp-heading-icon">

                        <i class="fa-solid fa-building"></i>

                    </div>

                    <div>

                        <h2>Municipal Departments</h2>

                        <p>
                            View departments, officers and complaint workload.
                        </p>

                    </div>

                    <span class="dp-record-count">

                        <?= $pageError
                            ? '—'
                            : count($departments) ?>

                        Departments

                    </span>

                </div>


                <!-- SEARCH AND FILTERS -->

                <form method="GET"
                      action="<?= BASE_URL ?>admin/manage_departments.php"
                      class="dp-filter-grid">

                    <div class="dp-search-input">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        <input
                            type="search"
                            name="search"
                            aria-label="Search departments"
                            placeholder="Search departments..."
                            value="<?= departmentE($search) ?>"
                        >

                    </div>

                    <select name="status"
                            aria-label="Filter department status">

                        <option value="">All Statuses</option>

                        <option value="active"
                            <?= $statusFilter === 'active'
                                ? 'selected' : '' ?>>

                            Active

                        </option>

                        <option value="inactive"
                            <?= $statusFilter === 'inactive'
                                ? 'selected' : '' ?>>

                            Inactive

                        </option>

                    </select>

                    <div class="dp-filter-actions">

                        <button type="submit"
                                class="admin-btn admin-btn-primary">

                            <i class="fa-solid fa-filter"></i>

                            Filter

                        </button>

                        <a href="<?= BASE_URL ?>admin/manage_departments.php"
                           class="admin-btn admin-btn-outline">

                            <i class="fa-solid fa-rotate-left"></i>

                            Reset

                        </a>

                    </div>

                </form>


                <!-- DEPARTMENT TABLE -->

                <?php if ($pageError): ?>

                    <div class="dp-empty-state">

                        <i class="fa-solid fa-circle-exclamation"></i>

                        <h3>Unable to Load Departments</h3>

                        <p>Please refresh the page and try again.</p>

                    </div>

                <?php elseif (empty($departments)): ?>

                    <div class="dp-empty-state">

                        <i class="fa-solid fa-building"></i>

                        <h3>No Departments Found</h3>

                        <p>Add a department or change your filters.</p>

                        <a href="<?= BASE_URL ?>admin/manage_departments.php"
                           class="admin-btn admin-btn-outline">

                            Clear Filters

                        </a>

                    </div>

                <?php else: ?>

                    <div class="dp-table-wrapper">

                        <table class="admin-table dp-table">

                            <thead>

                                <tr>

                                    <th>Department</th>

                                    <th>Description</th>

                                    <th>Officers</th>

                                    <th>Complaints</th>

                                    <th>Resolution Rate</th>

                                    <th>Status</th>

                                    <th>Actions</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($departments as $department): ?>

                                    <?php

                                    $officerCount =
                                        (int) $department['officer_count'];

                                    $activeOfficerCount =
                                        (int) $department['active_officer_count'];

                                    $complaintCount =
                                        (int) $department['complaint_count'];

                                    $resolvedCount =
                                        (int) $department['resolved_count'];

                                    $resolutionRate = $complaintCount > 0
                                        ? round(
                                            ($resolvedCount / $complaintCount)
                                            * 100
                                        )
                                        : 0;

                                    $isActive =
                                        $department['status'] === 'active';

                                    $canDelete =
                                        (int) $department['linked_user_count'] === 0
                                        && $complaintCount === 0;

                                    $created = strtotime(
                                        $department['created_at'] ?? ''
                                    );

                                    ?>

                                    <tr>


                                        <!-- DEPARTMENT INFORMATION -->

                                        <td data-label="Department">

                                            <div class="dp-department-info">

                                                <div class="dp-department-icon">

                                                    <i class="fa-solid fa-building"></i>

                                                </div>

                                                <div>

                                                    <strong>

                                                        <?= departmentE(
                                                            $department['department_name']
                                                        ) ?>

                                                    </strong>

                                                    <small>

                                                        DEP-<?= str_pad(
                                                            (string) $department['department_id'],
                                                            3,
                                                            '0',
                                                            STR_PAD_LEFT
                                                        ) ?>

                                                    </small>

                                                    <small>

                                                        Created:

                                                        <?= $created !== false
                                                            ? date('d M Y', $created)
                                                            : 'Not available' ?>

                                                    </small>

                                                </div>

                                            </div>

                                        </td>


                                        <!-- DESCRIPTION -->

                                        <td data-label="Description">

                                            <p class="dp-description">

                                                <?= departmentE(
                                                    $department['description']
                                                    ?: 'No description available.'
                                                ) ?>

                                            </p>

                                        </td>


                                        <!-- OFFICERS -->

                                        <td data-label="Officers">

                                            <div class="dp-count-box">

                                                <strong>

                                                    <i class="fa-solid fa-users"></i>

                                                    <?= $officerCount ?> Total

                                                </strong>

                                                <small>

                                                    <?= $activeOfficerCount ?> Active

                                                </small>

                                            </div>

                                        </td>


                                        <!-- COMPLAINTS -->

                                        <td data-label="Complaints">

                                            <div class="dp-count-box">

                                                <strong>

                                                    <i class="fa-solid fa-clipboard-list"></i>

                                                    <?= $complaintCount ?> Total

                                                </strong>

                                                <small>

                                                    <?= $resolvedCount ?> Resolved

                                                </small>

                                            </div>

                                        </td>


                                        <!-- RESOLUTION RATE -->

                                        <td data-label="Resolution Rate">

                                            <div class="dp-performance">

                                                <?php if ($complaintCount > 0): ?>

                                                    <strong>

                                                        <?= $resolutionRate ?>%

                                                    </strong>

                                                    <div class="dp-progress-track"
                                                         role="progressbar"
                                                         aria-label="Department resolution rate"
                                                         aria-valuemin="0"
                                                         aria-valuemax="100"
                                                         aria-valuenow="<?= $resolutionRate ?>">

                                                        <div class="dp-progress-fill"
                                                             style="width: <?= $resolutionRate ?>%">

                                                        </div>

                                                    </div>

                                                    <small>

                                                        <?= $resolvedCount ?> of
                                                        <?= $complaintCount ?> resolved

                                                    </small>

                                                <?php else: ?>

                                                    <small>No complaints yet</small>

                                                <?php endif; ?>

                                            </div>

                                        </td>


                                        <!-- STATUS -->

                                        <td data-label="Status">

                                            <span class="dp-status <?= $isActive
                                                ? 'active'
                                                : 'inactive' ?>">

                                                <span class="dp-status-dot"></span>

                                                <?= $isActive
                                                    ? 'Active'
                                                    : 'Inactive' ?>

                                            </span>

                                        </td>


                                        <!-- ACTIONS -->

                                        <td data-label="Actions">

                                            <div class="dp-actions">

                                                <a href="<?= BASE_URL ?>admin/manage_departments.php?edit=<?= (int) $department['department_id'] ?>#departmentForm"
                                                   class="dp-action-btn edit-btn">

                                                    <i class="fa-solid fa-pen-to-square"></i>

                                                    Edit

                                                </a>

                                                <?php if ($canDelete): ?>

                                                    <form method="POST"
                                                          action="<?= BASE_URL ?>admin/manage_departments.php"
                                                          data-admin-confirm="Are you sure you want to delete this department?">

                                                        <input type="hidden"
                                                               name="csrf_token"
                                                               value="<?= departmentE($csrfToken) ?>">

                                                        <input type="hidden"
                                                               name="action"
                                                               value="delete">

                                                        <input type="hidden"
                                                               name="department_id"
                                                               value="<?= (int) $department['department_id'] ?>">

                                                        <button type="submit"
                                                                class="dp-action-btn delete-btn">

                                                            <i class="fa-solid fa-trash"></i>

                                                            Delete

                                                        </button>

                                                    </form>

                                                <?php else: ?>

                                                    <button type="button"
                                                            class="dp-action-btn locked-btn"
                                                            title="Department has linked users or complaints"
                                                            disabled>

                                                        <i class="fa-solid fa-lock"></i>

                                                        In Use

                                                    </button>

                                                <?php endif; ?>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <div class="dp-table-footer">

                        Showing <?= count($departments) ?> of
                        <?= $totalDepartments ?> departments

                    </div>

                <?php endif; ?>

            </div>


            <!-- INFORMATION CARD -->

            <div class="dp-information-card">

                <div class="dp-information-icon">

                    <i class="fa-solid fa-shield-halved"></i>

                </div>

                <div>

                    <h3>Department Management Guidelines</h3>

                    <p>

                        Assign officers to appropriate departments
                        and monitor their complaint resolution performance.
                        Departments with linked users or complaints
                        cannot be deleted. Before deactivating a
                        department, review its officers and ongoing complaints.

                    </p>

                </div>

            </div>

        </section>


        <footer class="admin-footer">

            &copy; <?= date('Y') ?> SmartCity Connect.
            All Rights Reserved.

        </footer>

    </main>

</div>

<script src="<?= BASE_URL ?>admin/assets/js/manage-departments.js"></script>

</body>
</html>