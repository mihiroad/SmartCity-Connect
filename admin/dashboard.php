<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');


// ========================================
// HELPER FUNCTIONS
// ========================================

function adEscape($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function adLabel($value)
{
    return ucwords(str_replace('_', ' ', $value));
}


// ========================================
// DEFAULT VALUES
// ========================================

$adminName = $_SESSION['name'] ?? 'Admin';

$error = '';

$stats = [
    'total' => 0,
    'pending' => 0,
    'in_progress' => 0,
    'resolved' => 0,
    'citizens' => 0,
    'officers' => 0,
    'departments' => 0,
    'categories' => 0
];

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

$recentComplaints = [];


// ========================================
// FETCH DASHBOARD DATA
// ========================================

try {

    // Complaint status counts

    $stmt = $pdo->query("
        SELECT status, COUNT(*) AS total
        FROM complaints
        GROUP BY status
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        if (array_key_exists($row['status'], $statusCounts)) {

            $statusCounts[$row['status']] = (int) $row['total'];

        }

    }


    // Complaint statistics

    $stats['total'] = array_sum($statusCounts);

    $stats['pending'] =
        $statusCounts['pending'] +
        $statusCounts['verified'];

    $stats['in_progress'] =
        $statusCounts['assigned'] +
        $statusCounts['in_progress'] +
        $statusCounts['reopened'];

    $stats['resolved'] =
        $statusCounts['resolved'] +
        $statusCounts['closed'];


    // Total citizens

    $stats['citizens'] = (int) $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE role = 'citizen'
    ")->fetchColumn();


    // Active officers

    $stats['officers'] = (int) $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE role = 'officer'
        AND status = 'active'
    ")->fetchColumn();


    // Active departments

    $stats['departments'] = (int) $pdo->query("
        SELECT COUNT(*)
        FROM departments
        WHERE status = 'active'
    ")->fetchColumn();


    // Active categories

    $stats['categories'] = (int) $pdo->query("
        SELECT COUNT(*)
        FROM categories
        WHERE status = 'active'
    ")->fetchColumn();


    // Active complaint priorities

    $stmt = $pdo->query("
        SELECT priority, COUNT(*) AS total
        FROM complaints
        WHERE status NOT IN (
            'resolved',
            'closed',
            'rejected'
        )
        GROUP BY priority
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        if (array_key_exists($row['priority'], $priorityCounts)) {

            $priorityCounts[$row['priority']] = (int) $row['total'];

        }

    }


    // Recent complaints

    $stmt = $pdo->query("
        SELECT
            c.complaint_id,
            c.tracking_code,
            c.title,
            c.priority,
            c.status,
            c.created_at,
            u.name AS citizen_name,
            cat.category_name

        FROM complaints c

        LEFT JOIN users u
            ON c.user_id = u.user_id

        LEFT JOIN categories cat
            ON c.category_id = cat.category_id

        ORDER BY
            c.created_at DESC,
            c.complaint_id DESC

        LIMIT 8
    ");

    $recentComplaints = $stmt->fetchAll(PDO::FETCH_ASSOC);


} catch (PDOException $e) {

    error_log($e->getMessage());

    $error = 'Unable to load complete dashboard data.';

}


// ========================================
// RESOLUTION RATE
// ========================================

$resolutionRate = $stats['total'] > 0
    ? round(($stats['resolved'] / $stats['total']) * 100, 1)
    : 0;

$totalActivePriorities = array_sum($priorityCounts);


// ========================================
// STATISTIC CARDS
// ========================================

$statCards = [

    [
        'title' => 'Total Complaints',
        'value' => $stats['total'],
        'icon' => 'fa-clipboard-list',
        'color' => 'blue',
        'description' => 'All reported complaints',
        'url' => 'admin/manage_complaints.php'
    ],

    [
        'title' => 'Pending Complaints',
        'value' => $stats['pending'],
        'icon' => 'fa-clock',
        'color' => 'orange',
        'description' => 'Pending and verified',
        'url' => 'admin/manage_complaints.php'
    ],

    [
        'title' => 'In Progress',
        'value' => $stats['in_progress'],
        'icon' => 'fa-spinner',
        'color' => 'purple',
        'description' => 'Active complaint processing',
        'url' => 'admin/manage_complaints.php'
    ],

    [
        'title' => 'Resolved Complaints',
        'value' => $stats['resolved'],
        'icon' => 'fa-circle-check',
        'color' => '',
        'description' => 'Resolved and closed',
        'url' => 'admin/manage_complaints.php'
    ],

    [
        'title' => 'Total Citizens',
        'value' => $stats['citizens'],
        'icon' => 'fa-users',
        'color' => 'teal',
        'description' => 'Registered citizens',
        'url' => 'admin/manage_citizens.php'
    ],

    [
        'title' => 'Active Officers',
        'value' => $stats['officers'],
        'icon' => 'fa-user-shield',
        'color' => 'blue',
        'description' => 'Available city officers',
        'url' => 'admin/manage_officers.php'
    ],

    [
        'title' => 'Departments',
        'value' => $stats['departments'],
        'icon' => 'fa-building',
        'color' => 'purple',
        'description' => 'Active departments',
        'url' => 'admin/manage_departments.php'
    ],

    [
        'title' => 'Categories',
        'value' => $stats['categories'],
        'icon' => 'fa-layer-group',
        'color' => 'orange',
        'description' => 'Active complaint categories',
        'url' => 'admin/manage_categories.php'
    ]

];


// ========================================
// QUICK ACTIONS
// ========================================

$quickActions = [

    [
        'title' => 'Manage Complaints',
        'description' => 'Review and assign complaints',
        'icon' => 'fa-clipboard-list',
        'url' => 'admin/manage_complaints.php'
    ],

    [
        'title' => 'Add Officer',
        'description' => 'Create an officer account',
        'icon' => 'fa-user-plus',
        'url' => 'admin/add_officer.php'
    ],

    [
        'title' => 'Manage Departments',
        'description' => 'Organize city departments',
        'icon' => 'fa-building',
        'url' => 'admin/manage_departments.php'
    ],

    [
        'title' => 'View Reports',
        'description' => 'Analyze city performance',
        'icon' => 'fa-chart-column',
        'url' => 'admin/reports.php'
    ]

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/dashboard.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content ad-dashboard">


            <!-- ERROR MESSAGE -->

            <?php if ($error): ?>

                <div class="admin-alert admin-alert-error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <div class="admin-alert-content">
                        <?= adEscape($error) ?>
                    </div>

                </div>

            <?php endif; ?>


            <!-- WELCOME BANNER -->

            <div class="ad-welcome">

                <div class="ad-welcome-content">

                    <span class="ad-welcome-label">

                        <i class="fa-solid fa-shield-halved"></i>

                        ADMINISTRATION DASHBOARD

                    </span>

                    <h1>
                        Welcome back, <?= adEscape($adminName) ?>!
                    </h1>

                    <p>
                        Monitor city complaints, manage departments,
                        and improve public services from one place.
                    </p>

                    <a href="<?= BASE_URL ?>admin/manage_complaints.php"
                       class="ad-welcome-btn">

                        Manage Complaints

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </div>

                <div class="ad-welcome-right">

                    <i class="fa-solid fa-city"
                       aria-hidden="true"></i>

                    <div class="ad-welcome-date">

                        <i class="fa-regular fa-calendar"></i>

                        <?= date('d M Y') ?>

                    </div>

                </div>

            </div>


            <!-- EMERGENCY ALERT -->

            <?php if ($priorityCounts['emergency'] > 0): ?>

                <div class="ad-emergency-alert">

                    <div class="ad-emergency-icon">

                        <i class="fa-solid fa-triangle-exclamation"></i>

                    </div>

                    <div class="ad-emergency-text">

                        <strong>Emergency Complaints Require Attention</strong>

                        <p>
                            There are
                            <?= number_format($priorityCounts['emergency']) ?>
                            active emergency complaints.
                        </p>

                    </div>

                    <a href="<?= BASE_URL ?>admin/manage_complaints.php"
                       class="admin-btn admin-btn-danger">

                        Review Complaints

                    </a>

                </div>

            <?php endif; ?>


            <!-- STATISTICS -->

            <div class="ad-section-heading">

                <div>

                    <h2>Dashboard Overview</h2>

                    <p>Current system statistics</p>

                </div>

                <a href="<?= BASE_URL ?>admin/reports.php"
                   class="ad-section-link">

                    View Reports

                    <i class="fa-solid fa-arrow-right"></i>

                </a>

            </div>


            <div class="admin-grid admin-grid-4 ad-stats">

                <?php foreach ($statCards as $card): ?>

                    <a href="<?= BASE_URL . $card['url'] ?>"
                       class="admin-stat-card ad-stat-card">

                        <div class="ad-stat-top">

                            <div class="admin-stat-icon <?= adEscape($card['color']) ?>">

                                <i class="fa-solid <?= adEscape($card['icon']) ?>"></i>

                            </div>

                            <i class="fa-solid fa-arrow-up-right-from-square ad-stat-arrow"></i>

                        </div>

                        <div class="admin-stat-info">

                            <p><?= adEscape($card['title']) ?></p>

                            <h2>
                                <?= $error
                                    ? '—'
                                    : number_format($card['value']) ?>
                            </h2>

                            <small>
                                <?= adEscape($card['description']) ?>
                            </small>

                        </div>

                    </a>

                <?php endforeach; ?>

            </div>


            <!-- ANALYTICS -->

            <div class="ad-section-heading">

                <div>

                    <h2>Complaint Analytics</h2>

                    <p>Monitor complaint status and priority</p>

                </div>

            </div>


            <div class="ad-analytics-grid">


                <!-- COMPLAINT STATUS CHART -->

                <div class="admin-card ad-chart-card">

                    <div class="ad-card-heading">

                        <div>

                            <h3>Complaint Status</h3>

                            <p>Distribution of all complaints</p>

                        </div>

                        <div class="ad-card-icon">

                            <i class="fa-solid fa-chart-pie"></i>

                        </div>

                    </div>

                    <?php if (!$error && $stats['total'] > 0): ?>

                        <div class="ad-chart-wrapper">

                            <canvas id="complaintStatusChart"
                                    role="img"
                                    aria-label="Complaint status distribution">
                            </canvas>

                        </div>

                    <?php elseif (!$error): ?>

                        <div class="admin-empty-state">

                            <div class="admin-empty-icon">

                                <i class="fa-solid fa-chart-pie"></i>

                            </div>

                            <h3>No Complaints Yet</h3>

                            <p>Complaint statistics will appear here.</p>

                        </div>

                    <?php else: ?>

                        <p>Chart data unavailable.</p>

                    <?php endif; ?>


                    <div class="ad-status-legend">

                        <?php foreach ($statusCounts as $status => $count): ?>

                            <div class="ad-legend-item">

                                <span class="ad-legend-dot <?= adEscape($status) ?>"></span>

                                <span><?= adEscape(adLabel($status)) ?></span>

                                <strong>
                                    <?= $error ? '—' : number_format($count) ?>
                                </strong>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>


                <!-- RESOLUTION RATE -->

                <div class="admin-card ad-resolution-card">

                    <div class="ad-card-heading">

                        <div>

                            <h3>Resolution Rate</h3>

                            <p>Overall complaint resolution</p>

                        </div>

                        <div class="ad-card-icon">

                            <i class="fa-solid fa-chart-line"></i>

                        </div>

                    </div>


                    <div class="ad-resolution-wrapper">

                        <div class="ad-resolution-ring"
                             style="--progress: <?= $error ? 0 : (float) $resolutionRate ?>%;">

                            <div class="ad-resolution-inner">

                                <strong>
                                    <?= $error ? '—' : $resolutionRate . '%' ?>
                                </strong>

                                <span>Resolved</span>

                            </div>

                        </div>

                    </div>


                    <div class="ad-resolution-details">

                        <div>

                            <span>Total Complaints</span>

                            <strong>
                                <?= $error ? '—' : number_format($stats['total']) ?>
                            </strong>

                        </div>

                        <div>

                            <span>Resolved & Closed</span>

                            <strong class="ad-green-text">
                                <?= $error ? '—' : number_format($stats['resolved']) ?>
                            </strong>

                        </div>

                        <div>

                            <span>Active Complaints</span>

                            <strong>
                                <?= $error
                                    ? '—'
                                    : number_format(
                                        $stats['pending'] +
                                        $stats['in_progress']
                                    ) ?>
                            </strong>

                        </div>

                        <div>

                            <span>Rejected</span>

                            <strong>
                                <?= $error
                                    ? '—'
                                    : number_format($statusCounts['rejected']) ?>
                            </strong>

                        </div>

                    </div>

                </div>


                <!-- PRIORITY OVERVIEW -->

                <div class="admin-card ad-priority-card">

                    <div class="ad-card-heading">

                        <div>

                            <h3>Priority Overview</h3>

                            <p>Active complaints by priority</p>

                        </div>

                        <div class="ad-card-icon">

                            <i class="fa-solid fa-flag"></i>

                        </div>

                    </div>


                    <div class="ad-priority-total">

                        <strong>
                            <?= $error
                                ? '—'
                                : number_format($totalActivePriorities) ?>
                        </strong>

                        <span>Active Complaints</span>

                    </div>


                    <?php foreach ($priorityCounts as $priority => $count): ?>

                        <?php

                        $percentage = $totalActivePriorities > 0
                            ? round(($count / $totalActivePriorities) * 100, 1)
                            : 0;

                        ?>

                        <div class="ad-priority-item">

                            <div class="ad-priority-heading">

                                <span>

                                    <span class="ad-priority-dot <?= adEscape($priority) ?>"></span>

                                    <?= adEscape(adLabel($priority)) ?>

                                </span>

                                <strong>
                                    <?= $error ? '—' : number_format($count) ?>
                                </strong>

                            </div>

                            <div class="ad-priority-track">

                                <div class="ad-priority-fill <?= adEscape($priority) ?>"
                                     style="width: <?= $error ? 0 : (float) $percentage ?>%;">
                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            </div>


            <!-- QUICK ACTIONS -->

            <div class="ad-section-heading">

                <div>

                    <h2>Quick Actions</h2>

                    <p>Access frequently used modules</p>

                </div>

            </div>


            <div class="admin-grid admin-grid-4 ad-quick-grid">

                <?php foreach ($quickActions as $action): ?>

                    <a href="<?= BASE_URL . $action['url'] ?>"
                       class="ad-quick-card">

                        <div class="ad-quick-icon">

                            <i class="fa-solid <?= adEscape($action['icon']) ?>"></i>

                        </div>

                        <h3><?= adEscape($action['title']) ?></h3>

                        <p><?= adEscape($action['description']) ?></p>

                        <span>

                            Open Module

                            <i class="fa-solid fa-arrow-right"></i>

                        </span>

                    </a>

                <?php endforeach; ?>

            </div>


            <!-- RECENT COMPLAINTS -->

            <div class="admin-table-card ad-recent-card">

                <div class="ad-recent-heading">

                    <div>

                        <h2>Recent Complaints</h2>

                        <p>Latest complaints submitted by citizens</p>

                    </div>

                    <a href="<?= BASE_URL ?>admin/manage_complaints.php"
                       class="admin-btn admin-btn-outline">

                        View All

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </div>


                <?php if ($error): ?>

                    <div class="admin-empty-state">

                        <p>Complaint data unavailable.</p>

                    </div>

                <?php elseif (empty($recentComplaints)): ?>

                    <div class="admin-empty-state">

                        <div class="admin-empty-icon">

                            <i class="fa-solid fa-clipboard-list"></i>

                        </div>

                        <h3>No Complaints Found</h3>

                        <p>New citizen complaints will appear here.</p>

                    </div>

                <?php else: ?>

                    <div class="admin-table-wrapper">

                        <table class="admin-table ad-recent-table">

                            <thead>

                                <tr>

                                    <th>Tracking ID</th>

                                    <th>Complaint</th>

                                    <th>Citizen</th>

                                    <th>Priority</th>

                                    <th>Status</th>

                                    <th>Date</th>

                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($recentComplaints as $complaint): ?>

                                    <tr>

                                        <td>

                                            <span class="ad-tracking-code">

                                                <?= adEscape($complaint['tracking_code']) ?>

                                            </span>

                                        </td>

                                        <td>

                                            <div class="ad-complaint-title">

                                                <strong>

                                                    <?= adEscape($complaint['title']) ?>

                                                </strong>

                                                <small>

                                                    <?= adEscape(
                                                        $complaint['category_name']
                                                        ?? 'Uncategorized'
                                                    ) ?>

                                                </small>

                                            </div>

                                        </td>

                                        <td>

                                            <?= adEscape(
                                                $complaint['citizen_name']
                                                ?? 'Unknown'
                                            ) ?>

                                        </td>

                                        <td>

                                            <span class="admin-priority <?= adEscape($complaint['priority']) ?>">

                                                <?= adEscape(adLabel($complaint['priority'])) ?>

                                            </span>

                                        </td>

                                        <td>

                                            <span class="admin-status <?= adEscape($complaint['status']) ?>">

                                                <?= adEscape(adLabel($complaint['status'])) ?>

                                            </span>

                                        </td>

                                        <td class="ad-date-cell">

                                            <?= date(
                                                'd M Y',
                                                strtotime($complaint['created_at'])
                                            ) ?>

                                        </td>

                                        <td>

                                            <a href="<?= BASE_URL ?>admin/view_complaint.php?id=<?= (int) $complaint['complaint_id'] ?>"
                                               class="admin-action-btn"
                                               title="View Complaint"
                                               aria-label="View Complaint">

                                                <i class="fa-solid fa-eye"></i>

                                            </a>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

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


<!-- CHART JS -->

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.min.js"></script>

<script>

document.addEventListener("DOMContentLoaded", function () {

    const chart = document.getElementById("complaintStatusChart");

    if (!chart || typeof Chart === "undefined") {
        return;
    }

    new Chart(chart, {

        type: "doughnut",

        data: {

            labels: <?= json_encode(
                array_map('adLabel', array_keys($statusCounts))
            ) ?>,

            datasets: [{

                data: <?= json_encode(array_values($statusCounts)) ?>,

                backgroundColor: [
                    "#f59e0b",
                    "#0ea5e9",
                    "#2563eb",
                    "#8b5cf6",
                    "#16a34a",
                    "#ef4444",
                    "#f97316",
                    "#94a3b8"
                ],

                borderColor: "#ffffff",

                borderWidth: 3,

                hoverOffset: 5

            }]

        },

        options: {

            responsive: true,

            maintainAspectRatio: false,

            cutout: "72%",

            plugins: {

                legend: {
                    display: false
                },

                tooltip: {

                    callbacks: {

                        label: function (context) {

                            return context.label + ": " + context.raw;

                        }

                    }

                }

            }

        }

    });

});

</script>

</body>
</html>