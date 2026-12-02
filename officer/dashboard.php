<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('officer');

// ========================================
// INITIAL VARIABLES
// ========================================

$officerId = (int) $_SESSION['user_id'];
$officerName = $_SESSION['name'] ?? 'Officer';

$total = 0;
$pending = 0;
$inProgress = 0;
$resolved = 0;
$rejected = 0;

$lowPriority = 0;
$mediumPriority = 0;
$highPriority = 0;
$emergencyPriority = 0;

$departmentName = 'Not Assigned';
$recentComplaints = [];
$dashboardError = '';

function officerEscape($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function officerStatusLabel($status)
{
    return ucwords(
        str_replace('_', ' ', (string) $status)
    );
}

// ========================================
// FETCH DASHBOARD DATA
// ========================================

try {

    // Officer Information

    $officerStmt = $pdo->prepare("
        SELECT
            u.name,
            d.department_name

        FROM users u

        LEFT JOIN departments d
            ON u.department_id = d.department_id

        WHERE u.user_id = ?
          AND u.role = 'officer'
          AND u.status = 'active'

        LIMIT 1
    ");

    $officerStmt->execute([$officerId]);

    $officer = $officerStmt->fetch(PDO::FETCH_ASSOC);

    if (!$officer) {
        http_response_code(403);
        exit('Officer account unavailable.');
    }

    $officerName = $officer['name'];

    $departmentName =
        $officer['department_name'] ?? 'Not Assigned';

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
        ), 0) AS resolved,

        COALESCE(SUM(
            CASE WHEN status = 'rejected'
            THEN 1 ELSE 0 END
        ), 0) AS rejected,

        COALESCE(SUM(
            CASE WHEN priority = 'low'
            AND status NOT IN (
                'resolved', 'closed', 'rejected'
            )
            THEN 1 ELSE 0 END
        ), 0) AS `low_priority`,

        COALESCE(SUM(
            CASE WHEN priority = 'medium'
            AND status NOT IN (
                'resolved', 'closed', 'rejected'
            )
            THEN 1 ELSE 0 END
        ), 0) AS `medium_priority`,

        COALESCE(SUM(
            CASE WHEN priority = 'high'
            AND status NOT IN (
                'resolved', 'closed', 'rejected'
            )
            THEN 1 ELSE 0 END
        ), 0) AS `high_priority`,

        COALESCE(SUM(
            CASE WHEN priority = 'emergency'
            AND status NOT IN (
                'resolved', 'closed', 'rejected'
            )
            THEN 1 ELSE 0 END
        ), 0) AS `emergency_priority`

    FROM complaints

    WHERE assigned_officer_id = ?
");

$statsStmt->execute([$officerId]);

$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

$total = (int) ($stats['total'] ?? 0);

$pending = (int) ($stats['pending'] ?? 0);

$inProgress = (int) ($stats['in_progress'] ?? 0);

$resolved = (int) ($stats['resolved'] ?? 0);

$rejected = (int) ($stats['rejected'] ?? 0);

$lowPriority = (int) ($stats['low_priority'] ?? 0);

$mediumPriority = (int) ($stats['medium_priority'] ?? 0);

$highPriority = (int) ($stats['high_priority'] ?? 0);

$emergencyPriority = (int) ($stats['emergency_priority'] ?? 0);

    // ========================================
    // RECENT ASSIGNED COMPLAINTS
    // ========================================

    $complaintStmt = $pdo->prepare("
        SELECT

            c.complaint_id,
            c.tracking_code,
            c.title,
            c.priority,
            c.status,
            c.created_at,

            cat.category_name,

            u.name AS citizen_name

        FROM complaints c

        LEFT JOIN categories cat
            ON c.category_id = cat.category_id

        LEFT JOIN users u
            ON c.user_id = u.user_id

        WHERE c.assigned_officer_id = ?

        ORDER BY
            c.created_at DESC,
            c.complaint_id DESC

        LIMIT 8
    ");

    $complaintStmt->execute([$officerId]);

    $recentComplaints = $complaintStmt->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    error_log(
        'Officer Dashboard: ' . $e->getMessage()
    );

    $dashboardError =
        'Unable to load dashboard information.';
}

// ========================================
// CALCULATE PERFORMANCE
// ========================================

$activeComplaints = $pending + $inProgress;

$resolutionRate = $total > 0
    ? round(($resolved / $total) * 100)
    : 0;

$priorityItems = [

    [
        'label' => 'Emergency',
        'class' => 'emergency',
        'count' => $emergencyPriority
    ],

    [
        'label' => 'High',
        'class' => 'high',
        'count' => $highPriority
    ],

    [
        'label' => 'Medium',
        'class' => 'medium',
        'count' => $mediumPriority
    ],

    [
        'label' => 'Low',
        'class' => 'low',
        'count' => $lowPriority
    ]

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Officer Dashboard | SmartCity Connect</title>

    <!-- Common Officer Layout -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/officer-layout.css">

    <!-- Dashboard CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/officer-dashboard.css">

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

            <!-- Error Message -->

            <?php if ($dashboardError !== ''): ?>

                <div class="officer-alert error"
                     role="alert">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= officerEscape($dashboardError) ?>

                </div>

            <?php endif; ?>

            <!-- ========================================
                 WELCOME BANNER
            ========================================= -->

            <div class="od-welcome">

                <div class="od-welcome-content">

                    <div class="od-welcome-label">

                        <i class="fa-solid fa-shield-halved"></i>

                        OFFICER PORTAL

                    </div>

                    <h2>

                        Welcome, <?= officerEscape($officerName) ?>!

                    </h2>

                    <p>

                        Manage assigned complaints, update their
                        progress and contribute to building a
                        better and smarter city.

                    </p>

                    <div class="od-department">

                        <i class="fa-solid fa-building"></i>

                        <?= officerEscape($departmentName) ?>

                    </div>

                    <a href="<?= BASE_URL ?>officer/complaints.php"
                       class="od-welcome-btn">

                        View Assigned Complaints

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </div>

                <div class="od-welcome-art"
                     aria-hidden="true">

                    <i class="fa-solid fa-city"></i>

                </div>

                <div class="od-welcome-circle"></div>

            </div>

            <!-- ========================================
                 STATISTICS
            ========================================= -->

            <div class="od-section-title">

                <div>

                    <h3>Complaint Overview</h3>

                    <p>Monitor your assigned complaint activities.</p>

                </div>

                <span class="od-today">

                    <i class="fa-regular fa-calendar"></i>

                    <?= date('d M Y') ?>

                </span>

            </div>

            <div class="od-stats-grid">

                <!-- Total Assigned -->

                <div class="od-stat-card">

                    <div class="od-stat-top">

                        <div class="od-stat-icon green">

                            <i class="fa-solid fa-clipboard-list"></i>

                        </div>

                        <i class="fa-solid fa-arrow-up-right-from-square od-stat-decoration"></i>

                    </div>

                    <p>Total Assigned</p>

                    <h3><?= $total ?></h3>

                    <small>All assigned complaints</small>

                </div>

                <!-- Pending -->

                <div class="od-stat-card">

                    <div class="od-stat-top">

                        <div class="od-stat-icon orange">

                            <i class="fa-solid fa-hourglass-half"></i>

                        </div>

                    </div>

                    <p>Pending Tasks</p>

                    <h3><?= $pending ?></h3>

                    <small>Waiting for action</small>

                </div>

                <!-- In Progress -->

                <div class="od-stat-card">

                    <div class="od-stat-top">

                        <div class="od-stat-icon blue">

                            <i class="fa-solid fa-spinner"></i>

                        </div>

                    </div>

                    <p>In Progress</p>

                    <h3><?= $inProgress ?></h3>

                    <small>Currently being handled</small>

                </div>

                <!-- Resolved -->

                <div class="od-stat-card">

                    <div class="od-stat-top">

                        <div class="od-stat-icon teal">

                            <i class="fa-solid fa-circle-check"></i>

                        </div>

                    </div>

                    <p>Resolved Complaints</p>

                    <h3><?= $resolved ?></h3>

                    <small>Successfully completed</small>

                </div>

            </div>

            <!-- ========================================
                 EMERGENCY COMPLAINT ALERT
            ========================================= -->

            <?php if (
                $dashboardError === '' &&
                $emergencyPriority > 0
            ): ?>

                <div class="od-emergency-alert">

                    <div class="od-emergency-icon">

                        <i class="fa-solid fa-triangle-exclamation"></i>

                    </div>

                    <div class="od-emergency-content">

                        <h4>Emergency Complaints Require Attention</h4>

                        <p>

                            You have <?= $emergencyPriority ?>
                            active emergency complaint(s).
                            Please prioritize their resolution.

                        </p>

                    </div>

                    <a href="<?= BASE_URL ?>officer/complaints.php">

                        View Complaints

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </div>

            <?php endif; ?>

            <!-- ========================================
                 PERFORMANCE AND PRIORITY
            ========================================= -->

            <div class="od-overview-grid">

                <!-- Resolution Rate -->

                <div class="od-card">

                    <div class="od-card-header">

                        <div>

                            <h3>

                                <i class="fa-solid fa-chart-pie"></i>

                                Resolution Overview

                            </h3>

                            <p>Your complaint completion rate</p>

                        </div>

                    </div>

                    <div class="od-resolution-body">

                        <div class="od-progress-circle"
                             style="--progress: <?= (int) $resolutionRate ?>%;">

                            <div class="od-progress-inner">

                                <strong><?= $resolutionRate ?>%</strong>

                                <span>Resolved</span>

                            </div>

                        </div>

                        <div class="od-resolution-details">

                            <h4>Resolution Rate</h4>

                            <p>

                                <?= $resolved ?> of <?= $total ?>

                                complaints completed.

                            </p>

                            <div class="od-legend">

                                <div>

                                    <span>

                                        <i class="od-dot green"></i>

                                        Resolved

                                    </span>

                                    <strong><?= $resolved ?></strong>

                                </div>

                                <div>

                                    <span>

                                        <i class="od-dot orange"></i>

                                        Pending

                                    </span>

                                    <strong><?= $pending ?></strong>

                                </div>

                                <div>

                                    <span>

                                        <i class="od-dot blue"></i>

                                        In Progress

                                    </span>

                                    <strong><?= $inProgress ?></strong>

                                </div>

                                <div>

                                    <span>

                                        <i class="od-dot red"></i>

                                        Rejected

                                    </span>

                                    <strong><?= $rejected ?></strong>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- Priority Overview -->

                <div class="od-card">

                    <div class="od-card-header">

                        <div>

                            <h3>

                                <i class="fa-solid fa-chart-simple"></i>

                                Priority Overview

                            </h3>

                            <p>Active complaints by priority level</p>

                        </div>

                        <span class="od-active-count">

                            <?= $activeComplaints ?> Active

                        </span>

                    </div>

                    <div class="od-priority-body">

                        <?php foreach ($priorityItems as $item): ?>

                            <?php

                            $percentage = $activeComplaints > 0

                                ? round(
                                    ($item['count'] / $activeComplaints)
                                    * 100
                                )

                                : 0;

                            ?>

                            <div class="od-priority-row">

                                <div class="od-priority-label">

                                    <span>

                                        <i class="od-dot <?= officerEscape($item['class']) ?>"></i>

                                        <?= officerEscape($item['label']) ?>

                                    </span>

                                    <strong>

                                        <?= $item['count'] ?>

                                        <small>(<?= $percentage ?>%)</small>

                                    </strong>

                                </div>

                                <div class="od-priority-track">

                                    <div class="od-priority-fill <?= officerEscape($item['class']) ?>"
                                         style="width: <?= (int) $percentage ?>%;">

                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>

            </div>

            <!-- ========================================
                 QUICK ACTIONS
            ========================================= -->

            <div class="od-section-title">

                <div>

                    <h3>Quick Actions</h3>

                    <p>Access your important officer services.</p>

                </div>

            </div>

            <div class="od-quick-grid">

                <a href="<?= BASE_URL ?>officer/complaints.php"
                   class="od-quick-card">

                    <div class="od-quick-icon green">

                        <i class="fa-solid fa-clipboard-list"></i>

                    </div>

                    <div class="od-quick-info">

                        <h4>My Complaints</h4>

                        <p>Manage assigned tasks</p>

                    </div>

                    <i class="fa-solid fa-chevron-right od-quick-arrow"></i>

                </a>

                <a href="<?= BASE_URL ?>notifications.php"
                   class="od-quick-card">

                    <div class="od-quick-icon orange">

                        <i class="fa-regular fa-bell"></i>

                    </div>

                    <div class="od-quick-info">

                        <h4>Notifications</h4>

                        <p>View recent updates</p>

                    </div>

                    <i class="fa-solid fa-chevron-right od-quick-arrow"></i>

                </a>

                <a href="<?= BASE_URL ?>officer/profile.php"
                   class="od-quick-card">

                    <div class="od-quick-icon blue">

                        <i class="fa-solid fa-user-gear"></i>

                    </div>

                    <div class="od-quick-info">

                        <h4>My Profile</h4>

                        <p>Manage your account</p>

                    </div>

                    <i class="fa-solid fa-chevron-right od-quick-arrow"></i>

                </a>

            </div>

            <!-- ========================================
                 RECENT COMPLAINTS
            ========================================= -->

            <div class="od-card od-recent-card">

                <div class="od-card-header">

                    <div>

                        <h3>

                            <i class="fa-solid fa-clock-rotate-left"></i>

                            Recent Assigned Complaints

                        </h3>

                        <p>View your latest assigned complaint records.</p>

                    </div>

                    <a href="<?= BASE_URL ?>officer/complaints.php"
                       class="officer-btn officer-btn-outline">

                        View All

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </div>

                <?php if (!empty($recentComplaints)): ?>

                    <div class="officer-table-wrapper">

                        <table class="officer-table od-table">

                            <thead>

                                <tr>

                                    <th>Tracking ID</th>

                                    <th>Complaint</th>

                                    <th>Citizen</th>

                                    <th>Priority</th>

                                    <th>Status</th>

                                    <th>Reported Date</th>

                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($recentComplaints as $complaint): ?>

                                    <tr>

                                        <td data-label="Tracking ID">

                                            <span class="od-tracking-code">

                                                <?= officerEscape(
                                                    $complaint['tracking_code']
                                                ) ?>

                                            </span>

                                        </td>

                                        <td data-label="Complaint">

                                            <div class="od-complaint-info">

                                                <strong>

                                                    <?= officerEscape(
                                                        $complaint['title']
                                                    ) ?>

                                                </strong>

                                                <small>

                                                    <?= officerEscape(
                                                        $complaint['category_name']
                                                        ?? 'Uncategorized'
                                                    ) ?>

                                                </small>

                                            </div>

                                        </td>

                                        <td data-label="Citizen">

                                            <?= officerEscape(
                                                $complaint['citizen_name']
                                                ?? 'Citizen'
                                            ) ?>

                                        </td>

                                        <td data-label="Priority">

                                            <span class="officer-priority <?= officerEscape($complaint['priority']) ?>">

                                                <?= officerEscape(
                                                    officerStatusLabel(
                                                        $complaint['priority']
                                                    )
                                                ) ?>

                                            </span>

                                        </td>

                                        <td data-label="Status">

                                            <span class="officer-status <?= officerEscape($complaint['status']) ?>">

                                                <?= officerEscape(
                                                    officerStatusLabel(
                                                        $complaint['status']
                                                    )
                                                ) ?>

                                            </span>

                                        </td>

                                        <td data-label="Reported Date">

                                            <?= officerEscape(
                                                date(
                                                    'd M Y',
                                                    strtotime(
                                                        $complaint['created_at']
                                                    )
                                                )
                                            ) ?>

                                        </td>

                                        <td data-label="Action">

                                            <a href="<?= BASE_URL ?>officer/view-complaint.php?id=<?= (int) $complaint['complaint_id'] ?>"
                                               class="od-view-btn">

                                                <i class="fa-regular fa-eye"></i>

                                                View

                                            </a>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <div class="officer-empty-state">

                        <div class="officer-empty-icon">

                            <i class="fa-solid fa-clipboard-list"></i>

                        </div>

                        <h3>

                            <?= $dashboardError !== ''
                                ? 'Unable to Load Complaints'
                                : 'No Assigned Complaints' ?>

                        </h3>

                        <p>

                            <?= $dashboardError !== ''
                                ? 'Please refresh the page and try again.'
                                : 'Complaints assigned by the administrator will appear here.' ?>

                        </p>

                    </div>

                <?php endif; ?>

            </div>

            <!-- Footer -->

            <footer class="officer-footer">

                &copy; <?= date('Y') ?> SmartCity Connect.
                All rights reserved.

            </footer>

        </section>

    </main>

</div>

<!-- Common Officer JavaScript -->

<script src="<?= BASE_URL ?>assets/js/officer-layout.js"></script>

</body>

</html>