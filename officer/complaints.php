<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('officer');

$officerId = (int) $_SESSION['user_id'];

// ========================================
// HELPER FUNCTIONS
// ========================================

function ocE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function ocLabel($value)
{
    return ucwords(
        str_replace('_', ' ', (string) $value)
    );
}

function ocInput($key)
{
    $value = $_GET[$key] ?? '';

    return is_string($value)
        ? trim($value)
        : '';
}

// ========================================
// ALLOWED FILTERS
// ========================================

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

// ========================================
// SEARCH AND FILTERS
// ========================================

$search = substr(ocInput('search'), 0, 100);

$status = ocInput('status');

$priority = ocInput('priority');

$categoryId = filter_var(
    ocInput('category_id'),
    FILTER_VALIDATE_INT
);

$categoryId = ($categoryId && $categoryId > 0)
    ? $categoryId
    : 0;

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

if (!in_array($priority, $allowedPriorities, true)) {
    $priority = '';
}

// ========================================
// PAGINATION
// ========================================

$page = filter_var(
    ocInput('page'),
    FILTER_VALIDATE_INT
);

$page = ($page && $page > 0) ? $page : 1;

$perPage = 10;

$totalRows = 0;

$totalPages = 1;

$offset = 0;

// ========================================
// INITIAL VARIABLES
// ========================================

$stats = [
    'total' => 0,
    'pending' => 0,
    'in_progress' => 0,
    'resolved' => 0
];

$categories = [];

$complaints = [];

$error = '';

// ========================================
// FETCH DATABASE INFORMATION
// ========================================

