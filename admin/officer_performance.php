<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');

// ========================================
// HELPER FUNCTIONS
// ========================================

function performanceE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function resolutionRate($resolved, $total)
{
    return $total > 0
        ? round(($resolved / $total) * 100, 1)
        : 0;
}

function formatResolutionTime($hours)
{
    if ($hours === null) {
        return 'N/A';
    }

    $hours = (float) $hours;

    if ($hours < 24) {
        return round($hours, 1) . ' hrs';
    }

    return round($hours / 24, 1) . ' days';
}

// Protect CSV cells from spreadsheet formulas

function safeCsvValue($value)
{
    $value = (string) $value;

    if (preg_match('/^[\s]*[=+\-@]/', $value)) {
        return "'" . $value;
    }

    return $value;
}


// ========================================
// SEARCH AND FILTERS
// ========================================

$search = $_GET['search'] ?? '';

$search = is_string($search)
    ? trim($search)
    : '';

$departmentFilter = $_GET['department_id'] ?? '';

$departmentFilter = is_string($departmentFilter)
    ? $departmentFilter
    : '';

if (
    $departmentFilter !== '' &&
    !preg_match('/^[1-9][0-9]*$/', $departmentFilter)
) {
    $departmentFilter = '';
}

$statusFilter = $_GET['status'] ?? '';

if (!in_array(
    $statusFilter,
    ['', 'active', 'blocked'],
    true
)) {
    $statusFilter = '';
}


// ========================================
// DEFAULT VALUES
// ========================================

$officers = [];
$departments = [];

$totalOfficers = 0;
$totalAssigned = 0;
$totalResolved = 0;
$totalOpen = 0;
$totalRejected = 0;

$overallRate = 0;
$pageError = '';


// ========================================
// LOAD PERFORMANCE DATA
// ========================================

