<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');


// ========================================
// HELPER FUNCTIONS
// ========================================

function reportE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function reportJson($data)
{
    return json_encode(
        $data,
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_INVALID_UTF8_SUBSTITUTE
    );
}

function reportDate($value)
{
    if (!is_string($value) || $value === '') {
        return '';
    }

    $date = DateTime::createFromFormat('!Y-m-d', $value);

    return $date && $date->format('Y-m-d') === $value
        ? $value
        : '';
}

function reportLabel($value)
{
    return ucwords(str_replace('_', ' ', $value));
}

function reportRate($resolved, $total)
{
    return $total > 0
        ? round(($resolved / $total) * 100, 1)
        : 0;
}


// ========================================
// DATE FILTERS
// ========================================

$fromDate = reportDate($_GET['from_date'] ?? '');

$toDate = reportDate($_GET['to_date'] ?? '');

$filterError = '';

if (
    (!empty($_GET['from_date']) && !$fromDate) ||
    (!empty($_GET['to_date']) && !$toDate)
) {
    $filterError = 'Please enter valid dates.';
}

if ($fromDate && $toDate && $fromDate > $toDate) {

    $filterError = 'From date cannot be after To date.';

}

$where = " WHERE 1 = 1 ";

$params = [];

if ($fromDate !== '') {

    $where .= " AND c.created_at >= ? ";

    $params[] = $fromDate . ' 00:00:00';

}

if ($toDate !== '') {

    $where .= " AND c.created_at < DATE_ADD(?, INTERVAL 1 DAY) ";

    $params[] = $toDate;

}


// ========================================
// DEFAULT VALUES
// ========================================

$totalComplaints = 0;

$pendingComplaints = 0;

$activeComplaints = 0;

$resolvedComplaints = 0;

$rejectedComplaints = 0;

$resolutionRate = 0;

$pageError = '';

$departmentData = [];

$categoryData = [];

$recentComplaints = [];

$monthlyLabels = [];

$monthlyValues = [];

$monthlyResolved = [];

$statusCounts = [

    'pending' => 0,
    'verified' => 0,
    'assigned' => 0,
    'in_progress' => 0,
    'resolved' => 0,
    'rejected' => 0,
    'reopened' => 0,
    'closed' => 0

];

$priorityCounts = [

    'low' => 0,
    'medium' => 0,
    'high' => 0,
    'emergency' => 0

];


// ========================================
// LOAD REPORT DATA
// ========================================

