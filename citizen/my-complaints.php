<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('citizen');

$userId = (int) $_SESSION['user_id'];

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

function mcInput($value)
{
    return is_string($value) ? trim($value) : '';
}

function mcLabel($value)
{
    return ucwords(str_replace('_', ' ', $value));
}

// ========================================
// SEARCH AND FILTERS
// ========================================

$search = mcInput($_GET['search'] ?? '');
$status = mcInput($_GET['status'] ?? '');
$priority = mcInput($_GET['priority'] ?? '');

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
// PAGINATION
// ========================================

$page = filter_var(
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT
);

$page = max(1, (int) $page);

$limit = 10;
$totalPages = 1;
$totalRecords = 0;
$offset = 0;

$complaints = [];
$error = '';

$stats = [
    'total' => 0,
    'pending' => 0,
    'in_progress' => 0,
    'resolved' => 0
];

// ========================================
// DATABASE QUERIES
// ========================================

try {

    // Overall Complaint Statistics

    $statsStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,

            COALESCE(SUM(
                CASE
                    WHEN status IN ('pending', 'verified')
                    THEN 1 ELSE 0
                END
            ), 0) AS pending,

            COALESCE(SUM(
                CASE
                    WHEN status IN (
                        'assigned',
                        'in_progress',
                        'reopened'
                    )
                    THEN 1 ELSE 0
                END
            ), 0) AS in_progress,

            COALESCE(SUM(
                CASE
                    WHEN status IN ('resolved', 'closed')
                    THEN 1 ELSE 0
                END
            ), 0) AS resolved

        FROM complaints

        WHERE user_id = :user_id
    ");

    $statsStmt->execute([
        ':user_id' => $userId
    ]);

    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    // ========================================
    // BUILD FILTER CONDITIONS
    // ========================================

    $where = " WHERE c.user_id = :user_id";

    $params = [
        ':user_id' => $userId
    ];

    if ($search !== '') {

        $where .= "
            AND (
                c.title LIKE :search_title
                OR c.tracking_code LIKE :search_tracking
            )
        ";

        $params[':search_title'] = '%' . $search . '%';

        $params[':search_tracking'] = '%' . $search . '%';
    }

    if ($status !== '') {

        $where .= " AND c.status = :status";

        $params[':status'] = $status;
    }

    if ($priority !== '') {

        $where .= " AND c.priority = :priority";

        $params[':priority'] = $priority;
    }

    // ========================================
    // COUNT FILTERED RECORDS
    // ========================================

    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM complaints c
        $where
    ");

    $countStmt->execute($params);

    $totalRecords = (int) $countStmt->fetchColumn();

    $totalPages = max(
        1,
        (int) ceil($totalRecords / $limit)
    );

    $page = min($page, $totalPages);

    $offset = ($page - 1) * $limit;

    // ========================================
    // FETCH COMPLAINTS
    // ========================================

    $sql = "
        SELECT
            c.complaint_id,
            c.tracking_code,
            c.title,
            c.priority,
            c.status,
            c.created_at,
            cat.category_name,

            EXISTS (
                SELECT 1
                FROM feedback f
                WHERE f.complaint_id = c.complaint_id
                AND f.user_id = c.user_id
            ) AS has_feedback

        FROM complaints c

        LEFT JOIN categories cat
            ON c.category_id = cat.category_id

        $where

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
            $key === ':user_id'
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

    error_log(
        'My Complaints Error: ' . $e->getMessage()
    );

    $error = 'Unable to load complaints. Please try again.';
}

// ========================================
// PAGINATION URL
// ========================================

function mcPageUrl($page, $search, $status, $priority)
{
    return BASE_URL . 'citizen/my-complaints.php?' .
        http_build_query([
            'search' => $search,
            'status' => $status,
            'priority' => $priority,
            'page' => $page
        ]);
}

$hasFilters = (
    $search !== '' ||
    $status !== '' ||
    $priority !== ''
);