try {

    // Fetch departments

    $stmt = $pdo->query("
        SELECT department_id, department_name
        FROM departments
        ORDER BY department_name ASC
    ");

    $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // Build filter conditions

    $where = " WHERE u.role = 'officer' ";

    $params = [];

    if ($search !== '') {

        $where .= "
            AND (
                u.name LIKE ?
                OR u.email LIKE ?
            )
        ";

        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }

    if ($departmentFilter !== '') {

        $where .= " AND u.department_id = ? ";

        $params[] = (int) $departmentFilter;
    }

    if ($statusFilter !== '') {

        $where .= " AND u.status = ? ";

        $params[] = $statusFilter;
    }


    // ========================================
    // OFFICER PERFORMANCE QUERY
    // ========================================

    $sql = "
        SELECT
            u.user_id,
            u.name,
            u.email,
            u.status,

            d.department_name,

            COUNT(c.complaint_id) AS total_assigned,

            SUM(
                CASE
                    WHEN c.status IN ('resolved', 'closed')
                    THEN 1 ELSE 0
                END
            ) AS resolved_count,

            SUM(
                CASE
                    WHEN c.status IN (
                        'pending',
                        'verified',
                        'assigned',
                        'in_progress',
                        'reopened'
                    )
                    THEN 1 ELSE 0
                END
            ) AS open_count,

            SUM(
                CASE
                    WHEN c.status = 'rejected'
                    THEN 1 ELSE 0
                END
            ) AS rejected_count,

            AVG(
                CASE
                    WHEN c.status IN ('resolved', 'closed')
                    AND c.resolved_at IS NOT NULL
                    AND c.resolved_at >= c.created_at

                    THEN TIMESTAMPDIFF(
                        MINUTE,
                        c.created_at,
                        c.resolved_at
                    ) / 60.0

                    ELSE NULL
                END
            ) AS average_resolution_hours

        FROM users u

        LEFT JOIN departments d
            ON u.department_id = d.department_id

        LEFT JOIN complaints c
            ON u.user_id = c.assigned_officer_id

        $where

        GROUP BY
            u.user_id,
            u.name,
            u.email,
            u.status,
            d.department_name

        ORDER BY resolved_count DESC, u.name ASC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute($params);

    $officers = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // ========================================
    // CALCULATE OVERALL STATISTICS
    // ========================================

    $totalOfficers = count($officers);

    foreach ($officers as &$officer) {

        $officer['total_assigned'] =
            (int) $officer['total_assigned'];

        $officer['resolved_count'] =
            (int) $officer['resolved_count'];

        $officer['open_count'] =
            (int) $officer['open_count'];

        $officer['rejected_count'] =
            (int) $officer['rejected_count'];

        $officer['resolution_rate'] = resolutionRate(
            $officer['resolved_count'],
            $officer['total_assigned']
        );

        $totalAssigned += $officer['total_assigned'];

        $totalResolved += $officer['resolved_count'];

        $totalOpen += $officer['open_count'];

        $totalRejected += $officer['rejected_count'];
    }

    unset($officer);

    $overallRate = resolutionRate(
        $totalResolved,
        $totalAssigned
    );

} catch (PDOException $e) {

    error_log(
        'Officer performance error: ' .
        $e->getMessage()
    );

    $pageError = 'Unable to load performance records.';
}


// ========================================
// EXPORT CSV REPORT
// ========================================

if (($_GET['export'] ?? '') === 'csv') {

    if ($pageError !== '') {

        http_response_code(500);

        exit('Unable to export report.');
    }

    $filename =
        'officer_performance_' .
        date('Y-m-d') .
        '.csv';

    header('Content-Type: text/csv; charset=UTF-8');

    header(
        'Content-Disposition: attachment; filename="' .
        $filename . '"'
    );

    header('Cache-Control: no-store');

    $output = fopen('php://output', 'w');

    // UTF-8 BOM for Excel

    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Officer ID',
        'Officer Name',
        'Email',
        'Department',
        'Account Status',
        'Total Assigned',
        'Resolved / Closed',
        'Open Complaints',
        'Rejected Complaints',
        'Resolution Rate (%)',
        'Average Resolution Hours'
    ], ',', '"', '');

    foreach ($officers as $officer) {

        fputcsv($output, [

            $officer['user_id'],

            safeCsvValue($officer['name']),

            safeCsvValue($officer['email']),

            safeCsvValue(
                $officer['department_name'] ?? 'Not Assigned'
            ),

            $officer['status'],

            $officer['total_assigned'],

            $officer['resolved_count'],

            $officer['open_count'],

            $officer['rejected_count'],

            $officer['resolution_rate'],

            $officer['average_resolution_hours'] !== null
                ? round(
                    (float) $officer['average_resolution_hours'],
                    2
                )
                : 'N/A'

        ], ',', '"', '');
    }

    fclose($output);

    exit;
}


// ========================================
// EXPORT URL
// ========================================

$exportUrl =
    BASE_URL . 'admin/officer_performance.php?' .
    http_build_query([
        'search' => $search,
        'department_id' => $departmentFilter,
        'status' => $statusFilter,
        'export' => 'csv'
    ]);


// ========================================
// CHART DATA
// ========================================

// Display up to 10 officers in comparison chart

$chartOfficers = array_slice($officers, 0, 10);

$chartNames = array_column(
    $chartOfficers,
    'name'
);

$chartResolved = array_column(
    $chartOfficers,
    'resolved_count'
);

$chartOpen = array_column(
    $chartOfficers,
    'open_count'
);

$chartRejected = array_column(
    $chartOfficers,
    'rejected_count'
);

$jsonFlags =
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_INVALID_UTF8_SUBSTITUTE;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Officer Performance | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/officer-performance.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<?php

$activeOfficerCount = 0;

foreach ($officers as $officer) {

    if ($officer['status'] === 'active') {

        $activeOfficerCount++;

    }

}

