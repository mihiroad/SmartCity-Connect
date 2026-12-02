<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit-helper.php';

requireRole('admin');

// ========================================
// HELPER FUNCTIONS
// ========================================

function officerEscape($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// ========================================
// CSRF TOKEN
// ========================================

if (empty($_SESSION['officer_csrf'])) {
    $_SESSION['officer_csrf'] = bin2hex(random_bytes(32));
}
// ========================================
// BLOCK / UNBLOCK OFFICER
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    $officerId = filter_input(
        INPUT_POST,
        'officer_id',
        FILTER_VALIDATE_INT
    );

    $action = $_POST['action'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['officer_csrf'], $token)
    ) {

        $_SESSION['officer_error'] =
            'Invalid security token.';

    } elseif (
        !$officerId ||
        $officerId < 1 ||
        !in_array($action, ['activate', 'deactivate'], true)
    ) {

        $_SESSION['officer_error'] =
            'Invalid officer request.';

    } else {

        try {

            $newStatus = $action === 'activate'
                ? 'active'
                : 'blocked';

            // Start transaction

            $pdo->beginTransaction();

            // Update officer account status

            $stmt = $pdo->prepare("
                UPDATE users
                SET status = ?
                WHERE user_id = ?
                AND role = 'officer'
                AND status != ?
            ");

            $stmt->execute([
                $newStatus,
                $officerId,
                $newStatus
            ]);

            if ($stmt->rowCount() > 0) {

                // Record officer account activity

                $auditAction = $newStatus === 'active'
                    ? 'Unblock Officer'
                    : 'Block Officer';

                $auditSaved = createAuditLog(
                    $pdo,
                    $auditAction,
                    'Officer ID: ' . $officerId .
                    ' | New Status: ' . $newStatus
                );

                if (!$auditSaved) {
                    throw new RuntimeException(
                        'Unable to record officer activity.'
                    );
                }

                // Commit transaction

                $pdo->commit();

                $_SESSION['officer_success'] =
                    $newStatus === 'active'
                    ? 'Officer account activated successfully.'
                    : 'Officer account blocked successfully.';

            } else {

                $pdo->commit();

                $_SESSION['officer_error'] =
                    'No officer account was changed.';
            }

        } catch (Throwable $e) {

            // Rollback on failure

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Officer status update error: ' .
                $e->getMessage()
            );

            $_SESSION['officer_error'] =
                'Unable to update officer account.';
        }
    }

    header(
        'Location: ' . BASE_URL .
        'admin/manage_officers.php'
    );

    exit;
}

// ========================================
// SEARCH AND FILTERS
// ========================================

$search = is_string($_GET['search'] ?? '')
    ? trim($_GET['search'] ?? '')
    : '';

$status = $_GET['status'] ?? '';

if (!in_array(
    $status,
    ['', 'active', 'blocked'],
    true
)) {
    $status = '';
}

$departmentFilter = $_GET['department_id'] ?? '';

if (!is_string($departmentFilter)) {
    $departmentFilter = '';
}

if (
    $departmentFilter !== '' &&
    $departmentFilter !== 'unassigned' &&
    !preg_match('/^[1-9][0-9]*$/', $departmentFilter)
) {
    $departmentFilter = '';
}


// ========================================
// PAGINATION
// ========================================

$page = filter_input(
    INPUT_GET,
    'page',
    FILTER_VALIDATE_INT
);

$page = max(1, (int) $page);

$limit = 10;

$totalPages = 1;

$filteredTotal = 0;


// ========================================
// DEFAULT VALUES
// ========================================

$officers = [];
$departments = [];

$totalOfficers = 0;
$activeOfficers = 0;
$blockedOfficers = 0;
$unassignedOfficers = 0;

$pageError = '';


// ========================================
// FETCH OFFICER DATA
// ========================================