$statCards = [

    [
        'label' => 'Total Complaints',
        'value' => $stats['total'],
        'icon' => 'fa-clipboard-list',
        'color' => 'blue',
        'description' => 'All submitted reports'
    ],

    [
        'label' => 'Pending',
        'value' => $stats['pending'],
        'icon' => 'fa-clock',
        'color' => 'orange',
        'description' => 'Awaiting assignment'
    ],

    [
        'label' => 'In Progress',
        'value' => $stats['in_progress'],
        'icon' => 'fa-spinner',
        'color' => 'purple',
        'description' => 'Active complaints'
    ],

    [
        'label' => 'Resolved',
        'value' => $stats['resolved'],
        'icon' => 'fa-circle-check',
        'color' => 'green',
        'description' => 'Completed complaints'
    ]

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Complaints | SmartCity Connect</title>

    <!-- Common Citizen CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/citizen-layout.css">

    <!-- Page Specific CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/my-complaints.css">

    <!-- Font Awesome -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body class="citizen-body">

<div class="citizen-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="citizen-main">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="citizen-content">

            <!-- Breadcrumb -->

            <div class="mc-breadcrumb">

                <a href="<?= BASE_URL ?>citizen/dashboard.php">

                    <i class="fa-solid fa-house"></i>

                    Dashboard

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>My Complaints</span>

            </div>

            <!-- Page Heading -->

            <div class="mc-heading">

                <div>

                    <h2>My Complaints</h2>

                    <p>
                        View, manage and track all your reported city problems.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>citizen/report-complaint.php"
                   class="citizen-btn citizen-btn-primary">

                    <i class="fa-solid fa-plus"></i>

                    Report New Problem

                </a>

            </div>

            <!-- Error Alert -->

            <?php if ($error !== ''): ?>

                <div class="citizen-alert citizen-alert-error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= mcE($error) ?>

                </div>

            <?php endif; ?>

            <!-- ========================================
                 STATISTICS CARDS
            ========================================= -->

            <div class="mc-stats-grid">

                <?php foreach ($statCards as $card): ?>

                    <div class="mc-stat-card">

                        <div class="mc-stat-icon <?= mcE($card['color']) ?>">

                            <i class="fa-solid <?= mcE($card['icon']) ?>"></i>

                        </div>

                        <div class="mc-stat-info">

                            <p><?= mcE($card['label']) ?></p>

                            <h3><?= (int) $card['value'] ?></h3>

                            <small>
                                <?= mcE($card['description']) ?>
                            </small>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

            <!-- ========================================
                 SEARCH AND FILTER SECTION
            ========================================= -->

            <div class="mc-filter-card">

                <div class="mc-filter-heading">

                    <div class="mc-filter-icon">

                        <i class="fa-solid fa-filter"></i>

                    </div>

                    <div>

                        <h3>Search & Filter</h3>

                        <p>
                            Find complaints using the options below.
                        </p>

                    </div>

                </div>

                <form method="GET"
                      action="<?= BASE_URL ?>citizen/my-complaints.php"
                      class="mc-filter-form">

                    <!-- Search -->

                    <div class="mc-field">

                        <label for="search">
                            Search Complaint
                        </label>

                        <div class="mc-search-input">

                            <i class="fa-solid fa-magnifying-glass"></i>

                            <input type="text"
                                   id="search"
                                   name="search"
                                   placeholder="Title or tracking ID"
                                   value="<?= mcE($search) ?>">

                        </div>

                    </div>

                    <!-- Status -->

                    <div class="mc-field">

                        <label for="status">
                            Complaint Status
                        </label>

                        <select name="status" id="status">

                            <option value="">All Statuses</option>

                            <?php foreach ($allowedStatuses as $item): ?>

                                <option value="<?= mcE($item) ?>"
                                    <?= $status === $item
                                        ? 'selected' : '' ?>>

                                    <?= mcE(mcLabel($item)) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- Priority -->

                    <div class="mc-field">

                        <label for="priority">
                            Priority Level
                        </label>

                        <select name="priority" id="priority">

                            <option value="">All Priorities</option>

                            <?php foreach ($allowedPriorities as $item): ?>

                                <option value="<?= mcE($item) ?>"
                                    <?= $priority === $item
                                        ? 'selected' : '' ?>>

                                    <?= mcE(mcLabel($item)) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- Filter Buttons -->

                    <div class="mc-filter-actions">

                        <button type="submit"
                                class="citizen-btn citizen-btn-primary">

                            <i class="fa-solid fa-magnifying-glass"></i>

                            Search

                        </button>

                        <a href="<?= BASE_URL ?>citizen/my-complaints.php"
                           class="citizen-btn citizen-btn-outline">

                            <i class="fa-solid fa-rotate-left"></i>

                            Reset

                        </a>

                    </div>

                </form>

            </div>

            <!-- ========================================
                 COMPLAINT TABLE
            ========================================= -->

            <div class="mc-table-card">

                <div class="mc-table-heading">

                    <div>

                        <h3>Complaint History</h3>

                        <p>
                            View details and track complaint progress.
                        </p>

                    </div>

                    <span class="mc-record-count">

                        <?= $totalRecords ?> Records

                    </span>

                </div>

                <?php if ($error !== ''): ?>

                    <div class="mc-empty-state">

                        <div class="mc-empty-icon">

                            <i class="fa-solid fa-circle-exclamation"></i>

                        </div>

                        <h3>Unable to load complaints</h3>

                        <p>Please refresh the page and try again.</p>

                    </div>

                <?php elseif (!empty($complaints)): ?>

                    <div class="mc-table-wrapper">

                        <table class="mc-table">

                            <thead>

                                <tr>

                                    <th>Tracking ID</th>

                                    <th>Complaint Details</th>

                                    <th>Priority</th>

                                    <th>Status</th>

                                    <th>Submitted Date</th>

                                    <th>Actions</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($complaints as $complaint): ?>

                                    <tr>

                                        <!-- Tracking ID -->

                                        <td data-label="Tracking ID">

                                            <span class="mc-tracking-id">

                                                <?= mcE($complaint['tracking_code']) ?>

                                            </span>

                                        </td>

                                        <!-- Complaint Details -->

                                        <td data-label="Complaint">

                                            <div class="mc-complaint-info">

                                                <div class="mc-complaint-icon">

                                                    <i class="fa-solid fa-file-lines"></i>

                                                </div>

                                                <div class="mc-complaint-text">

                                                    <strong>

                                                        <?= mcE($complaint['title']) ?>

                                                    </strong>

                                                    <span>

                                                        <?= mcE(
                                                            $complaint['category_name']
                                                            ?? 'Uncategorized'
                                                        ) ?>

                                                    </span>

                                                </div>

                                            </div>

                                        </td>

                                        <!-- Priority -->

                                        <td data-label="Priority">

                                            <span class="mc-priority <?= mcE($complaint['priority']) ?>">

                                                <i class="fa-solid fa-circle"></i>

                                                <?= mcE(
                                                    mcLabel($complaint['priority'])
                                                ) ?>

                                            </span>

                                        </td>

                                        <!-- Status -->

                                        <td data-label="Status">

                                            <span class="citizen-status <?= mcE($complaint['status']) ?>">

                                                <?= mcE(
                                                    mcLabel($complaint['status'])
                                                ) ?>

                                            </span>

                                        </td>

                                        <!-- Date -->

                                        <td data-label="Submitted Date">

                                            <div class="mc-date">

                                                <strong>

                                                    <?= mcE(date(
                                                        'd M Y',
                                                        strtotime($complaint['created_at'])
                                                    )) ?>

                                                </strong>

                                                <span>

                                                    <?= mcE(date(
                                                        'h:i A',
                                                        strtotime($complaint['created_at'])
                                                    )) ?>

                                                </span>

                                            </div>

                                        </td>

                                        <!-- Actions -->

                                        <td data-label="Actions">

                                            <div class="mc-actions">

                                                <!-- View Details -->

                                                <a href="<?= BASE_URL ?>citizen/view-complaint.php?id=<?= (int) $complaint['complaint_id'] ?>"
                                                   class="mc-action-btn mc-view-btn"
                                                   title="View complaint details">

                                                    <i class="fa-regular fa-eye"></i>

                                                    <span>View</span>

                                                </a>

                                                <!-- Track Complaint -->

                                                <a href="<?= BASE_URL ?>citizen/track-complaint.php?tracking_code=<?= rawurlencode($complaint['tracking_code']) ?>"
                                                   class="mc-action-btn mc-track-btn"
                                                   title="Track complaint">

                                                    <i class="fa-solid fa-location-crosshairs"></i>

                                                    <span>Track</span>

                                                </a>

                                                <!-- Feedback -->

                                                <?php if ($complaint['status'] === 'resolved'): ?>

                                                    <a href="<?= BASE_URL ?>citizen/complaint-feedback.php?id=<?= (int) $complaint['complaint_id'] ?>"
                                                       class="mc-action-btn mc-feedback-btn">

                                                        <i class="fa-regular fa-star"></i>

                                                        <span>

                                                            <?= (int) $complaint['has_feedback'] === 1
                                                                ? 'Feedback'
                                                                : 'Rate' ?>

                                                        </span>

                                                    </a>

                                                <?php endif; ?>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                    <!-- ========================================
                         PAGINATION
                    ========================================= -->

                    <div class="mc-pagination">

                        <p class="mc-pagination-info">

                            Showing

                            <strong><?= $offset + 1 ?></strong>

                            to

                            <strong>
                                <?= min($offset + $limit, $totalRecords) ?>
                            </strong>

                            of

                            <strong><?= $totalRecords ?></strong>

                            complaints

                        </p>

                        <?php if ($totalPages > 1): ?>

                            <nav class="mc-pagination-links"
                                 aria-label="Complaint pages">

                                <!-- Previous -->

                                <?php if ($page > 1): ?>

                                    <a href="<?= mcE(mcPageUrl(
                                        $page - 1,
                                        $search,
                                        $status,
                                        $priority
                                    )) ?>"
                                       aria-label="Previous page">

                                        <i class="fa-solid fa-chevron-left"></i>

                                    </a>

                                <?php else: ?>

                                    <span class="mc-disabled">

                                        <i class="fa-solid fa-chevron-left"></i>

                                    </span>

                                <?php endif; ?>

                                <!-- Page Numbers -->

                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                ?>

                                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                    <?php if ($i === $page): ?>

                                        <span class="mc-active"
                                              aria-current="page">

                                            <?= $i ?>

                                        </span>

                                    <?php else: ?>

                                        <a href="<?= mcE(mcPageUrl(
                                            $i,
                                            $search,
                                            $status,
                                            $priority
                                        )) ?>">

                                            <?= $i ?>

                                        </a>

                                    <?php endif; ?>

                                <?php endfor; ?>

                                <!-- Next -->

                                <?php if ($page < $totalPages): ?>

                                    <a href="<?= mcE(mcPageUrl(
                                        $page + 1,
                                        $search,
                                        $status,
                                        $priority
                                    )) ?>"
                                       aria-label="Next page">

                                        <i class="fa-solid fa-chevron-right"></i>

                                    </a>

                                <?php else: ?>

                                    <span class="mc-disabled">

                                        <i class="fa-solid fa-chevron-right"></i>

                                    </span>

                                <?php endif; ?>

                            </nav>

                        <?php endif; ?>

                    </div>

                <?php else: ?>

                    <!-- Empty State -->

                    <div class="mc-empty-state">

                        <div class="mc-empty-icon">

                            <i class="fa-solid fa-clipboard-list"></i>

                        </div>

                        <?php if ($hasFilters): ?>

                            <h3>No matching complaints found</h3>

                            <p>
                                Try changing your search or filter options.
                            </p>

                            <a href="<?= BASE_URL ?>citizen/my-complaints.php"
                               class="citizen-btn citizen-btn-outline">

                                <i class="fa-solid fa-rotate-left"></i>

                                Clear Filters

                            </a>

                        <?php else: ?>

                            <h3>No complaints yet</h3>

                            <p>
                                You have not submitted any complaints.
                                Report your first city problem today.
                            </p>

                            <a href="<?= BASE_URL ?>citizen/report-complaint.php"
                               class="citizen-btn citizen-btn-primary">

                                <i class="fa-solid fa-plus"></i>

                                Report a Problem

                            </a>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </div>

            <!-- Help Banner -->

            <div class="mc-help-banner">

                <div class="mc-help-icon">

                    <i class="fa-solid fa-headset"></i>

                </div>

                <div class="mc-help-text">

                    <h4>Need help with your complaint?</h4>

                    <p>
                        Contact our support team for further assistance.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>contact.php"
                   class="citizen-btn citizen-btn-outline">

                    Contact Support

                    <i class="fa-solid fa-arrow-right"></i>

                </a>

            </div>

            <!-- Footer -->

            <footer class="mc-footer">

                &copy; <?= date('Y') ?> SmartCity Connect.
                All rights reserved.

            </footer>

        </section>

    </main>

</div>

<script src="<?= BASE_URL ?>assets/js/citizen-layout.js"></script>

</body>

</html>