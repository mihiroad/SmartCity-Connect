<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');

function logE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function logInput($key)
{
    $value = $_GET[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}

function logValidDate($value)
{
    if ($value === '') {
        return '';
    }

    $date = DateTime::createFromFormat('!Y-m-d', $value);

    return $date && $date->format('Y-m-d') === $value
        ? $value
        : '';
}


// ========================================
// SEARCH AND FILTERS
// ========================================

$search = logInput('search');
$actionFilter = logInput('action');
$roleFilter = logInput('role');

$fromDate = logValidDate(logInput('from_date'));
$toDate = logValidDate(logInput('to_date'));

// Support existing single-date filter URLs.

$oldDate = logValidDate(logInput('date'));

if ($oldDate !== '' && $fromDate === '' && $toDate === '') {
    $fromDate = $oldDate;
    $toDate = $oldDate;
}

$allowedRoles = ['admin', 'officer', 'citizen', 'unknown'];

if (!in_array($roleFilter, $allowedRoles, true)) {
    $roleFilter = '';
}

$filterError = '';

if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {

    $filterError = 'From date cannot be after To date.';

}


// ========================================
// PAGINATION
// ========================================

$page = max(
    1,
    (int) filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT)
);

$limit = 15;
$offset = 0;
$totalPages = 1;
$filteredTotal = 0;


// ========================================
// DEFAULT VALUES
// ========================================

$logs = [];
$actions = [];

$totalLogs = 0;
$todayLogs = 0;
$totalUsers = 0;
$totalActions = 0;

$pageError = '';


// ========================================
// FETCH ACTIVITY LOGS
// ========================================