try {

    // Officer statistics

    $stats = $pdo->query("
        SELECT
            COUNT(*) AS total,

            SUM(
                CASE WHEN status = 'active'
                THEN 1 ELSE 0 END
            ) AS active_count,

            SUM(
                CASE WHEN status = 'blocked'
                THEN 1 ELSE 0 END
            ) AS blocked_count,

            SUM(
                CASE WHEN department_id IS NULL
                THEN 1 ELSE 0 END
            ) AS unassigned_count

        FROM users
        WHERE role = 'officer'

    ")->fetch(PDO::FETCH_ASSOC);


    $totalOfficers = (int) ($stats['total'] ?? 0);

    $activeOfficers = (int) ($stats['active_count'] ?? 0);

    $blockedOfficers = (int) ($stats['blocked_count'] ?? 0);

    $unassignedOfficers = (int) ($stats['unassigned_count'] ?? 0);


    // ========================================
    // FETCH DEPARTMENTS
    // ========================================

    $stmt = $pdo->query("
        SELECT
            department_id,
            department_name,
            status
        FROM departments
        ORDER BY department_name ASC
    ");

    $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // ========================================
    // BUILD FILTER CONDITIONS
    // ========================================

    $where = " WHERE u.role = 'officer' ";

    $params = [];


    // Search filter

    if ($search !== '') {

        $where .= "
            AND (
                u.name LIKE ?
                OR u.email LIKE ?
                OR u.mobile LIKE ?
            )
        ";

        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }


    // Status filter

    if ($status !== '') {

        $where .= " AND u.status = ? ";

        $params[] = $status;
    }


    // Department filter

    if ($departmentFilter === 'unassigned') {

        $where .= " AND u.department_id IS NULL ";

    } elseif ($departmentFilter !== '') {

        $where .= " AND u.department_id = ? ";

        $params[] = (int) $departmentFilter;
    }


    // ========================================
    // COUNT FILTERED RECORDS
    // ========================================

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM users u
        $where
    ");

    $stmt->execute($params);

    $filteredTotal = (int) $stmt->fetchColumn();

    $totalPages = max(
        1,
        (int) ceil($filteredTotal / $limit)
    );

    $page = min($page, $totalPages);

    $offset = ($page - 1) * $limit;


    // ========================================
    // FETCH OFFICERS WITH COMPLAINT COUNTS
    // ========================================

    $sql = "
        SELECT
            u.user_id,
            u.name,
            u.email,
            u.mobile,
            u.status,
            u.department_id,
            u.created_at,

            d.department_name,
            d.status AS department_status,

            COALESCE(c.total_assigned, 0)
                AS total_assigned,

            COALESCE(c.pending_count, 0)
                AS pending_count,

            COALESCE(c.resolved_count, 0)
                AS resolved_count

        FROM users u

        LEFT JOIN departments d
            ON u.department_id = d.department_id

        LEFT JOIN (

            SELECT
                assigned_officer_id,

                COUNT(*) AS total_assigned,

                SUM(
                    CASE
                        WHEN status IN (
                            'pending',
                            'verified',
                            'assigned',
                            'in_progress',
                            'reopened'
                        )
                        THEN 1 ELSE 0
                    END
                ) AS pending_count,

                SUM(
                    CASE
                        WHEN status IN (
                            'resolved',
                            'closed'
                        )
                        THEN 1 ELSE 0
                    END
                ) AS resolved_count

            FROM complaints

            WHERE assigned_officer_id IS NOT NULL

            GROUP BY assigned_officer_id

        ) c ON u.user_id = c.assigned_officer_id

        $where

        ORDER BY u.user_id DESC

        LIMIT $limit OFFSET $offset
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $officers = $stmt->fetchAll(PDO::FETCH_ASSOC);


} catch (PDOException $e) {

    error_log(
        'Manage officers error: ' .
        $e->getMessage()
    );

    $pageError = 'Unable to load officer records.';
}

// ========================================
// FLASH MESSAGES
// ========================================

$successMessage =
    $_SESSION['officer_success'] ?? '';

$errorMessage =
    $_SESSION['officer_error'] ?? '';

unset(
    $_SESSION['officer_success'],
    $_SESSION['officer_error']
);


// ========================================
// PAGINATION URL
// ========================================

function officerPageUrl($pageNumber)
{
    global $search, $status, $departmentFilter;

    return BASE_URL . 'admin/manage_officers.php?' .
        http_build_query([
            'search' => $search,
            'status' => $status,
            'department_id' => $departmentFilter,
            'page' => $pageNumber
        ]);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Officers | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/manage-officers.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content mo-page">

            <!-- PAGE HEADER -->

            <div class="admin-page-header">

                <div>

                    <div class="mo-breadcrumb">

                        <a href="<?= BASE_URL ?>admin/dashboard.php">
                            Dashboard
                        </a>

                        <i class="fa-solid fa-chevron-right"></i>

                        <span>Manage Officers</span>

                    </div>

                    <h1>Manage Officers</h1>

                    <p>
                        Manage officer accounts, departments
                        and complaint workload.
                    </p>

                </div>

                <div class="admin-page-actions">

                    <a href="<?= BASE_URL ?>admin/add_officer.php"
                       class="admin-btn admin-btn-primary">

                        <i class="fa-solid fa-user-plus"></i>

                        Add Officer

                    </a>

                </div>

            </div>


            <!-- SUCCESS MESSAGE -->

            <?php if ($successMessage): ?>

                <div class="admin-alert admin-alert-success">

                    <i class="fa-solid fa-circle-check"></i>

                    <div class="admin-alert-content">

                        <?= officerEscape($successMessage) ?>

                    </div>

                    <button type="button"
                            class="admin-alert-close"
                            data-admin-dismiss
                            aria-label="Dismiss message">

                        <i class="fa-solid fa-xmark"></i>

                    </button>

                </div>

            <?php endif; ?>


            <!-- ERROR MESSAGE -->

            <?php if ($errorMessage || $pageError): ?>

                <div class="admin-alert admin-alert-error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <div class="admin-alert-content">

                        <?= officerEscape($errorMessage) ?>

                        <?= officerEscape($pageError) ?>

                    </div>

                </div>

            <?php endif; ?>


            <!-- STATISTICS -->

            <?php

            $moStatCards = [

                [
                    'title' => 'Total Officers',
                    'value' => $totalOfficers,
                    'icon' => 'fa-users',
                    'color' => 'blue',
                    'description' => 'All registered officers'
                ],

                [
                    'title' => 'Active Officers',
                    'value' => $activeOfficers,
                    'icon' => 'fa-user-check',
                    'color' => 'green',
                    'description' => 'Active officer accounts'
                ],

                [
                    'title' => 'Blocked Officers',
                    'value' => $blockedOfficers,
                    'icon' => 'fa-user-lock',
                    'color' => 'red',
                    'description' => 'Restricted accounts'
                ],

                [
                    'title' => 'Unassigned Officers',
                    'value' => $unassignedOfficers,
                    'icon' => 'fa-building-circle-exclamation',
                    'color' => 'orange',
                    'description' => 'Without department'
                ]

            ];

            ?>

            <div class="mo-stats">

                <?php foreach ($moStatCards as $card): ?>

                    <div class="mo-stat-card">

                        <div class="mo-stat-icon <?= officerEscape($card['color']) ?>">

                            <i class="fa-solid <?= officerEscape($card['icon']) ?>"></i>

                        </div>

                        <div class="mo-stat-info">

                            <p><?= officerEscape($card['title']) ?></p>

                            <h2>

                                <?= $pageError
                                    ? '—'
                                    : number_format($card['value']) ?>

                            </h2>

                            <small>

                                <?= officerEscape($card['description']) ?>

                            </small>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>


            <!-- SEARCH AND FILTERS -->

            <div class="admin-card mo-filter-card">

                <div class="mo-card-heading">

                    <div class="mo-heading-icon">

                        <i class="fa-solid fa-sliders"></i>

                    </div>

                    <div>

                        <h2>Search & Filters</h2>

                        <p>Find officers by name, department or status.</p>

                    </div>

                </div>

                <form method="GET"
                      action="<?= BASE_URL ?>admin/manage_officers.php">

                    <div class="mo-filter-grid">

                        <!-- SEARCH -->

                        <div class="admin-form-group mo-search-field">

                            <label for="search">

                                Search Officers

                            </label>

                            <div class="mo-search-input">

                                <i class="fa-solid fa-magnifying-glass"></i>

                                <input
                                    type="search"
                                    name="search"
                                    id="search"
                                    class="admin-form-control"
                                    placeholder="Search name, email or mobile..."
                                    value="<?= officerEscape($search) ?>"
                                >

                            </div>

                        </div>


                        <!-- DEPARTMENT FILTER -->

                        <div class="admin-form-group">

                            <label for="department_id">

                                Department

                            </label>

                            <select name="department_id"
                                    id="department_id"
                                    class="admin-form-control">

                                <option value="">

                                    All Departments

                                </option>

                                <option value="unassigned"
                                    <?= $departmentFilter === 'unassigned'
                                        ? 'selected' : '' ?>>

                                    Unassigned

                                </option>

                                <?php foreach ($departments as $department): ?>

                                    <option
                                        value="<?= (int) $department['department_id'] ?>"
                                        <?= $departmentFilter ===
                                            (string) $department['department_id']
                                            ? 'selected' : '' ?>
                                    >

                                        <?= officerEscape(
                                            $department['department_name']
                                        ) ?>

                                        <?= $department['status'] !== 'active'
                                            ? ' (Inactive)' : '' ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- STATUS FILTER -->

                        <div class="admin-form-group">

                            <label for="status">

                                Account Status

                            </label>

                            <select name="status"
                                    id="status"
                                    class="admin-form-control">

                                <option value="">All Statuses</option>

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

                    </div>


                    <!-- FILTER BUTTONS -->

                    <div class="mo-filter-actions">

                        <button type="submit"
                                class="admin-btn admin-btn-primary">

                            <i class="fa-solid fa-filter"></i>

                            Apply Filters

                        </button>

                        <a href="<?= BASE_URL ?>admin/manage_officers.php"
                           class="admin-btn admin-btn-outline">

                            <i class="fa-solid fa-rotate-left"></i>

                            Reset

                        </a>

                    </div>

                </form>

            </div>


            <!-- OFFICER TABLE -->

            <div class="admin-table-card mo-table-card">

                <div class="mo-table-heading">

                    <div>

                        <h2>Registered Officers</h2>

                        <p>

                            <?= $pageError
                                ? 'Officer records unavailable.'
                                : number_format($filteredTotal)
                                    . ' matching officer records' ?>

                        </p>

                    </div>

                    <span class="mo-record-count">

                        <i class="fa-solid fa-user-shield"></i>

                        <?= $pageError
                            ? '—'
                            : number_format($filteredTotal) ?>

                        Officers

                    </span>

                </div>


                <?php if ($pageError): ?>

                    <div class="admin-empty-state">

                        <div class="admin-empty-icon">

                            <i class="fa-solid fa-circle-exclamation"></i>

                        </div>

                        <h3>Unable to Load Officers</h3>

                        <p>Please try refreshing this page.</p>

                    </div>

                <?php elseif (empty($officers)): ?>

                    <div class="admin-empty-state">

                        <div class="admin-empty-icon">

                            <i class="fa-solid fa-users-slash"></i>

                        </div>

                        <h3>No Officers Found</h3>

                        <p>Try changing your search or filters.</p>

                        <a href="<?= BASE_URL ?>admin/manage_officers.php"
                           class="admin-btn admin-btn-outline">

                            Clear Filters

                        </a>

                    </div>

                <?php else: ?>

                    <div class="admin-table-wrapper">

                        <table class="admin-table mo-table">

                            <thead>

                                <tr>

                                    <th>Officer</th>

                                    <th>Contact Details</th>

                                    <th>Department</th>

                                    <th>Complaint Workload</th>

                                    <th>Resolution Rate</th>

                                    <th>Status</th>

                                    <th>Actions</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($officers as $officer): ?>

                                    <?php

                                    $assigned = (int) $officer['total_assigned'];

                                    $pending = (int) $officer['pending_count'];

                                    $resolved = (int) $officer['resolved_count'];

                                    $resolutionRate = $assigned > 0
                                        ? round(($resolved / $assigned) * 100)
                                        : 0;

                                    $isActive = $officer['status'] === 'active';

                                    $joined = strtotime(
                                        $officer['created_at'] ?? ''
                                    );

                                    ?>

                                    <tr>

                                        <!-- OFFICER PROFILE -->

                                        <td data-label="Officer">

                                            <div class="mo-officer-info">

                                                <div class="mo-avatar">

                                                    <i class="fa-solid fa-user-shield"></i>

                                                </div>

                                                <div>

                                                    <strong>

                                                        <?= officerEscape(
                                                            $officer['name']
                                                        ) ?>

                                                    </strong>

                                                    <small>

                                                        OF-<?= str_pad(
                                                            (string) $officer['user_id'],
                                                            4,
                                                            '0',
                                                            STR_PAD_LEFT
                                                        ) ?>

                                                    </small>

                                                    <small>

                                                        Joined:

                                                        <?= $joined !== false
                                                            ? date('d M Y', $joined)
                                                            : 'Not available' ?>

                                                    </small>

                                                </div>

                                            </div>

                                        </td>


                                        <!-- CONTACT DETAILS -->

                                        <td data-label="Contact">

                                            <div class="mo-contact">

                                                <span>

                                                    <i class="fa-regular fa-envelope"></i>

                                                    <?= officerEscape(
                                                        $officer['email']
                                                    ) ?>

                                                </span>

                                                <small>

                                                    <i class="fa-solid fa-phone"></i>

                                                    <?= officerEscape(
                                                        $officer['mobile']
                                                        ?: 'Not available'
                                                    ) ?>

                                                </small>

                                            </div>

                                        </td>


                                        <!-- DEPARTMENT -->

                                        <td data-label="Department">

                                            <?php if (!empty($officer['department_name'])): ?>

                                                <span class="mo-department">

                                                    <i class="fa-solid fa-building"></i>

                                                    <?= officerEscape(
                                                        $officer['department_name']
                                                    ) ?>

                                                </span>

                                                <?php if ($officer['department_status'] !== 'active'): ?>

                                                    <small class="mo-inactive-department">

                                                        Inactive Department

                                                    </small>

                                                <?php endif; ?>

                                            <?php else: ?>

                                                <span class="mo-unassigned">

                                                    <i class="fa-solid fa-circle-exclamation"></i>

                                                    Unassigned

                                                </span>

                                            <?php endif; ?>

                                        </td>


                                        <!-- WORKLOAD -->

                                        <td data-label="Workload">

                                            <div class="mo-workload">

                                                <div class="mo-workload-row">

                                                    <span>Total Assigned</span>

                                                    <strong><?= $assigned ?></strong>

                                                </div>

                                                <div class="mo-workload-row pending">

                                                    <span>Active Work</span>

                                                    <strong><?= $pending ?></strong>

                                                </div>

                                                <div class="mo-workload-row resolved">

                                                    <span>Resolved</span>

                                                    <strong><?= $resolved ?></strong>

                                                </div>

                                            </div>

                                        </td>


                                        <!-- RESOLUTION RATE -->

                                        <td data-label="Resolution Rate">

                                            <div class="mo-performance">

                                                <?php if ($assigned > 0): ?>

                                                    <div class="mo-performance-top">

                                                        <strong>

                                                            <?= $resolutionRate ?>%

                                                        </strong>

                                                    </div>

                                                    <div class="mo-progress-track"
                                                         role="progressbar"
                                                         aria-label="Resolution rate"
                                                         aria-valuemin="0"
                                                         aria-valuemax="100"
                                                         aria-valuenow="<?= $resolutionRate ?>">

                                                        <div class="mo-progress-fill"
                                                             style="width: <?= $resolutionRate ?>%">

                                                        </div>

                                                    </div>

                                                    <small>

                                                        <?= $resolved ?> of
                                                        <?= $assigned ?> resolved

                                                    </small>

                                                <?php else: ?>

                                                    <small>No assignments yet</small>

                                                <?php endif; ?>

                                            </div>

                                        </td>


                                        <!-- ACCOUNT STATUS -->

                                        <td data-label="Status">

                                            <span class="mo-status <?= $isActive
                                                ? 'active' : 'blocked' ?>">

                                                <span class="mo-status-dot"></span>

                                                <?= $isActive
                                                    ? 'Active' : 'Blocked' ?>

                                            </span>

                                        </td>


                                        <!-- ACTIONS -->

                                        <td data-label="Actions">

                                            <div class="mo-actions">

                                                <a href="<?= BASE_URL ?>admin/edit_officer.php?id=<?= (int) $officer['user_id'] ?>"
                                                   class="mo-action-btn mo-edit-btn">

                                                    <i class="fa-solid fa-pen-to-square"></i>

                                                    Edit

                                                </a>

                                                <form method="POST"
                                                      action="<?= BASE_URL ?>admin/manage_officers.php"
                                                      class="mo-action-form"
                                                      data-admin-confirm="<?= $isActive
                                                          ? 'Are you sure you want to block this officer?'
                                                          : 'Are you sure you want to unblock this officer?' ?>">

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= officerEscape(
                                                            $_SESSION['officer_csrf']
                                                        ) ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="officer_id"
                                                        value="<?= (int) $officer['user_id'] ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="<?= $isActive
                                                            ? 'deactivate'
                                                            : 'activate' ?>"
                                                    >

                                                    <button
                                                        type="submit"
                                                        class="mo-action-btn <?= $isActive
                                                            ? 'mo-block-btn'
                                                            : 'mo-unblock-btn' ?>"
                                                    >

                                                        <i class="fa-solid <?= $isActive
                                                            ? 'fa-ban'
                                                            : 'fa-unlock' ?>"></i>

                                                        <?= $isActive
                                                            ? 'Block'
                                                            : 'Unblock' ?>

                                                    </button>

                                                </form>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>


                    <!-- PAGINATION -->

                    <div class="mo-pagination-wrapper">

                        <p>

                            Showing

                            <strong><?= $offset + 1 ?></strong>

                            to

                            <strong>

                                <?= min(
                                    $offset + $limit,
                                    $filteredTotal
                                ) ?>

                            </strong>

                            of

                            <strong>

                                <?= number_format($filteredTotal) ?>

                            </strong>

                            officers

                        </p>

                        <?php if ($totalPages > 1): ?>

                            <nav class="admin-pagination"
                                 aria-label="Officer pages">

                                <?php if ($page > 1): ?>

                                    <a href="<?= officerEscape(
                                        officerPageUrl($page - 1)
                                    ) ?>"
                                       aria-label="Previous page">

                                        <i class="fa-solid fa-chevron-left"></i>

                                    </a>

                                <?php endif; ?>

                                <?php

                                $startPage = max(1, $page - 2);

                                $endPage = min(
                                    $totalPages,
                                    $page + 2
                                );

                                ?>

                                <?php if ($startPage > 1): ?>

                                    <a href="<?= officerEscape(
                                        officerPageUrl(1)
                                    ) ?>">1</a>

                                    <?php if ($startPage > 2): ?>

                                        <span>...</span>

                                    <?php endif; ?>

                                <?php endif; ?>

                                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                    <a href="<?= officerEscape(
                                        officerPageUrl($i)
                                    ) ?>"
                                       class="<?= $page === $i ? 'active' : '' ?>"
                                       <?= $page === $i
                                           ? 'aria-current="page"' : '' ?>>

                                        <?= $i ?>

                                    </a>

                                <?php endfor; ?>

                                <?php if ($endPage < $totalPages): ?>

                                    <?php if ($endPage < $totalPages - 1): ?>

                                        <span>...</span>

                                    <?php endif; ?>

                                    <a href="<?= officerEscape(
                                        officerPageUrl($totalPages)
                                    ) ?>">

                                        <?= $totalPages ?>

                                    </a>

                                <?php endif; ?>

                                <?php if ($page < $totalPages): ?>

                                    <a href="<?= officerEscape(
                                        officerPageUrl($page + 1)
                                    ) ?>"
                                       aria-label="Next page">

                                        <i class="fa-solid fa-chevron-right"></i>

                                    </a>

                                <?php endif; ?>

                            </nav>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </div>


            <!-- MANAGEMENT INFORMATION -->

            <div class="mo-information-card">

                <div class="mo-information-icon">

                    <i class="fa-solid fa-circle-info"></i>

                </div>

                <div>

                    <h3>Officer Management Guidelines</h3>

                    <p>

                        Assign officers to appropriate departments.
                        Review their current complaint workload
                        before assigning new complaints.
                        Before blocking an officer, review and
                        reassign any active complaints if necessary.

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

</body>
</html>