<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');


// ========================================
// HELPER FUNCTIONS
// ========================================

function mcE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function mcInput($key)
{
    $value = $_GET[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}

function mcLabel($value)
{
    return ucwords(str_replace('_', ' ', $value));
}


// ========================================
// SEARCH AND FILTERS
// ========================================

$search = mcInput('search');

$status = mcInput('status');

$priority = mcInput('priority');

$categoryId = max(0, (int) mcInput('category'));

$departmentId = max(0, (int) mcInput('department'));

$page = max(1, (int) mcInput('page'));

$limit = 10;

$allowedStatuses = [
    'pending',
    'verified',
    'assigned',
    'in_progress',
    'resolved',
    'rejected',
    'reopened',
    'closed'
];

$allowedPriorities = [
    'low',
    'medium',
    'high',
    'emergency'
];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

if (!in_array($priority, $allowedPriorities, true)) {
    $priority = '';
}


// ========================================
// DEFAULT VALUES
// ========================================

$error = '';

$complaints = [];

$categories = [];

$departments = [];

$totalRecords = 0;

$totalPages = 1;

$offset = 0;

$stats = [
    'total' => 0,
    'pending' => 0,
    'in_progress' => 0,
    'resolved' => 0
];


// ========================================
// BUILD FILTER QUERY
// ========================================

$where = [];

$params = [];

if ($search !== '') {

    $where[] = "(
        c.title LIKE :search_title
        OR c.tracking_code LIKE :search_tracking
        OR c.address LIKE :search_address
        OR u.name LIKE :search_citizen
    )";

    $keyword = '%' . $search . '%';

    $params[':search_title'] = $keyword;

    $params[':search_tracking'] = $keyword;

    $params[':search_address'] = $keyword;

    $params[':search_citizen'] = $keyword;

}

if ($status !== '') {

    $where[] = "c.status = :status";

    $params[':status'] = $status;

}

if ($priority !== '') {

    $where[] = "c.priority = :priority";

    $params[':priority'] = $priority;

}

if ($categoryId > 0) {

    $where[] = "c.category_id = :category_id";

    $params[':category_id'] = $categoryId;

}

if ($departmentId > 0) {

    $where[] = "c.department_id = :department_id";

    $params[':department_id'] = $departmentId;

}

$whereSql = !empty($where)
    ? ' WHERE ' . implode(' AND ', $where)
    : '';


// ========================================
// FETCH DATABASE DATA
// ========================================

try {

    // Overall complaint statistics

    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,

            COALESCE(SUM(
                status IN ('pending', 'verified')
            ), 0) AS pending_count,

            COALESCE(SUM(
                status IN (
                    'assigned',
                    'in_progress',
                    'reopened'
                )
            ), 0) AS progress_count,

            COALESCE(SUM(
                status IN ('resolved', 'closed')
            ), 0) AS resolved_count

        FROM complaints
    ");

    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    $stats['total'] = (int) $result['total'];

    $stats['pending'] = (int) $result['pending_count'];

    $stats['in_progress'] = (int) $result['progress_count'];

    $stats['resolved'] = (int) $result['resolved_count'];


    // Fetch categories

    $categories = $pdo->query("
        SELECT category_id, category_name
        FROM categories
        ORDER BY category_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);


    // Fetch departments

    $departments = $pdo->query("
        SELECT department_id, department_name
        FROM departments
        ORDER BY department_name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);


    // Count filtered complaints

    $countSql = "
        SELECT COUNT(*)

        FROM complaints c

        LEFT JOIN users u
            ON c.user_id = u.user_id

        $whereSql
    ";

    $stmt = $pdo->prepare($countSql);

    $stmt->execute($params);

    $totalRecords = (int) $stmt->fetchColumn();


    // Pagination

    $totalPages = max(
        1,
        (int) ceil($totalRecords / $limit)
    );

    $page = min($page, $totalPages);

    $offset = ($page - 1) * $limit;


    // Fetch complaints

    $sql = "
        SELECT

            c.complaint_id,
            c.tracking_code,
            c.title,
            c.address,
            c.city,
            c.priority,
            c.status,
            c.created_at,

            u.name AS citizen_name,

            cat.category_name,

            d.department_name,

            officer.name AS officer_name

        FROM complaints c

        LEFT JOIN users u
            ON c.user_id = u.user_id

        LEFT JOIN categories cat
            ON c.category_id = cat.category_id

        LEFT JOIN departments d
            ON c.department_id = d.department_id

        LEFT JOIN users officer
            ON c.assigned_officer_id = officer.user_id

        $whereSql

        ORDER BY
            c.created_at DESC,
            c.complaint_id DESC

        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {

        $stmt->bindValue(
            $key,
            $value,
            is_int($value)
                ? PDO::PARAM_INT
                : PDO::PARAM_STR
        );

    }

    $stmt->bindValue(
        ':limit',
        $limit,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':offset',
        $offset,
        PDO::PARAM_INT
    );

    $stmt->execute();

    $complaints = $stmt->fetchAll(PDO::FETCH_ASSOC);


} catch (PDOException $e) {

    error_log($e->getMessage());

    $error = 'Unable to load complaints. Please try again.';

}