$performanceCards = [

    [
        'title' => 'Total Officers',
        'value' => $totalOfficers,
        'icon' => 'fa-users',
        'color' => 'blue',
        'description' => 'Officers in selected report'
    ],

    [
        'title' => 'Active Officers',
        'value' => $activeOfficerCount,
        'icon' => 'fa-user-check',
        'color' => 'green',
        'description' => 'Active officer accounts'
    ],

    [
        'title' => 'Assigned Complaints',
        'value' => $totalAssigned,
        'icon' => 'fa-clipboard-list',
        'color' => 'purple',
        'description' => 'Current complaint assignments'
    ],

    [
        'title' => 'Resolved Complaints',
        'value' => $totalResolved,
        'icon' => 'fa-circle-check',
        'color' => 'green',
        'description' => 'Resolved and closed'
    ],

    [
        'title' => 'Open Complaints',
        'value' => $totalOpen,
        'icon' => 'fa-clock',
        'color' => 'orange',
        'description' => 'Awaiting resolution'
    ],

    [
        'title' => 'Rejected Complaints',
        'value' => $totalRejected,
        'icon' => 'fa-circle-xmark',
        'color' => 'red',
        'description' => 'Rejected assignments'
    ],

    [
        'title' => 'Resolution Rate',
        'value' => $overallRate . '%',
        'icon' => 'fa-chart-line',
        'color' => 'teal',
        'description' => 'Overall resolution efficiency'
    ]

];

$performanceChartData = [

    'names' => [],

    'assigned' => [],

    'resolved' => [],

    'open' => [],

    'rejected' => []

];

// Show maximum 10 officers in comparison chart.

foreach (array_slice($officers, 0, 10) as $officer) {

    $performanceChartData['names'][] =
        $officer['name'];

    $performanceChartData['assigned'][] =
        (int) $officer['total_assigned'];

    $performanceChartData['resolved'][] =
        (int) $officer['resolved_count'];

    $performanceChartData['open'][] =
        (int) $officer['open_count'];

    $performanceChartData['rejected'][] =
        (int) $officer['rejected_count'];

}