try {

    if ($filterError !== '') {

        throw new RuntimeException($filterError);

    }


    // ========================================
    // CSV EXPORT
    // ========================================

    if (($_GET['export'] ?? '') === 'csv') {

        $stmt = $pdo->prepare("
            SELECT

                c.tracking_code,
                c.title,
                cat.category_name,
                d.department_name,
                u.name AS citizen_name,
                o.name AS officer_name,
                c.priority,
                c.status,
                c.created_at,
                c.resolved_at

            FROM complaints c

            LEFT JOIN categories cat
                ON cat.category_id = c.category_id

            LEFT JOIN departments d
                ON d.department_id = c.department_id

            LEFT JOIN users u
                ON u.user_id = c.user_id

            LEFT JOIN users o
                ON o.user_id = c.assigned_officer_id

            $where

            ORDER BY c.created_at DESC,
                     c.complaint_id DESC
        ");

        $stmt->execute($params);

        $filename = 'smartcity-report-' .
            date('Y-m-d') . '.csv';

        header('Content-Type: text/csv; charset=UTF-8');

        header(
            'Content-Disposition: attachment; filename="' .
            $filename . '"'
        );

        header('Cache-Control: no-store');

        $output = fopen('php://output', 'w');

        // UTF-8 BOM for Microsoft Excel

        fwrite($output, "\xEF\xBB\xBF");

        fputcsv($output, [

            'Tracking Code',
            'Complaint Title',
            'Category',
            'Department',
            'Citizen',
            'Officer',
            'Priority',
            'Status',
            'Created Date',
            'Resolved Date'

        ], ',', '"', '');

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

            $safeRow = [];

            foreach ($row as $value) {

                $value = (string) ($value ?? '');

                // Prevent spreadsheet formula injection

                if (preg_match('/^[\s]*[=+\-@]|^[\t\r\n]/u', $value)) {

                    $value = "'" . $value;

                }

                $safeRow[] = $value;

            }

            fputcsv($output, $safeRow, ',', '"', '');

        }

        fclose($output);

        exit;

    }


    // ========================================
    // COMPLAINT STATUS STATISTICS
    // ========================================

    $stmt = $pdo->prepare("
        SELECT c.status, COUNT(*) AS total

        FROM complaints c

        $where

        GROUP BY c.status
    ");

    $stmt->execute($params);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        if (array_key_exists($row['status'], $statusCounts)) {

            $statusCounts[$row['status']] =
                (int) $row['total'];

        }

    }

    $totalComplaints = array_sum($statusCounts);

    $pendingComplaints =
        $statusCounts['pending'] +
        $statusCounts['verified'];

    $activeComplaints =
        $statusCounts['assigned'] +
        $statusCounts['in_progress'] +
        $statusCounts['reopened'];

    $resolvedComplaints =
        $statusCounts['resolved'] +
        $statusCounts['closed'];

    $rejectedComplaints =
        $statusCounts['rejected'];

    $resolutionRate = reportRate(
        $resolvedComplaints,
        $totalComplaints
    );


    // ========================================
    // PRIORITY ANALYSIS
    // ========================================

    $stmt = $pdo->prepare("
        SELECT c.priority, COUNT(*) AS total

        FROM complaints c

        $where

        GROUP BY c.priority
    ");

    $stmt->execute($params);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        if (array_key_exists($row['priority'], $priorityCounts)) {

            $priorityCounts[$row['priority']] =
                (int) $row['total'];

        }

    }


    // ========================================
    // CATEGORY ANALYSIS
    // ========================================

    $stmt = $pdo->prepare("
        SELECT

            COALESCE(
                cat.category_name,
                'Uncategorized'
            ) AS category_name,

            COUNT(*) AS total,

            SUM(
                c.status IN ('resolved', 'closed')
            ) AS resolved

        FROM complaints c

        LEFT JOIN categories cat
            ON cat.category_id = c.category_id

        $where

        GROUP BY cat.category_id, cat.category_name

        ORDER BY total DESC
    ");

    $stmt->execute($params);

    $categoryData = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // ========================================
    // DEPARTMENT PERFORMANCE
    // ========================================

    $stmt = $pdo->prepare("
        SELECT

            COALESCE(
                d.department_name,
                'Unassigned Department'
            ) AS department_name,

            COUNT(*) AS total,

            SUM(
                c.status IN ('pending', 'verified')
            ) AS pending_count,

            SUM(
                c.status IN (
                    'assigned',
                    'in_progress',
                    'reopened'
                )
            ) AS active_count,

            SUM(
                c.status IN ('resolved', 'closed')
            ) AS resolved_count,

            SUM(
                c.status = 'rejected'
            ) AS rejected_count

        FROM complaints c

        LEFT JOIN departments d
            ON d.department_id = c.department_id

        $where

        GROUP BY d.department_id, d.department_name

        ORDER BY total DESC
    ");

    $stmt->execute($params);

    $departmentData = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // ========================================
    // MONTHLY COMPLAINT TRENDS
    // ========================================

    $trendEnd = new DateTime(
        $toDate ?: date('Y-m-d')
    );

    $trendEnd->modify('first day of this month');

    $trendStart = clone $trendEnd;

    $trendStart->modify('-11 months');

    if ($fromDate !== '') {

        $selectedStart = new DateTime($fromDate);

        $selectedStart->modify('first day of this month');

        if ($selectedStart > $trendStart) {

            $trendStart = $selectedStart;

        }

    }

    // If only a future start date is selected

    if ($trendStart > $trendEnd) {

        $trendEnd = clone $trendStart;

    }

    $trendLimit = clone $trendEnd;

    $trendLimit->modify('+1 month');

    $monthlyParams = $params;

    $monthlyParams[] = $trendStart->format('Y-m-d');

    $monthlyParams[] = $trendLimit->format('Y-m-d');

    $stmt = $pdo->prepare("
        SELECT

            DATE_FORMAT(
                c.created_at,
                '%Y-%m'
            ) AS month_key,

            COUNT(*) AS total,

            SUM(
                c.status IN ('resolved', 'closed')
            ) AS resolved

        FROM complaints c

        $where

        AND c.created_at >= ?

        AND c.created_at < ?

        GROUP BY DATE_FORMAT(c.created_at, '%Y-%m')

        ORDER BY month_key ASC
    ");

    $stmt->execute($monthlyParams);

    $monthlyMap = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        $monthlyMap[$row['month_key']] = $row;

    }

    $month = clone $trendStart;

    while ($month <= $trendEnd) {

        $key = $month->format('Y-m');

        $monthlyLabels[] = $month->format('M Y');

        $monthlyValues[] =
            (int) ($monthlyMap[$key]['total'] ?? 0);

        $monthlyResolved[] =
            (int) ($monthlyMap[$key]['resolved'] ?? 0);

        $month->modify('+1 month');

    }


    // ========================================
    // RECENT COMPLAINTS
    // ========================================

    $stmt = $pdo->prepare("
        SELECT

            c.complaint_id,
            c.tracking_code,
            c.title,
            c.priority,
            c.status,
            c.created_at,

            COALESCE(
                cat.category_name,
                'Uncategorized'
            ) AS category_name,

            COALESCE(
                d.department_name,
                'Unassigned'
            ) AS department_name

        FROM complaints c

        LEFT JOIN categories cat
            ON cat.category_id = c.category_id

        LEFT JOIN departments d
            ON d.department_id = c.department_id

        $where

        ORDER BY c.created_at DESC,
                 c.complaint_id DESC

        LIMIT 10
    ");

    $stmt->execute($params);

    $recentComplaints = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log($e->getMessage());

    $pageError = 'Unable to load reports. Please try again.';

} catch (RuntimeException $e) {

    $pageError = $e->getMessage();

}


// ========================================
// STATISTIC CARDS
// ========================================

$statCards = [

    [
        'title' => 'Total Complaints',
        'value' => $totalComplaints,
        'icon' => 'fa-clipboard-list',
        'color' => 'blue',
        'description' => 'All reported complaints'
    ],

    [
        'title' => 'Pending Complaints',
        'value' => $pendingComplaints,
        'icon' => 'fa-clock',
        'color' => 'orange',
        'description' => 'Pending and verified'
    ],

    [
        'title' => 'Active Complaints',
        'value' => $activeComplaints,
        'icon' => 'fa-spinner',
        'color' => 'purple',
        'description' => 'Assigned and ongoing'
    ],

    [
        'title' => 'Resolved Complaints',
        'value' => $resolvedComplaints,
        'icon' => 'fa-circle-check',
        'color' => 'green',
        'description' => 'Resolved and closed'
    ],

    [
        'title' => 'Rejected Complaints',
        'value' => $rejectedComplaints,
        'icon' => 'fa-circle-xmark',
        'color' => 'red',
        'description' => 'Rejected reports'
    ],

    [
        'title' => 'Resolution Rate',
        'value' => $resolutionRate . '%',
        'icon' => 'fa-chart-line',
        'color' => 'teal',
        'description' => 'Overall resolution performance'
    ]

];


// ========================================
// CHART DATA
// ========================================

$chartData = [

    'statusLabels' => array_map(
        'reportLabel',
        array_keys($statusCounts)
    ),

    'statusValues' => array_values($statusCounts),

    'priorityLabels' => array_map(
        'reportLabel',
        array_keys($priorityCounts)
    ),

    'priorityValues' => array_values($priorityCounts),

    'categoryLabels' => array_column(
        $categoryData,
        'category_name'
    ),

    'categoryValues' => array_map(
        'intval',
        array_column($categoryData, 'total')
    ),

    'monthlyLabels' => $monthlyLabels,

    'monthlyValues' => $monthlyValues,

    'monthlyResolved' => $monthlyResolved

];

$exportUrl = BASE_URL . 'admin/reports.php?' .
    http_build_query([

        'from_date' => $fromDate,
        'to_date' => $toDate,
        'export' => 'csv'

    ]);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Reports & Analytics | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/reports.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content rp-page">


            <!-- PAGE HEADER -->

            <div class="admin-page-header">

                <div>

                    <div class="rp-breadcrumb">

                        <a href="<?= BASE_URL ?>admin/dashboard.php">
                            Dashboard
                        </a>

                        <i class="fa-solid fa-chevron-right"></i>

                        <span>Reports & Analytics</span>

                    </div>

                    <h1>Reports & Analytics</h1>

                    <p>
                        Monitor complaint trends, municipal performance
                        and city service improvements.
                    </p>

                </div>

                <div class="admin-page-actions rp-page-actions">

                    <?php if (!$pageError): ?>

                        <button type="button"
                                id="printReport"
                                class="admin-btn admin-btn-outline">

                            <i class="fa-solid fa-print"></i>

                            Print

                        </button>

                        <a href="<?= reportE($exportUrl) ?>"
                           class="admin-btn admin-btn-primary">

                            <i class="fa-solid fa-file-csv"></i>

                            Export CSV

                        </a>

                    <?php endif; ?>

                </div>

            </div>


            <!-- DATE FILTER -->

            <div class="rp-panel rp-filter-panel">

                <div class="rp-panel-heading">

                    <div class="rp-heading-icon">

                        <i class="fa-solid fa-calendar-days"></i>

                    </div>

                    <div>

                        <h2>Report Filters</h2>

                        <p>Select a complaint submission date range.</p>

                    </div>

                </div>

                <form method="GET"
                      action="<?= BASE_URL ?>admin/reports.php"
                      id="reportFilter"
                      class="rp-filter-grid">

                    <div class="rp-form-group">

                        <label for="from_date">From Date</label>

                        <input type="date"
                               name="from_date"
                               id="from_date"
                               value="<?= reportE($fromDate) ?>">

                    </div>

                    <div class="rp-form-group">

                        <label for="to_date">To Date</label>

                        <input type="date"
                               name="to_date"
                               id="to_date"
                               value="<?= reportE($toDate) ?>">

                    </div>

                    <div class="rp-filter-actions">

                        <button type="submit"
                                class="admin-btn admin-btn-primary">

                            <i class="fa-solid fa-filter"></i>

                            Apply Filter

                        </button>

                        <a href="<?= BASE_URL ?>admin/reports.php"
                           class="admin-btn admin-btn-outline">

                            <i class="fa-solid fa-rotate-left"></i>

                            Reset

                        </a>

                    </div>

                </form>

                <div class="rp-filter-info">

                    <i class="fa-solid fa-circle-info"></i>

                    Report Period:

                    <strong>

                        <?= $fromDate
                            ? reportE(date('d M Y', strtotime($fromDate)))
                            : 'Beginning' ?>

                        —

                        <?= $toDate
                            ? reportE(date('d M Y', strtotime($toDate)))
                            : 'All available dates' ?>

                    </strong>

                </div>

            </div>


            <!-- ERROR MESSAGE -->

            <?php if ($pageError): ?>

                <div class="admin-alert error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= reportE($pageError) ?>

                </div>

            <?php else: ?>


                <!-- STATISTIC CARDS -->

                <div class="rp-stats">

                    <?php foreach ($statCards as $card): ?>

                        <div class="rp-stat-card">

                            <div class="rp-stat-icon <?= reportE($card['color']) ?>">

                                <i class="fa-solid <?= reportE($card['icon']) ?>"></i>

                            </div>

                            <div class="rp-stat-info">

                                <p><?= reportE($card['title']) ?></p>

                                <h2>

                                    <?= is_numeric($card['value'])
                                        ? number_format($card['value'])
                                        : reportE($card['value']) ?>

                                </h2>

                                <small>

                                    <?= reportE($card['description']) ?>

                                </small>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>


                <!-- MONTHLY TREND CHART -->

                <div class="rp-panel">

                    <div class="rp-panel-heading">

                        <div class="rp-heading-icon">

                            <i class="fa-solid fa-chart-column"></i>

                        </div>

                        <div>

                            <h2>Monthly Complaint Trends</h2>

                            <p>
                                Complaint submissions and their current
                                resolution status, up to 12 months.
                            </p>

                        </div>

                    </div>

                    <div class="rp-chart-container rp-chart-large">

                        <canvas id="monthlyChart"
                                role="img"
                                aria-label="Monthly complaint trends">
                        </canvas>

                    </div>

                </div>


                <!-- STATUS AND PRIORITY CHARTS -->

                <div class="rp-chart-grid">

                    <div class="rp-panel">

                        <div class="rp-panel-heading">

                            <div class="rp-heading-icon">

                                <i class="fa-solid fa-chart-pie"></i>

                            </div>

                            <div>

                                <h2>Complaint Status</h2>

                                <p>Distribution by current status.</p>

                            </div>

                        </div>

                        <div class="rp-chart-container">

                            <canvas id="statusChart"
                                    role="img"
                                    aria-label="Complaint status distribution">
                            </canvas>

                        </div>

                    </div>

                    <div class="rp-panel">

                        <div class="rp-panel-heading">

                            <div class="rp-heading-icon">

                                <i class="fa-solid fa-layer-group"></i>

                            </div>

                            <div>

                                <h2>Priority Analysis</h2>

                                <p>Complaints grouped by priority.</p>

                            </div>

                        </div>

                        <div class="rp-chart-container">

                            <canvas id="priorityChart"
                                    role="img"
                                    aria-label="Complaint priority distribution">
                            </canvas>

                        </div>

                    </div>

                </div>


                <!-- CATEGORY AND RESOLUTION -->

                <div class="rp-category-grid">

                    <div class="rp-panel">

                        <div class="rp-panel-heading">

                            <div class="rp-heading-icon">

                                <i class="fa-solid fa-list-check"></i>

                            </div>

                            <div>

                                <h2>Category-wise Analysis</h2>

                                <p>Most frequently reported city problems.</p>

                            </div>

                        </div>

                        <div class="rp-chart-container"
                             style="height: <?= max(280, count($categoryData) * 38 + 60) ?>px">

                            <canvas id="categoryChart"
                                    role="img"
                                    aria-label="Category-wise complaints">
                            </canvas>

                        </div>

                    </div>


                    <!-- RESOLUTION RATE -->

                    <div class="rp-panel">

                        <div class="rp-panel-heading">

                            <div class="rp-heading-icon">

                                <i class="fa-solid fa-bullseye"></i>

                            </div>

                            <div>

                                <h2>Resolution Performance</h2>

                                <p>Overall complaint resolution rate.</p>

                            </div>

                        </div>

                        <div class="rp-resolution">

                            <div class="rp-resolution-ring"
                                 style="--rate: <?= $resolutionRate ?>%">

                                <div class="rp-ring-inner">

                                    <h2><?= $resolutionRate ?>%</h2>

                                    <p>Resolved</p>

                                </div>

                            </div>

                            <h3>

                                <?= $resolvedComplaints ?> of
                                <?= $totalComplaints ?> complaints

                            </h3>

                            <p>
                                Successfully resolved or closed
                            </p>

                        </div>

                        <div class="rp-resolution-summary">

                            <div>

                                <span>Pending</span>

                                <strong><?= $pendingComplaints ?></strong>

                            </div>

                            <div>

                                <span>Active</span>

                                <strong><?= $activeComplaints ?></strong>

                            </div>

                            <div>

                                <span>Rejected</span>

                                <strong><?= $rejectedComplaints ?></strong>

                            </div>

                        </div>

                    </div>

                </div>


                <!-- DEPARTMENT PERFORMANCE TABLE -->

                <div class="rp-panel">

                    <div class="rp-panel-heading">

                        <div class="rp-heading-icon">

                            <i class="fa-solid fa-building"></i>

                        </div>

                        <div>

                            <h2>Department Performance</h2>

                            <p>
                                Complaint workload and resolution
                                performance by department.
                            </p>

                        </div>

                    </div>

                    <?php if (empty($departmentData)): ?>

                        <div class="rp-empty">

                            <i class="fa-solid fa-chart-simple"></i>

                            <h3>No Department Data</h3>

                            <p>No complaints found for this period.</p>

                        </div>

                    <?php else: ?>

                        <div class="rp-table-wrapper">

                            <table class="admin-table rp-table">

                                <thead>

                                    <tr>

                                        <th>Department</th>

                                        <th>Total</th>

                                        <th>Pending</th>

                                        <th>Active</th>

                                        <th>Resolved</th>

                                        <th>Rejected</th>

                                        <th>Resolution Rate</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach ($departmentData as $department): ?>

                                        <?php

                                        $rate = reportRate(
                                            (int) $department['resolved_count'],
                                            (int) $department['total']
                                        );

                                        ?>

                                        <tr>

                                            <td data-label="Department">

                                                <div class="rp-department-name">

                                                    <div class="rp-department-icon">

                                                        <i class="fa-solid fa-building"></i>

                                                    </div>

                                                    <strong>

                                                        <?= reportE($department['department_name']) ?>

                                                    </strong>

                                                </div>

                                            </td>

                                            <td data-label="Total">

                                                <?= (int) $department['total'] ?>

                                            </td>

                                            <td data-label="Pending">

                                                <span class="rp-number orange">

                                                    <?= (int) $department['pending_count'] ?>

                                                </span>

                                            </td>

                                            <td data-label="Active">

                                                <span class="rp-number blue">

                                                    <?= (int) $department['active_count'] ?>

                                                </span>

                                            </td>

                                            <td data-label="Resolved">

                                                <span class="rp-number green">

                                                    <?= (int) $department['resolved_count'] ?>

                                                </span>

                                            </td>

                                            <td data-label="Rejected">

                                                <span class="rp-number red">

                                                    <?= (int) $department['rejected_count'] ?>

                                                </span>

                                            </td>

                                            <td data-label="Resolution Rate">

                                                <div class="rp-progress">

                                                    <strong><?= $rate ?>%</strong>

                                                    <div class="rp-progress-track"
                                                         role="progressbar"
                                                         aria-label="Resolution rate"
                                                         aria-valuemin="0"
                                                         aria-valuemax="100"
                                                         aria-valuenow="<?= $rate ?>">

                                                        <div class="rp-progress-fill"
                                                             style="width: <?= $rate ?>%">

                                                        </div>

                                                    </div>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php endif; ?>

                </div>


                <!-- RECENT COMPLAINTS -->

                <div class="rp-panel">

                    <div class="rp-panel-heading">

                        <div class="rp-heading-icon">

                            <i class="fa-solid fa-clock-rotate-left"></i>

                        </div>

                        <div>

                            <h2>Recent Complaints</h2>

                            <p>Latest complaints within the report period.</p>

                        </div>

                        <a href="<?= BASE_URL ?>admin/manage_complaints.php"
                           class="admin-btn admin-btn-outline rp-view-all">

                            View All

                            <i class="fa-solid fa-arrow-right"></i>

                        </a>

                    </div>

                    <?php if (empty($recentComplaints)): ?>

                        <div class="rp-empty">

                            <i class="fa-solid fa-clipboard-list"></i>

                            <h3>No Complaints Found</h3>

                            <p>Try selecting a different date range.</p>

                        </div>

                    <?php else: ?>

                        <div class="rp-table-wrapper">

                            <table class="admin-table rp-table rp-recent-table">

                                <thead>

                                    <tr>

                                        <th>Tracking Code</th>

                                        <th>Complaint</th>

                                        <th>Department</th>

                                        <th>Priority</th>

                                        <th>Status</th>

                                        <th>Date</th>

                                        <th>Action</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach ($recentComplaints as $complaint): ?>

                                        <tr>

                                            <td data-label="Tracking Code">

                                                <strong class="rp-tracking-code">

                                                    <?= reportE($complaint['tracking_code']) ?>

                                                </strong>

                                            </td>

                                            <td data-label="Complaint">

                                                <div class="rp-complaint-info">

                                                    <strong>

                                                        <?= reportE($complaint['title']) ?>

                                                    </strong>

                                                    <small>

                                                        <?= reportE($complaint['category_name']) ?>

                                                    </small>

                                                </div>

                                            </td>

                                            <td data-label="Department">

                                                <?= reportE($complaint['department_name']) ?>

                                            </td>

                                            <td data-label="Priority">

                                                <span class="admin-priority <?= reportE($complaint['priority']) ?>">

                                                    <?= reportE(reportLabel($complaint['priority'])) ?>

                                                </span>

                                            </td>

                                            <td data-label="Status">

                                                <span class="admin-status <?= reportE($complaint['status']) ?>">

                                                    <?= reportE(reportLabel($complaint['status'])) ?>

                                                </span>

                                            </td>

                                            <td data-label="Date">

                                                <?= reportE(
                                                    date(
                                                        'd M Y',
                                                        strtotime($complaint['created_at'])
                                                    )
                                                ) ?>

                                            </td>

                                            <td data-label="Action">

                                                <a href="<?= BASE_URL ?>admin/view_complaint.php?id=<?= (int) $complaint['complaint_id'] ?>"
                                                   class="rp-view-btn">

                                                    <i class="fa-solid fa-eye"></i>

                                                    View

                                                </a>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                    <?php endif; ?>

                </div>


                <!-- INFORMATION CARD -->

                <div class="rp-information-card">

                    <div class="rp-information-icon">

                        <i class="fa-solid fa-circle-info"></i>

                    </div>

                    <div>

                        <h3>About Report Calculations</h3>

                        <p>
                            Reports are calculated using complaint submission
                            dates and current complaint statuses.
                            Resolved and closed complaints are counted as
                            successful resolutions. CSV export includes
                            all complaints matching the selected date range.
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

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.min.js"></script>

<script type="application/json" id="reportChartData">
<?= reportJson($chartData) ?>
</script>

<script src="<?= BASE_URL ?>admin/assets/js/reports.js"></script>

</body>
</html>