try {

    // ========================================
    // COMPLAINT STATISTICS
    // ========================================

    $statsStmt = $pdo->prepare("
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

    $statsStmt->execute([$officerId]);

    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    // ========================================
    // FETCH ASSIGNED COMPLAINT CATEGORIES
    // ========================================

    $categoryStmt = $pdo->prepare("
        SELECT DISTINCT
            cat.category_id,
            cat.category_name

        FROM categories cat

        INNER JOIN complaints c
            ON c.category_id = cat.category_id

        WHERE c.assigned_officer_id = ?

        ORDER BY cat.category_name ASC
    ");

    $categoryStmt->execute([$officerId]);

    $categories = $categoryStmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    // ========================================
    // BUILD FILTER CONDITIONS
    // ========================================

    $where = [
        'c.assigned_officer_id = :officer_id'
    ];

    $params = [
        ':officer_id' => $officerId
    ];

    // Search

    if ($search !== '') {

        $where[] = "(
            c.title LIKE :search_title
            OR c.tracking_code LIKE :search_code
            OR CAST(c.complaint_id AS CHAR) LIKE :search_id
        )";

        $term = '%' . $search . '%';

        $params[':search_title'] = $term;

        $params[':search_code'] = $term;

        $params[':search_id'] = $term;
    }

    // Status Filter

    if ($status !== '') {

        $where[] = 'c.status = :status';

        $params[':status'] = $status;
    }

    // Priority Filter

    if ($priority !== '') {

        $where[] = 'c.priority = :priority';

        $params[':priority'] = $priority;
    }

    // Category Filter

    if ($categoryId > 0) {

        $where[] = 'c.category_id = :category_id';

        $params[':category_id'] = $categoryId;
    }

    $whereSql = implode(' AND ', $where);

    // ========================================
    // COUNT FILTERED COMPLAINTS
    // ========================================

    $countStmt = $pdo->prepare("
        SELECT COUNT(*)

        FROM complaints c

        WHERE $whereSql
    ");

    $countStmt->execute($params);

    $totalRows = (int) $countStmt->fetchColumn();

    $totalPages = max(
        1,
        (int) ceil($totalRows / $perPage)
    );

    $page = min($page, $totalPages);

    $offset = ($page - 1) * $perPage;

    // ========================================
    // FETCH ASSIGNED COMPLAINTS
    // ========================================

    $sql = "
        SELECT

            c.complaint_id,
            c.tracking_code,
            c.title,
            c.priority,
            c.status,
            c.created_at,
            c.city,

            cat.category_name,

            u.name AS citizen_name

        FROM complaints c

        LEFT JOIN categories cat
            ON c.category_id = cat.category_id

        LEFT JOIN users u
            ON c.user_id = u.user_id

        WHERE $whereSql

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
        $perPage,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':offset',
        $offset,
        PDO::PARAM_INT
    );

    $stmt->execute();

    $complaints = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    error_log(
        'Officer Complaints: ' . $e->getMessage()
    );

    $error = 'Unable to load assigned complaints.';
}

// ========================================
// PAGINATION URL
// ========================================

function ocPageUrl($pageNumber)
{
    global $search, $status, $priority, $categoryId;

    return BASE_URL . 'officer/complaints.php?' .
        http_build_query([
            'search' => $search,
            'status' => $status,
            'priority' => $priority,
            'category_id' => $categoryId,
            'page' => $pageNumber
        ]);
}

$hasFilters =
    $search !== '' ||
    $status !== '' ||
    $priority !== '' ||
    $categoryId > 0;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Complaints | SmartCity Connect</title>

    <!-- Common Layout CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/officer-layout.css">

    <!-- Page CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/officer-complaints.css">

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

            <div class="oc-breadcrumb">

                <a href="<?= BASE_URL ?>officer/dashboard.php">

                    <i class="fa-solid fa-house"></i>

                    Dashboard

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>My Complaints</span>

            </div>

            <!-- ========================================
                 PAGE HEADING
            ========================================= -->

            <div class="oc-page-heading">

                <div>

                    <div class="oc-page-label">

                        <i class="fa-solid fa-clipboard-list"></i>

                        COMPLAINT MANAGEMENT

                    </div>

                    <h2>My Assigned Complaints</h2>

                    <p>

                        View, manage and update complaints
                        assigned to you by the administrator.

                    </p>

                </div>

                <a href="<?= BASE_URL ?>officer/dashboard.php"
                   class="officer-btn officer-btn-outline">

                    <i class="fa-solid fa-arrow-left"></i>

                    Dashboard

                </a>

            </div>

            <!-- Error Message -->

            <?php if ($error !== ''): ?>

                <div class="officer-alert error"
                     role="alert">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= ocE($error) ?>

                </div>

            <?php endif; ?>

            <!-- ========================================
                 STATISTICS CARDS
            ========================================= -->

            <div class="oc-stats-grid">

                <div class="oc-stat-card">

                    <div class="oc-stat-icon green">

                        <i class="fa-solid fa-clipboard-list"></i>

                    </div>

                    <div class="oc-stat-info">

                        <p>Total Assigned</p>

                        <h3><?= (int) $stats['total'] ?></h3>

                        <small>All assigned complaints</small>

                    </div>

                </div>

                <div class="oc-stat-card">

                    <div class="oc-stat-icon orange">

                        <i class="fa-solid fa-hourglass-half"></i>

                    </div>

                    <div class="oc-stat-info">

                        <p>Pending Tasks</p>

                        <h3><?= (int) $stats['pending'] ?></h3>

                        <small>Waiting for action</small>

                    </div>

                </div>

                <div class="oc-stat-card">

                    <div class="oc-stat-icon blue">

                        <i class="fa-solid fa-spinner"></i>

                    </div>

                    <div class="oc-stat-info">

                        <p>In Progress</p>

                        <h3><?= (int) $stats['in_progress'] ?></h3>

                        <small>Currently being handled</small>

                    </div>

                </div>

                <div class="oc-stat-card">

                    <div class="oc-stat-icon teal">

                        <i class="fa-solid fa-circle-check"></i>

                    </div>

                    <div class="oc-stat-info">

                        <p>Resolved</p>

                        <h3><?= (int) $stats['resolved'] ?></h3>

                        <small>Successfully completed</small>

                    </div>

                </div>

            </div>

            <!-- ========================================
                 SEARCH AND FILTERS
            ========================================= -->

            <div class="oc-card oc-filter-card">

                <div class="oc-card-header">

                    <div>

                        <h3>

                            <i class="fa-solid fa-filter"></i>

                            Search & Filters

                        </h3>

                        <p>Find specific complaints quickly.</p>

                    </div>

                    <?php if ($hasFilters): ?>

                        <a href="<?= BASE_URL ?>officer/complaints.php"
                           class="oc-clear-link">

                            <i class="fa-solid fa-rotate-left"></i>

                            Clear Filters

                        </a>

                    <?php endif; ?>

                </div>

                <form method="GET"
                      action="<?= BASE_URL ?>officer/complaints.php"
                      class="oc-filter-form">

                    <div class="oc-filter-grid">

                        <!-- Search -->

                        <div class="oc-form-group">

                            <label for="search">

                                Search Complaint

                            </label>

                            <div class="oc-search-input">

                                <i class="fa-solid fa-magnifying-glass"></i>

                                <input type="text"
                                       name="search"
                                       id="search"
                                       maxlength="100"
                                       placeholder="Tracking ID or title..."
                                       value="<?= ocE($search) ?>">

                            </div>

                        </div>

                        <!-- Status -->

                        <div class="oc-form-group">

                            <label for="status">Status</label>

                            <select name="status" id="status">

                                <option value="">All Statuses</option>

                                <?php foreach ($allowedStatuses as $item): ?>

                                    <option value="<?= ocE($item) ?>"
                                        <?= $status === $item ? 'selected' : '' ?>>

                                        <?= ocE(ocLabel($item)) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <!-- Priority -->

                        <div class="oc-form-group">

                            <label for="priority">Priority</label>

                            <select name="priority" id="priority">

                                <option value="">All Priorities</option>

                                <?php foreach ($allowedPriorities as $item): ?>

                                    <option value="<?= ocE($item) ?>"
                                        <?= $priority === $item ? 'selected' : '' ?>>

                                        <?= ocE(ocLabel($item)) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <!-- Category -->

                        <div class="oc-form-group">

                            <label for="category_id">Category</label>

                            <select name="category_id"
                                    id="category_id">

                                <option value="">All Categories</option>

                                <?php foreach ($categories as $category): ?>

                                    <option value="<?= (int) $category['category_id'] ?>"
                                        <?= $categoryId === (int) $category['category_id']
                                            ? 'selected'
                                            : '' ?>>

                                        <?= ocE($category['category_name']) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <!-- Filter Button -->

                        <div class="oc-filter-action">

                            <button type="submit"
                                    class="officer-btn officer-btn-primary">

                                <i class="fa-solid fa-filter"></i>

                                Apply Filters

                            </button>

                        </div>

                    </div>

                </form>

            </div>

            <!-- ========================================
                 COMPLAINTS TABLE
            ========================================= -->

            <div class="oc-card oc-complaints-card">

                <div class="oc-card-header">

                    <div>

                        <h3>

                            <i class="fa-solid fa-list-check"></i>

                            Assigned Complaints

                        </h3>

                        <p>Manage your complaint records.</p>

                    </div>

                    <div class="oc-result-count">

                        <?= $totalRows ?> Complaints

                    </div>

                </div>

                <?php if (!empty($complaints)): ?>

                    <div class="officer-table-wrapper">

                        <table class="officer-table oc-table">

                            <thead>

                                <tr>

                                    <th>Tracking ID</th>

                                    <th>Complaint Details</th>

                                    <th>Citizen</th>

                                    <th>Priority</th>

                                    <th>Status</th>

                                    <th>Reported Date</th>

                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                            <?php foreach ($complaints as $complaint): ?>

                                <tr>

                                    <!-- Tracking ID -->

                                    <td data-label="Tracking ID">

                                        <span class="oc-tracking-code">

                                            <?= ocE($complaint['tracking_code']) ?>

                                        </span>

                                    </td>

                                    <!-- Complaint Details -->

                                    <td data-label="Complaint">

                                        <div class="oc-complaint-info">

                                            <strong>

                                                <?= ocE($complaint['title']) ?>

                                            </strong>

                                            <span class="oc-category">

                                                <i class="fa-solid fa-tag"></i>

                                                <?= ocE(
                                                    $complaint['category_name']
                                                    ?? 'Uncategorized'
                                                ) ?>

                                            </span>

                                            <?php if (!empty($complaint['city'])): ?>

                                                <small>

                                                    <i class="fa-solid fa-location-dot"></i>

                                                    <?= ocE($complaint['city']) ?>

                                                </small>

                                            <?php endif; ?>

                                        </div>

                                    </td>

                                    <!-- Citizen -->

                                    <td data-label="Citizen">

                                        <div class="oc-citizen-info">

                                            <div class="oc-citizen-avatar">

                                                <i class="fa-solid fa-user"></i>

                                            </div>

                                            <span>

                                                <?= ocE(
                                                    $complaint['citizen_name']
                                                    ?? 'Citizen'
                                                ) ?>

                                            </span>

                                        </div>

                                    </td>

                                    <!-- Priority -->

                                    <td data-label="Priority">

                                        <span class="officer-priority <?= ocE($complaint['priority']) ?>">

                                            <?= ocE(
                                                ocLabel($complaint['priority'])
                                            ) ?>

                                        </span>

                                    </td>

                                    <!-- Status -->

                                    <td data-label="Status">

                                        <span class="officer-status <?= ocE($complaint['status']) ?>">

                                            <?= ocE(
                                                ocLabel($complaint['status'])
                                            ) ?>

                                        </span>

                                    </td>

                                    <!-- Reported Date -->

                                    <td data-label="Reported Date">

                                        <div class="oc-date">

                                            <strong>

                                                <?= ocE(date(
                                                    'd M Y',
                                                    strtotime($complaint['created_at'])
                                                )) ?>

                                            </strong>

                                            <small>

                                                <?= ocE(date(
                                                    'h:i A',
                                                    strtotime($complaint['created_at'])
                                                )) ?>

                                            </small>

                                        </div>

                                    </td>

                                    <!-- Action -->

                                    <td data-label="Action">

                                        <a href="<?= BASE_URL ?>officer/view-complaint.php?id=<?= (int) $complaint['complaint_id'] ?>"
                                           class="oc-view-btn">

                                            <i class="fa-regular fa-eye"></i>

                                            View

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <!-- ========================================
                         PAGINATION
                    ========================================= -->

                    <div class="oc-pagination">

                        <div class="oc-pagination-info">

                            Showing <?= $offset + 1 ?>

                            to <?= min(
                                $offset + $perPage,
                                $totalRows
                            ) ?>

                            of <?= $totalRows ?> complaints

                        </div>

                        <?php if ($totalPages > 1): ?>

                            <nav class="oc-pagination-links"
                                 aria-label="Complaint pages">

                                <?php if ($page > 1): ?>

                                    <a href="<?= ocE(ocPageUrl($page - 1)) ?>"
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

                                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                    <a href="<?= ocE(ocPageUrl($i)) ?>"
                                       class="<?= $page === $i ? 'active' : '' ?>"
                                       <?= $page === $i ? 'aria-current="page"' : '' ?>>

                                        <?= $i ?>

                                    </a>

                                <?php endfor; ?>

                                <?php if ($page < $totalPages): ?>

                                    <a href="<?= ocE(ocPageUrl($page + 1)) ?>"
                                       aria-label="Next page">

                                        <i class="fa-solid fa-chevron-right"></i>

                                    </a>

                                <?php endif; ?>

                            </nav>

                        <?php endif; ?>

                    </div>

                <?php else: ?>

                    <!-- Empty State -->

                    <div class="officer-empty-state">

                        <div class="officer-empty-icon">

                            <i class="fa-solid <?= $error !== ''
                                ? 'fa-circle-exclamation'
                                : 'fa-clipboard-list' ?>"></i>

                        </div>

                        <h3>

                            <?= $error !== ''
                                ? 'Unable to Load Complaints'
                                : 'No Complaints Found' ?>

                        </h3>

                        <p>

                            <?php if ($error !== ''): ?>

                                Please refresh the page and try again.

                            <?php elseif ($hasFilters): ?>

                                No complaints match your selected filters.

                            <?php else: ?>

                                Complaints assigned by the administrator
                                will appear here.

                            <?php endif; ?>

                        </p>

                        <?php if ($hasFilters): ?>

                            <a href="<?= BASE_URL ?>officer/complaints.php"
                               class="officer-btn officer-btn-primary">

                                <i class="fa-solid fa-rotate-left"></i>

                                Clear Filters

                            </a>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </div>

            <!-- ========================================
                 INFORMATION CARD
            ========================================= -->

            <div class="oc-information-card">

                <div class="oc-information-icon">

                    <i class="fa-solid fa-circle-info"></i>

                </div>

                <div>

                    <h4>Complaint Management Guidelines</h4>

                    <p>

                        Open a complaint to review its details,
                        check submitted evidence and update its
                        progress. Prioritize emergency and
                        high-priority complaints.

                    </p>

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

<script src="<?= BASE_URL ?>assets/js/officer-layout.js"></script>

</body>

</html>