?>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content op-page">

            <!-- PAGE HEADER -->

            <div class="admin-page-header">

                <div>

                    <div class="op-breadcrumb">

                        <a href="<?= BASE_URL ?>admin/dashboard.php">
                            Dashboard
                        </a>

                        <i class="fa-solid fa-chevron-right"></i>

                        <span>Officer Performance</span>

                    </div>

                    <h1>Officer Performance</h1>

                    <p>
                        Monitor officer workload, complaint resolution
                        and operational efficiency.
                    </p>

                </div>

                <div class="op-page-actions">

                    <button type="button"
                            id="printPerformance"
                            class="admin-btn admin-btn-outline">

                        <i class="fa-solid fa-print"></i>

                        Print

                    </button>

                    <a href="<?= BASE_URL ?>admin/manage_officers.php"
                       class="admin-btn admin-btn-primary">

                        <i class="fa-solid fa-users-gear"></i>

                        Manage Officers

                    </a>

                </div>

            </div>


            <!-- ERROR MESSAGE -->

            <?php if ($pageError): ?>

                <div class="admin-alert error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= performanceE($pageError) ?>

                </div>

            <?php endif; ?>


            <!-- SEARCH AND FILTERS -->

            <div class="op-panel op-filter-panel">

                <div class="op-panel-heading">

                    <div class="op-heading-icon">

                        <i class="fa-solid fa-filter"></i>

                    </div>

                    <div>

                        <h2>Performance Filters</h2>

                        <p>Filter officers by department and account status.</p>

                    </div>

                </div>

                <form method="GET"
                      action="<?= BASE_URL ?>admin/officer_performance.php"
                      class="op-filter-grid">

                    <div class="op-form-group">

                        <label for="officerSearch">
                            Search Officer
                        </label>

                        <div class="op-search">

                            <i class="fa-solid fa-magnifying-glass"></i>

                            <input type="search"
                                   id="officerSearch"
                                   name="search"
                                   placeholder="Enter name or email..."
                                   value="<?= performanceE($search) ?>">

                        </div>

                    </div>

                    <div class="op-form-group">

                        <label for="departmentFilter">
                            Department
                        </label>

                        <select name="department_id"
                                id="departmentFilter">

                            <option value="">
                                All Departments
                            </option>

                            <?php foreach ($departments as $department): ?>

                                <option value="<?= (int) $department['department_id'] ?>"

                                    <?= (string) $departmentFilter ===
                                        (string) $department['department_id']
                                        ? 'selected'
                                        : '' ?>>

                                    <?= performanceE($department['department_name']) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="op-form-group">

                        <label for="statusFilter">
                            Account Status
                        </label>

                        <select name="status"
                                id="statusFilter">

                            <option value="">All Statuses</option>

                            <option value="active"
                                <?= $statusFilter === 'active'
                                    ? 'selected' : '' ?>>

                                Active

                            </option>

                            <option value="blocked"
                                <?= $statusFilter === 'blocked'
                                    ? 'selected' : '' ?>>

                                Blocked

                            </option>

                        </select>

                    </div>

                    <div class="op-filter-actions">

                        <button type="submit"
                                class="admin-btn admin-btn-primary">

                            <i class="fa-solid fa-filter"></i>

                            Filter

                        </button>

                        <a href="<?= BASE_URL ?>admin/officer_performance.php"
                           class="admin-btn admin-btn-outline">

                            <i class="fa-solid fa-rotate-left"></i>

                            Reset

                        </a>

                    </div>

                </form>

            </div>


            <?php if (!$pageError): ?>


                <!-- STATISTIC CARDS -->

                <div class="op-stats">

                    <?php foreach ($performanceCards as $card): ?>

                        <div class="op-stat-card">

                            <div class="op-stat-icon <?= performanceE($card['color']) ?>">

                                <i class="fa-solid <?= performanceE($card['icon']) ?>"></i>

                            </div>

                            <div class="op-stat-info">

                                <p><?= performanceE($card['title']) ?></p>

                                <h2>

                                    <?= is_numeric($card['value'])
                                        ? number_format($card['value'])
                                        : performanceE($card['value']) ?>

                                </h2>

                                <small>

                                    <?= performanceE($card['description']) ?>

                                </small>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>


                <!-- ANALYTICS -->

                <div class="op-analytics-grid">

                    <div class="op-panel">

                        <div class="op-panel-heading">

                            <div class="op-heading-icon">

                                <i class="fa-solid fa-chart-column"></i>

                            </div>

                            <div>

                                <h2>Officer Performance Comparison</h2>

                                <p>Up to 10 officers ordered by resolved complaints.</p>

                            </div>

                        </div>

                        <div class="op-chart-container"
                             style="height: <?= max(
                                 300,
                                 count($performanceChartData['names']) * 45 + 80
                             ) ?>px">

                            <canvas id="officerPerformanceChart"
                                    role="img"
                                    aria-label="Officer performance comparison">
                            </canvas>

                        </div>

                    </div>


                    <!-- OVERALL RESOLUTION RATE -->

                    <div class="op-panel">

                        <div class="op-panel-heading">

                            <div class="op-heading-icon">

                                <i class="fa-solid fa-bullseye"></i>

                            </div>

                            <div>

                                <h2>Resolution Efficiency</h2>

                                <p>Overall complaint resolution rate.</p>

                            </div>

                        </div>

                        <div class="op-resolution">

                            <div class="op-resolution-ring"
                                 style="--rate: <?= (float) $overallRate ?>%">

                                <div class="op-ring-inner">

                                    <h2><?= performanceE($overallRate) ?>%</h2>

                                    <p>Resolution Rate</p>

                                </div>

                            </div>

                            <h3>

                                <?= (int) $totalResolved ?>

                                of

                                <?= (int) $totalAssigned ?>

                                complaints

                            </h3>

                            <p>Successfully resolved or closed</p>

                        </div>

                        <div class="op-resolution-summary">

                            <div>

                                <span>Resolved</span>

                                <strong class="green">

                                    <?= (int) $totalResolved ?>

                                </strong>

                            </div>

                            <div>

                                <span>Open</span>

                                <strong class="orange">

                                    <?= (int) $totalOpen ?>

                                </strong>

                            </div>

                            <div>

                                <span>Rejected</span>

                                <strong class="red">

                                    <?= (int) $totalRejected ?>

                                </strong>

                            </div>

                        </div>

                    </div>

                </div>


                <!-- WORKLOAD ANALYSIS -->

                <div class="op-panel">

                    <div class="op-panel-heading">

                        <div class="op-heading-icon">

                            <i class="fa-solid fa-chart-pie"></i>

                        </div>

                        <div>

                            <h2>Complaint Workload Analysis</h2>

                            <p>Distribution of current officer assignments.</p>

                        </div>

                    </div>

                    <div class="op-workload-grid">

                        <div class="op-chart-container op-workload-chart">

                            <canvas id="workloadChart"
                                    role="img"
                                    aria-label="Complaint workload distribution">
                            </canvas>

                        </div>

                        <div class="op-workload-summary">

                            <?php

                            $workloadItems = [

                                [
                                    'label' => 'Resolved Complaints',
                                    'count' => $totalResolved,
                                    'color' => 'green'
                                ],

                                [
                                    'label' => 'Open Complaints',
                                    'count' => $totalOpen,
                                    'color' => 'orange'
                                ],

                                [
                                    'label' => 'Rejected Complaints',
                                    'count' => $totalRejected,
                                    'color' => 'red'
                                ]

                            ];

                            ?>

                            <?php foreach ($workloadItems as $item): ?>

                                <?php

                                $percentage = resolutionRate(
                                    $item['count'],
                                    $totalAssigned
                                );

                                ?>

                                <div class="op-workload-item">

                                    <div class="op-workload-label">

                                        <span>

                                            <i class="op-dot <?= $item['color'] ?>"></i>

                                            <?= performanceE($item['label']) ?>

                                        </span>

                                        <strong>

                                            <?= (int) $item['count'] ?>

                                            (<?= $percentage ?>%)

                                        </strong>

                                    </div>

                                    <div class="op-progress-track">

                                        <div class="op-progress-fill <?= $item['color'] ?>"
                                             style="width: <?= $percentage ?>%">

                                        </div>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    </div>

                </div>


                <!-- OFFICER PERFORMANCE TABLE -->

                <div class="op-panel">

                    <div class="op-panel-heading">

                        <div class="op-heading-icon">

                            <i class="fa-solid fa-ranking-star"></i>

                        </div>

                        <div>

                            <h2>Officer Performance Report</h2>

                            <p>Detailed complaint statistics for each officer.</p>

                        </div>

                        <span class="op-record-count">

                            <?= count($officers) ?> Officers

                        </span>

                    </div>


                    <?php if (empty($officers)): ?>

                        <div class="op-empty-state">

                            <div class="op-empty-icon">

                                <i class="fa-solid fa-users-slash"></i>

                            </div>

                            <h3>No Officers Found</h3>

                            <p>
                                No officers match the selected filters.
                            </p>

                            <a href="<?= BASE_URL ?>admin/officer_performance.php"
                               class="admin-btn admin-btn-outline">

                                Reset Filters

                            </a>

                        </div>

                    <?php else: ?>

                        <div class="op-table-wrapper">

                            <table class="admin-table op-table"
                                   id="performanceTable">

                                <thead>

                                    <tr>

                                        <th>Officer</th>

                                        <th>Department</th>

                                        <th>Assigned</th>

                                        <th>Resolved</th>

                                        <th>Open</th>

                                        <th>Rejected</th>

                                        <th>Resolution Rate</th>

                                        <th>Avg. Resolution Time</th>

                                        <th>Status</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach ($officers as $officer): ?>

                                        <?php

                                        $assigned =
                                            (int) $officer['total_assigned'];

                                        $resolved =
                                            (int) $officer['resolved_count'];

                                        $rate = resolutionRate(
                                            $resolved,
                                            $assigned
                                        );

                                        $initial = mb_strtoupper(
                                            mb_substr(
                                                $officer['name'],
                                                0,
                                                1
                                            )
                                        );

                                        ?>

                                        <tr>

                                            <td data-label="Officer">

                                                <div class="op-officer-info">

                                                    <div class="op-avatar">

                                                        <?= performanceE($initial) ?>

                                                    </div>

                                                    <div>

                                                        <strong>

                                                            <?= performanceE($officer['name']) ?>

                                                        </strong>

                                                        <small>

                                                            <?= performanceE($officer['email']) ?>

                                                        </small>

                                                    </div>

                                                </div>

                                            </td>

                                            <td data-label="Department">

                                                <?= performanceE(
                                                    $officer['department_name']
                                                    ?? 'Unassigned'
                                                ) ?>

                                            </td>

                                            <td data-label="Assigned">

                                                <strong>

                                                    <?= $assigned ?>

                                                </strong>

                                            </td>

                                            <td data-label="Resolved">

                                                <span class="op-number green">

                                                    <?= $resolved ?>

                                                </span>

                                            </td>

                                            <td data-label="Open">

                                                <span class="op-number orange">

                                                    <?= (int) $officer['open_count'] ?>

                                                </span>

                                            </td>

                                            <td data-label="Rejected">

                                                <span class="op-number red">

                                                    <?= (int) $officer['rejected_count'] ?>

                                                </span>

                                            </td>

                                            <td data-label="Resolution Rate">

                                                <div class="op-rate">

                                                    <strong>

                                                        <?= $assigned > 0
                                                            ? $rate . '%'
                                                            : 'N/A' ?>

                                                    </strong>

                                                    <div class="op-progress-track">

                                                        <div class="op-progress-fill green"
                                                             style="width: <?= $rate ?>%">

                                                        </div>

                                                    </div>

                                                </div>

                                            </td>

                                            <td data-label="Avg. Resolution Time">

                                                <span class="op-time">

                                                    <i class="fa-regular fa-clock"></i>

                                                    <?= performanceE(
                                                        formatResolutionTime(
                                                            $officer['average_resolution_hours']
                                                        )
                                                    ) ?>

                                                </span>

                                            </td>

                                            <td data-label="Status">

                                                <span class="admin-status <?= performanceE($officer['status']) ?>">

                                                    <?= performanceE(
                                                        ucfirst($officer['status'])
                                                    ) ?>

                                                </span>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                        <div class="op-table-footer">

                            <p>

                                Showing <?= count($officers) ?> officers

                            </p>

                            <button type="button"
                                    id="exportPerformance"
                                    class="admin-btn admin-btn-outline">

                                <i class="fa-solid fa-file-csv"></i>

                                Export CSV

                            </button>

                        </div>

                    <?php endif; ?>

                </div>


                <!-- INFORMATION -->

                <div class="op-information-card">

                    <div class="op-information-icon">

                        <i class="fa-solid fa-circle-info"></i>

                    </div>

                    <div>

                        <h3>Understanding Officer Performance</h3>

                        <p>
                            Performance statistics are based on current
                            complaint assignments. Resolution rate includes
                            resolved and closed complaints. Average resolution
                            time is calculated from complaint submission
                            to resolution, not from officer assignment.
                            Officers without eligible resolution records
                            display N/A.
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


<!-- CHART DATA -->

<script type="application/json" id="officerChartData">

<?= json_encode(
    [
        'comparison' => $performanceChartData,
        'workload' => [
            (int) $totalResolved,
            (int) $totalOpen,
            (int) $totalRejected
        ]
    ],
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_INVALID_UTF8_SUBSTITUTE
) ?>

</script>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.min.js"></script>

<script src="<?= BASE_URL ?>admin/assets/js/officer-performance.js"></script>

</body>
</html>