// ========================================
// PAGINATION URL
// ========================================

function mcPageUrl($pageNumber)
{
    global $search;
    global $status;
    global $priority;
    global $categoryId;
    global $departmentId;

    $query = [
        'search' => $search,
        'status' => $status,
        'priority' => $priority,
        'category' => $categoryId,
        'department' => $departmentId,
        'page' => $pageNumber
    ];

    $query = array_filter(
        $query,
        function ($value) {
            return $value !== '' && $value !== 0;
        }
    );

    return BASE_URL
        . 'admin/manage_complaints.php?'
        . http_build_query($query);
}


// ========================================
// STATISTIC CARDS
// ========================================

$statCards = [

    [
        'title' => 'Total Complaints',
        'value' => $stats['total'],
        'icon' => 'fa-clipboard-list',
        'color' => 'blue',
        'description' => 'All reported complaints'
    ],

    [
        'title' => 'Pending Review',
        'value' => $stats['pending'],
        'icon' => 'fa-clock',
        'color' => 'orange',
        'description' => 'Pending and verified'
    ],

    [
        'title' => 'Active Processing',
        'value' => $stats['in_progress'],
        'icon' => 'fa-spinner',
        'color' => 'purple',
        'description' => 'Assigned, processing and reopened'
    ],

    [
        'title' => 'Resolved Complaints',
        'value' => $stats['resolved'],
        'icon' => 'fa-circle-check',
        'color' => '',
        'description' => 'Resolved and closed'
    ]

];