try {

    // Overall statistics

    $stats = $pdo->query("
        SELECT
            COUNT(*) AS total_logs,

            SUM(
                CASE
                    WHEN created_at >= CURDATE()
                    AND created_at < CURDATE() + INTERVAL 1 DAY
                    THEN 1
                    ELSE 0
                END
            ) AS today_logs,

            COUNT(DISTINCT user_id) AS total_users,

            COUNT(DISTINCT action) AS total_actions

        FROM audit_logs
    ")->fetch(PDO::FETCH_ASSOC);

    $totalLogs = (int) ($stats['total_logs'] ?? 0);
    $todayLogs = (int) ($stats['today_logs'] ?? 0);
    $totalUsers = (int) ($stats['total_users'] ?? 0);
    $totalActions = (int) ($stats['total_actions'] ?? 0);


    // Available actions

    $actions = $pdo->query("
        SELECT DISTINCT action
        FROM audit_logs
        ORDER BY action ASC
    ")->fetchAll(PDO::FETCH_COLUMN);


    // Build query filters

    $where = " WHERE 1 = 1 ";
    $params = [];

    if ($search !== '') {

        $where .= "
            AND (
                u.name LIKE ?
                OR l.action LIKE ?
                OR l.details LIKE ?
                OR l.ip_address LIKE ?
            )
        ";

        $params = array_fill(
            0,
            4,
            '%' . $search . '%'
        );

    }

    if ($actionFilter !== '') {

        $where .= " AND l.action = ? ";
        $params[] = $actionFilter;

    }

    if ($roleFilter === 'unknown') {

        $where .= " AND u.user_id IS NULL ";

    } elseif ($roleFilter !== '') {

        $where .= " AND u.role = ? ";
        $params[] = $roleFilter;

    }

    if ($fromDate !== '') {

        $where .= " AND l.created_at >= ? ";
        $params[] = $fromDate;

    }

    if ($toDate !== '') {

        $where .= "
            AND l.created_at < DATE_ADD(?, INTERVAL 1 DAY)
        ";

        $params[] = $toDate;

    }

    $joins = "
        FROM audit_logs l
        LEFT JOIN users u
            ON l.user_id = u.user_id
    ";


    if ($filterError === '') {

        // Count matching records

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            $joins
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


        // Fetch activity records

        $stmt = $pdo->prepare("
            SELECT
                l.log_id,
                l.user_id,
                l.action,
                l.details,
                l.ip_address,
                l.created_at,
                u.name AS user_name,
                u.role AS user_role

            $joins

            $where

            ORDER BY l.created_at DESC, l.log_id DESC

            LIMIT $limit OFFSET $offset
        ");

        $stmt->execute($params);

        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    }

} catch (PDOException $e) {

    error_log(
        'Activity logs error: ' . $e->getMessage()
    );

    $pageError = 'Unable to load activity logs.';

}


// ========================================
// HELPER FUNCTIONS
// ========================================

function logPageUrl($pageNumber)
{
    global $search, $actionFilter, $roleFilter;
    global $fromDate, $toDate;

    return BASE_URL . 'admin/activity_logs.php?' .
        http_build_query([
            'search' => $search,
            'action' => $actionFilter,
            'role' => $roleFilter,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'page' => $pageNumber
        ]);
}


function logActionStyle($action)
{
    $action = strtolower($action);

    if (strpos($action, 'unblock') !== false) {

        return ['green', 'fa-user-check'];

    }

    if (strpos($action, 'delete') !== false) {

        return ['red', 'fa-trash'];

    }

    if (strpos($action, 'block') !== false) {

        return ['red', 'fa-user-lock'];

    }

    if (
        strpos($action, 'add') !== false ||
        strpos($action, 'create') !== false
    ) {

        return ['green', 'fa-circle-plus'];

    }

    if (
        strpos($action, 'update') !== false ||
        strpos($action, 'edit') !== false
    ) {

        return ['orange', 'fa-pen-to-square'];

    }

    if (strpos($action, 'assign') !== false) {

        return ['purple', 'fa-clipboard-check'];

    }

    if (strpos($action, 'login') !== false) {

        return ['blue', 'fa-right-to-bracket'];

    }

    if (strpos($action, 'logout') !== false) {

        return ['blue', 'fa-right-from-bracket'];

    }

    return ['blue', 'fa-clock-rotate-left'];
}


$statCards = [

    [
        'title' => 'Total Activities',
        'value' => $totalLogs,
        'icon' => 'fa-clipboard-list',
        'color' => 'green',
        'description' => 'All recorded activities'
    ],

    [
        'title' => "Today's Activities",
        'value' => $todayLogs,
        'icon' => 'fa-calendar-day',
        'color' => 'blue',
        'description' => 'Activities recorded today'
    ],

    [
        'title' => 'Users Recorded',
        'value' => $totalUsers,
        'icon' => 'fa-users',
        'color' => 'purple',
        'description' => 'Distinct recorded user IDs'
    ],

    [
        'title' => 'Action Types',
        'value' => $totalActions,
        'icon' => 'fa-chart-simple',
        'color' => 'orange',
        'description' => 'Different recorded actions'
    ]

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Activity Logs | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/activity-logs.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content al-page">

            <!-- PAGE HEADER -->

            <div class="admin-page-header">

                <div>

                    <div class="al-breadcrumb">

                        <a href="<?= BASE_URL ?>admin/dashboard.php">
                            Dashboard
                        </a>

                        <i class="fa-solid fa-chevron-right"></i>

                        <span>Activity Logs</span>

                    </div>

                    <h1>Activity Logs</h1>

                    <p>
                        Monitor recorded system activities and
                        administrative actions.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>admin/activity_logs.php"
                   class="admin-btn admin-btn-outline">

                    <i class="fa-solid fa-rotate"></i>

                    Refresh Logs

                </a>

            </div>


            <!-- ERROR MESSAGE -->

            <?php if ($pageError !== ''): ?>

                <div class="admin-alert error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= logE($pageError) ?>

                </div>

            <?php else: ?>


                <!-- STATISTIC CARDS -->

                <div class="al-stats">

                    <?php foreach ($statCards as $card): ?>

                        <div class="al-stat-card">

                            <div class="al-stat-icon <?= logE($card['color']) ?>">

                                <i class="fa-solid <?= logE($card['icon']) ?>"></i>

                            </div>

                            <div class="al-stat-info">

                                <p><?= logE($card['title']) ?></p>

                                <h2>

                                    <?= number_format($card['value']) ?>

                                </h2>

                                <small>

                                    <?= logE($card['description']) ?>

                                </small>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>


                <!-- SEARCH AND FILTERS -->

                <div class="al-panel">

                    <div class="al-panel-heading">

                        <div class="al-heading-icon">

                            <i class="fa-solid fa-filter"></i>

                        </div>

                        <div>

                            <h2>Search & Filter Activities</h2>

                            <p>
                                Find activities by user, action or date.
                            </p>

                        </div>

                    </div>

                    <?php if ($filterError !== ''): ?>

                        <div class="admin-alert error">

                            <?= logE($filterError) ?>

                        </div>

                    <?php endif; ?>

                    <form method="GET"
                          id="activityFilterForm"
                          action="<?= BASE_URL ?>admin/activity_logs.php"
                          class="al-filter-grid">

                        <div class="al-form-group al-search-group">

                            <label for="activitySearch">Search Activity</label>

                            <div class="al-search">

                                <i class="fa-solid fa-magnifying-glass"></i>

                                <input type="search"
                                       id="activitySearch"
                                       name="search"
                                       placeholder="User, action, details or IP address..."
                                       value="<?= logE($search) ?>">

                            </div>

                        </div>

                        <div class="al-form-group">

                            <label for="roleFilter">User Role</label>

                            <select name="role" id="roleFilter">

                                <option value="">All Roles</option>

                                <?php foreach ($allowedRoles as $role): ?>

                                    <option value="<?= logE($role) ?>"
                                        <?= $roleFilter === $role
                                            ? 'selected' : '' ?>>

                                        <?= $role === 'unknown'
                                            ? 'Unknown User'
                                            : logE(ucfirst($role)) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="al-form-group">

                            <label for="actionFilter">Action Type</label>

                            <select name="action" id="actionFilter">

                                <option value="">All Actions</option>

                                <?php foreach ($actions as $action): ?>

                                    <option value="<?= logE($action) ?>"
                                        <?= $actionFilter === $action
                                            ? 'selected' : '' ?>>

                                        <?= logE($action) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="al-form-group">

                            <label for="fromDate">From Date</label>

                            <input type="date"
                                   name="from_date"
                                   id="fromDate"
                                   value="<?= logE($fromDate) ?>">

                        </div>

                        <div class="al-form-group">

                            <label for="toDate">To Date</label>

                            <input type="date"
                                   name="to_date"
                                   id="toDate"
                                   value="<?= logE($toDate) ?>">

                        </div>

                        <div class="al-filter-actions">

                            <button type="submit"
                                    class="admin-btn admin-btn-primary">

                                <i class="fa-solid fa-filter"></i>

                                Apply Filters

                            </button>

                            <a href="<?= BASE_URL ?>admin/activity_logs.php"
                               class="admin-btn admin-btn-outline">

                                <i class="fa-solid fa-rotate-left"></i>

                                Reset

                            </a>

                        </div>

                    </form>

                </div>


                <!-- ACTIVITY HISTORY -->

                <div class="al-panel">

                    <div class="al-panel-heading">

                        <div class="al-heading-icon">

                            <i class="fa-solid fa-clock-rotate-left"></i>

                        </div>

                        <div>

                            <h2>Activity History</h2>

                            <p>Latest recorded system activities.</p>

                        </div>

                        <span class="al-record-count">

                            <?= number_format($filteredTotal) ?> Records

                        </span>

                    </div>

                    <?php if ($filterError !== ''): ?>

                        <div class="al-empty-state">

                            <p>Please correct the selected date range.</p>

                        </div>

                    <?php elseif (empty($logs)): ?>

                        <div class="al-empty-state">

                            <div class="al-empty-icon">

                                <i class="fa-solid fa-clipboard-list"></i>

                            </div>

                            <h3>No Activity Logs Found</h3>

                            <p>
                                No activity records match the selected filters.
                            </p>

                            <a href="<?= BASE_URL ?>admin/activity_logs.php"
                               class="admin-btn admin-btn-outline">

                                Reset Filters

                            </a>

                        </div>

                    <?php else: ?>

                        <div class="al-table-wrapper">

                            <table class="admin-table al-table">

                                <thead>

                                    <tr>

                                        <th>Log ID</th>

                                        <th>User</th>

                                        <th>Action</th>

                                        <th>Activity Details</th>

                                        <th>IP Address</th>

                                        <th>Date & Time</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach ($logs as $log): ?>

                                        <?php

                                        [$actionColor, $actionIcon] =
                                            logActionStyle($log['action']);

                                        $userName =
                                            $log['user_name'] ?? 'Unknown User';

                                        $userRole =
                                            $log['user_role'] ?? 'unknown';

                                        $timestamp =
                                            strtotime($log['created_at']);

                                        ?>

                                        <tr>

                                            <td data-label="Log ID">

                                                <span class="al-log-id">

                                                    #<?= (int) $log['log_id'] ?>

                                                </span>

                                            </td>

                                            <td data-label="User">

                                                <div class="al-user-info">

                                                    <div class="al-avatar">

                                                        <i class="fa-solid fa-user"></i>

                                                    </div>

                                                    <div>

                                                        <strong>

                                                            <?= logE($userName) ?>

                                                        </strong>

                                                        <span class="al-role <?= logE($userRole) ?>">

                                                            <?= logE(ucfirst($userRole)) ?>

                                                        </span>

                                                    </div>

                                                </div>

                                            </td>

                                            <td data-label="Action">

                                                <div class="al-action">

                                                    <div class="al-action-icon <?= logE($actionColor) ?>">

                                                        <i class="fa-solid <?= logE($actionIcon) ?>"></i>

                                                    </div>

                                                    <strong>

                                                        <?= logE($log['action']) ?>

                                                    </strong>

                                                </div>

                                            </td>

                                            <td data-label="Activity Details">

                                                <div class="al-details">

                                                    <?php if (trim((string) $log['details']) !== ''): ?>

                                                        <?= nl2br(logE($log['details'])) ?>

                                                    <?php else: ?>

                                                        <span class="al-muted">
                                                            No additional details
                                                        </span>

                                                    <?php endif; ?>

                                                </div>

                                            </td>

                                            <td data-label="IP Address">

                                                <span class="al-ip-address">

                                                    <?= logE($log['ip_address'] ?: 'N/A') ?>

                                                </span>

                                            </td>

                                            <td data-label="Date & Time">

                                                <div class="al-date">

                                                    <strong>

                                                        <i class="fa-regular fa-calendar"></i>

                                                        <?= $timestamp
                                                            ? date('d M Y', $timestamp)
                                                            : 'N/A' ?>

                                                    </strong>

                                                    <small>

                                                        <i class="fa-regular fa-clock"></i>

                                                        <?= $timestamp
                                                            ? date('h:i A', $timestamp)
                                                            : '' ?>

                                                    </small>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>


                        <!-- PAGINATION -->

                        <div class="al-pagination-wrapper">

                            <p>

                                Showing <?= $offset + 1 ?>

                                to <?= min($offset + $limit, $filteredTotal) ?>

                                of <?= $filteredTotal ?> activities

                            </p>

                            <?php if ($totalPages > 1): ?>

                                <nav class="al-pagination"
                                     aria-label="Activity log pages">

                                    <?php if ($page > 1): ?>

                                        <a href="<?= logE(logPageUrl($page - 1)) ?>"
                                           aria-label="Previous page">

                                            <i class="fa-solid fa-chevron-left"></i>

                                        </a>

                                    <?php endif; ?>

                                    <?php

                                    $visiblePages = array_unique(
                                        array_merge(
                                            [1],
                                            range(
                                                max(1, $page - 2),
                                                min($totalPages, $page + 2)
                                            ),
                                            [$totalPages]
                                        )
                                    );

                                    sort($visiblePages);

                                    $previousPage = 0;

                                    ?>

                                    <?php foreach ($visiblePages as $pageNumber): ?>

                                        <?php if ($pageNumber - $previousPage > 1): ?>

                                            <span class="al-page-gap">...</span>

                                        <?php endif; ?>

                                        <a href="<?= logE(logPageUrl($pageNumber)) ?>"
                                           class="<?= $pageNumber === $page ? 'active' : '' ?>"
                                           <?= $pageNumber === $page
                                               ? 'aria-current="page"' : '' ?>>

                                            <?= $pageNumber ?>

                                        </a>

                                        <?php $previousPage = $pageNumber; ?>

                                    <?php endforeach; ?>

                                    <?php if ($page < $totalPages): ?>

                                        <a href="<?= logE(logPageUrl($page + 1)) ?>"
                                           aria-label="Next page">

                                            <i class="fa-solid fa-chevron-right"></i>

                                        </a>

                                    <?php endif; ?>

                                </nav>

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                </div>


                <!-- INFORMATION CARD -->

                <div class="al-information-card">

                    <div class="al-information-icon">

                        <i class="fa-solid fa-shield-halved"></i>

                    </div>

                    <div>

                        <h3>About Activity Logs</h3>

                        <p>
                            Activity logs provide a record of actions
                            captured by the system's audit logging module.
                            These records help administrators monitor
                            changes and maintain accountability.
                            Activity records cannot be edited or deleted
                            from this page.
                        </p>

                    </div>

                </div>

            <?php endif; ?>

        </section>

        <footer class="admin-footer">

            &copy; <?= date('Y') ?> SmartCity Connect.
            All Rights Reserved.

        </footer>

    </main>

</div>

<script src="<?= BASE_URL ?>admin/assets/js/activity-logs.js"></script>

</body>
</html>