$hasFilters = (
    $search !== ''
    || $status !== ''
    || $priority !== ''
    || $categoryId > 0
    || $departmentId > 0
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Complaints | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/manage-complaints.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content mc-page">


            <!-- PAGE HEADER -->

            <div class="admin-page-header">

                <div>

                    <div class="mc-breadcrumb">

                        <a href="<?= BASE_URL ?>admin/dashboard.php">

                            Dashboard

                        </a>

                        <i class="fa-solid fa-chevron-right"></i>

                        <span>Manage Complaints</span>

                    </div>

                    <h1>Manage Complaints</h1>

                    <p>
                        Monitor, review and manage complaints
                        submitted by citizens.
                    </p>

                </div>

                <div class="admin-page-actions">

                    <a href="<?= BASE_URL ?>admin/reports.php"
                       class="admin-btn admin-btn-primary">

                        <i class="fa-solid fa-chart-column"></i>

                        View Reports

                    </a>

                </div>

            </div>


            <!-- ERROR MESSAGE -->

            <?php if ($error): ?>

                <div class="admin-alert admin-alert-error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <div class="admin-alert-content">

                        <?= mcE($error) ?>

                    </div>

                </div>

            <?php endif; ?>


            <!-- STATISTICS -->

            <div class="admin-grid admin-grid-4 mc-stats">

                <?php foreach ($statCards as $card): ?>

                    <div class="admin-stat-card mc-stat-card">

                        <div class="admin-stat-icon <?= mcE($card['color']) ?>">

                            <i class="fa-solid <?= mcE($card['icon']) ?>"></i>

                        </div>

                        <div class="admin-stat-info">

                            <p><?= mcE($card['title']) ?></p>

                            <h2>
                                <?= $error
                                    ? '—'
                                    : number_format($card['value']) ?>
                            </h2>

                            <small>

                                <?= mcE($card['description']) ?>

                            </small>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>


            <!-- SEARCH AND FILTERS -->

            <div class="admin-filter-card mc-filter-card">

                <div class="mc-filter-heading">

                    <div class="mc-filter-icon">

                        <i class="fa-solid fa-sliders"></i>

                    </div>

                    <div>

                        <h2>Search & Filters</h2>

                        <p>Find specific complaints easily.</p>

                    </div>

                    <?php if ($hasFilters): ?>

                        <span class="mc-filter-active">

                            Filters Active

                        </span>

                    <?php endif; ?>

                </div>


                <form method="GET"
                      action="<?= BASE_URL ?>admin/manage_complaints.php">

                    <div class="mc-filter-grid">


                        <!-- SEARCH -->

                        <div class="admin-form-group mc-search-field">

                            <label for="search">

                                Search Complaints

                            </label>

                            <div class="mc-search-input">

                                <i class="fa-solid fa-magnifying-glass"></i>

                                <input
                                    type="search"
                                    id="search"
                                    name="search"
                                    class="admin-form-control"
                                    placeholder="Tracking ID, title, address or citizen..."
                                    value="<?= mcE($search) ?>"
                                >

                            </div>

                        </div>


                        <!-- STATUS -->

                        <div class="admin-form-group">

                            <label for="status">

                                Complaint Status

                            </label>

                            <select name="status"
                                    id="status"
                                    class="admin-form-control">

                                <option value="">

                                    All Statuses

                                </option>

                                <?php foreach ($allowedStatuses as $item): ?>

                                    <option value="<?= mcE($item) ?>"
                                        <?= $status === $item ? 'selected' : '' ?>>

                                        <?= mcE(mcLabel($item)) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- PRIORITY -->

                        <div class="admin-form-group">

                            <label for="priority">

                                Priority

                            </label>

                            <select name="priority"
                                    id="priority"
                                    class="admin-form-control">

                                <option value="">

                                    All Priorities

                                </option>

                                <?php foreach ($allowedPriorities as $item): ?>

                                    <option value="<?= mcE($item) ?>"
                                        <?= $priority === $item ? 'selected' : '' ?>>

                                        <?= mcE(mcLabel($item)) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- CATEGORY -->

                        <div class="admin-form-group">

                            <label for="category">

                                Category

                            </label>

                            <select name="category"
                                    id="category"
                                    class="admin-form-control">

                                <option value="">

                                    All Categories

                                </option>

                                <?php foreach ($categories as $category): ?>

                                    <option value="<?= (int) $category['category_id'] ?>"
                                        <?= $categoryId === (int) $category['category_id']
                                            ? 'selected'
                                            : '' ?>>

                                        <?= mcE($category['category_name']) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- DEPARTMENT -->

                        <div class="admin-form-group">

                            <label for="department">

                                Department

                            </label>

                            <select name="department"
                                    id="department"
                                    class="admin-form-control">

                                <option value="">

                                    All Departments

                                </option>

                                <?php foreach ($departments as $department): ?>

                                    <option value="<?= (int) $department['department_id'] ?>"
                                        <?= $departmentId === (int) $department['department_id']
                                            ? 'selected'
                                            : '' ?>>

                                        <?= mcE($department['department_name']) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                    </div>


                    <!-- FILTER BUTTONS -->

                    <div class="mc-filter-actions">

                        <button type="submit"
                                class="admin-btn admin-btn-primary">

                            <i class="fa-solid fa-filter"></i>

                            Apply Filters

                        </button>

                        <a href="<?= BASE_URL ?>admin/manage_complaints.php"
                           class="admin-btn admin-btn-outline">

                            <i class="fa-solid fa-rotate-left"></i>

                            Reset

                        </a>

                    </div>

                </form>

            </div>


            <!-- COMPLAINT TABLE -->

            <div class="admin-table-card mc-table-card">

                <div class="mc-table-heading">

                    <div>

                        <h2>All Complaints</h2>

                        <p>

                            <?php if ($error): ?>

                                Complaint records unavailable.

                            <?php else: ?>

                                <?= number_format($totalRecords) ?>
                                matching complaint records

                            <?php endif; ?>

                        </p>

                    </div>

                    <span class="mc-record-count">

                        <i class="fa-solid fa-file-lines"></i>

                        <?= $error
                            ? '—'
                            : number_format($totalRecords) ?>

                        Records

                    </span>

                </div>


                <?php if ($error): ?>

                    <div class="admin-empty-state">

                        <div class="admin-empty-icon">

                            <i class="fa-solid fa-circle-exclamation"></i>

                        </div>

                        <h3>Unable to Load Complaints</h3>

                        <p>Please try refreshing this page.</p>

                    </div>

                <?php elseif (empty($complaints)): ?>

                    <div class="admin-empty-state">

                        <div class="admin-empty-icon">

                            <i class="fa-solid fa-folder-open"></i>

                        </div>

                        <h3>No Complaints Found</h3>

                        <p>

                            <?= $hasFilters
                                ? 'Try changing your search or filters.'
                                : 'Citizen complaints will appear here.' ?>

                        </p>

                        <?php if ($hasFilters): ?>

                            <a href="<?= BASE_URL ?>admin/manage_complaints.php"
                               class="admin-btn admin-btn-primary">

                                Clear Filters

                            </a>

                        <?php endif; ?>

                    </div>

                <?php else: ?>

                    <div class="admin-table-wrapper">

                        <table class="admin-table mc-table">

                            <thead>

                                <tr>

                                    <th>Tracking ID</th>

                                    <th>Complaint Details</th>

                                    <th>Citizen</th>

                                    <th>Department / Officer</th>

                                    <th>Priority</th>

                                    <th>Status</th>

                                    <th>Submitted On</th>

                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($complaints as $complaint): ?>

                                    <tr>


                                        <!-- TRACKING CODE -->

                                        <td data-label="Tracking ID">

                                            <div class="mc-tracking">

                                                <strong>

                                                    <?= mcE($complaint['tracking_code']) ?>

                                                </strong>

                                                <small>

                                                    ID: #<?= (int) $complaint['complaint_id'] ?>

                                                </small>

                                            </div>

                                        </td>


                                        <!-- COMPLAINT DETAILS -->

                                        <td data-label="Complaint">

                                            <div class="mc-complaint-info">

                                                <strong>

                                                    <?= mcE($complaint['title']) ?>

                                                </strong>

                                                <span class="mc-category">

                                                    <i class="fa-solid fa-tag"></i>

                                                    <?= mcE(
                                                        $complaint['category_name']
                                                        ?? 'Uncategorized'
                                                    ) ?>

                                                </span>

                                                <small>

                                                    <i class="fa-solid fa-location-dot"></i>

                                                    <?= mcE(
                                                        $complaint['address']
                                                        ?: 'Address not available'
                                                    ) ?>

                                                </small>

                                            </div>

                                        </td>


                                        <!-- CITIZEN -->

                                        <td data-label="Citizen">

                                            <div class="mc-citizen">

                                                <div class="mc-citizen-avatar">

                                                    <i class="fa-solid fa-user"></i>

                                                </div>

                                                <span>

                                                    <?= mcE(
                                                        $complaint['citizen_name']
                                                        ?? 'Unknown'
                                                    ) ?>

                                                </span>

                                            </div>

                                        </td>


                                        <!-- DEPARTMENT AND OFFICER -->

                                        <td data-label="Assignment">

                                            <div class="mc-assignment">

                                                <strong>

                                                    <?= mcE(
                                                        $complaint['department_name']
                                                        ?? 'Not Assigned'
                                                    ) ?>

                                                </strong>

                                                <small>

                                                    <i class="fa-solid fa-user-shield"></i>

                                                    <?= mcE(
                                                        $complaint['officer_name']
                                                        ?? 'No Officer Assigned'
                                                    ) ?>

                                                </small>

                                            </div>

                                        </td>


                                        <!-- PRIORITY -->

                                        <td data-label="Priority">

                                            <span class="admin-priority <?= mcE($complaint['priority']) ?>">

                                                <?= mcE(
                                                    mcLabel($complaint['priority'])
                                                ) ?>

                                            </span>

                                        </td>


                                        <!-- STATUS -->

                                        <td data-label="Status">

                                            <span class="admin-status <?= mcE($complaint['status']) ?>">

                                                <?= mcE(
                                                    mcLabel($complaint['status'])
                                                ) ?>

                                            </span>

                                        </td>


                                        <!-- DATE -->

                                        <td data-label="Submitted On">

                                            <div class="mc-date">

                                                <strong>

                                                    <?= date(
                                                        'd M Y',
                                                        strtotime($complaint['created_at'])
                                                    ) ?>

                                                </strong>

                                                <small>

                                                    <?= date(
                                                        'h:i A',
                                                        strtotime($complaint['created_at'])
                                                    ) ?>

                                                </small>

                                            </div>

                                        </td>


                                        <!-- ACTION -->

                                        <td data-label="Action">

                                            <a href="<?= BASE_URL ?>admin/view_complaint.php?id=<?= (int) $complaint['complaint_id'] ?>"
                                               class="mc-view-btn">

                                                <i class="fa-solid fa-eye"></i>

                                                View

                                            </a>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>


                    <!-- PAGINATION -->

                    <div class="mc-pagination-wrapper">

                        <p>

                            Showing

                            <strong><?= $offset + 1 ?></strong>

                            to

                            <strong>
                                <?= min(
                                    $offset + $limit,
                                    $totalRecords
                                ) ?>
                            </strong>

                            of

                            <strong><?= number_format($totalRecords) ?></strong>

                            complaints

                        </p>

                        <?php if ($totalPages > 1): ?>

                            <nav class="admin-pagination"
                                 aria-label="Complaint pages">

                                <?php if ($page > 1): ?>

                                    <a href="<?= mcE(mcPageUrl($page - 1)) ?>"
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

                                    <a href="<?= mcE(mcPageUrl(1)) ?>">

                                        1

                                    </a>

                                    <?php if ($startPage > 2): ?>

                                        <span>...</span>

                                    <?php endif; ?>

                                <?php endif; ?>


                                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                    <a href="<?= mcE(mcPageUrl($i)) ?>"
                                       class="<?= $page === $i ? 'active' : '' ?>"
                                       <?= $page === $i ? 'aria-current="page"' : '' ?>>

                                        <?= $i ?>

                                    </a>

                                <?php endfor; ?>


                                <?php if ($endPage < $totalPages): ?>

                                    <?php if ($endPage < $totalPages - 1): ?>

                                        <span>...</span>

                                    <?php endif; ?>

                                    <a href="<?= mcE(mcPageUrl($totalPages)) ?>">

                                        <?= $totalPages ?>

                                    </a>

                                <?php endif; ?>


                                <?php if ($page < $totalPages): ?>

                                    <a href="<?= mcE(mcPageUrl($page + 1)) ?>"
                                       aria-label="Next page">

                                        <i class="fa-solid fa-chevron-right"></i>

                                    </a>

                                <?php endif; ?>

                            </nav>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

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