<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('citizen');

// ========================================
// CITIZEN INFORMATION
// ========================================

$userId = (int) $_SESSION['user_id'];
$userName = $_SESSION['name'] ?? 'Citizen';

// ========================================
// DEFAULT VALUES
// ========================================

$stats = [
    'total' => 0,
    'pending' => 0,
    'in_progress' => 0,
    'resolved' => 0
];

$complaints = [];
$dashboardError = '';

// ========================================
// FETCH DASHBOARD DATA
// ========================================

try {

    // Complaint Statistics

    $statsQuery = $pdo->prepare("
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
        WHERE user_id = ?
    ");

    $statsQuery->execute([$userId]);

    $stats = $statsQuery->fetch(PDO::FETCH_ASSOC);

    // Recent Complaints

    $recentQuery = $pdo->prepare("
        SELECT
            c.complaint_id,
            c.tracking_code,
            c.title,
            c.priority,
            c.status,
            c.created_at,
            cat.category_name

        FROM complaints c

        LEFT JOIN categories cat
            ON c.category_id = cat.category_id

        WHERE c.user_id = ?

        ORDER BY
            c.created_at DESC,
            c.complaint_id DESC

        LIMIT 5
    ");

    $recentQuery->execute([$userId]);

    $complaints = $recentQuery->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    error_log(
        'Citizen Dashboard Error: ' . $e->getMessage()
    );

    $dashboardError =
        'Unable to load dashboard information. Please try again.';
}

// ========================================
// HELPER FUNCTIONS
// ========================================

function dashboardE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function dashboardStatus($status)
{
    return ucwords(
        str_replace('_', ' ', $status)
    );
}

// ========================================
// RESOLUTION RATE
// ========================================

$totalComplaints = (int) $stats['total'];
$resolvedComplaints = (int) $stats['resolved'];

$resolutionRate = $totalComplaints > 0
    ? round(
        ($resolvedComplaints / $totalComplaints) * 100
    )
    : 0;

// ========================================
// CURRENT DATE
// ========================================

$currentDate = date('l, d F Y');

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Citizen Dashboard | SmartCity Connect</title>

    <!-- Common Citizen CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/citizen-layout.css">

    <!-- Dashboard CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/citizen-dashboard.css">

    <!-- Font Awesome -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body class="citizen-body">

<div class="citizen-layout">

    <!-- Common Sidebar -->

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <!-- Main Content -->

    <main class="citizen-main">

        <!-- Common Header -->

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="citizen-content">

            <!-- Error Message -->

            <?php if ($dashboardError): ?>

                <div class="citizen-alert citizen-alert-error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= dashboardE($dashboardError) ?>

                </div>

            <?php endif; ?>

            <!-- ========================================
                 WELCOME SECTION
            ========================================= -->

            <div class="cd-welcome">

                <div class="cd-welcome-content">

                    <div class="cd-welcome-date">

                        <i class="fa-regular fa-calendar"></i>

                        <?= dashboardE($currentDate) ?>

                    </div>

                    <h2>

                        Welcome back,
                        <?= dashboardE($userName) ?>!

                    </h2>

                    <p>

                        Your voice matters. Report local issues,
                        track their progress and help us build
                        a cleaner, safer and smarter city.

                    </p>

                    <a href="<?= BASE_URL ?>citizen/report-complaint.php"
                       class="cd-welcome-btn">

                        <i class="fa-solid fa-plus"></i>

                        Report a Problem

                    </a>

                </div>

                <div class="cd-welcome-art"
                     aria-hidden="true">

                    <div class="cd-art-circle cd-circle-one"></div>

                    <div class="cd-art-circle cd-circle-two"></div>

                    <i class="fa-solid fa-city"></i>

                </div>

            </div>

            <!-- ========================================
                 OVERVIEW HEADING
            ========================================= -->

            <div class="cd-section-heading">

                <div>

                    <h2>Complaint Overview</h2>

                    <p>
                        Monitor the status of your reported problems.
                    </p>

                </div>

            </div>

            <!-- ========================================
                 STATISTICS CARDS
            ========================================= -->

            <div class="cd-stats-grid">

                <!-- Total Complaints -->

                <div class="cd-stat-card">

                    <div class="cd-stat-top">

                        <div class="cd-stat-icon cd-icon-blue">

                            <i class="fa-solid fa-clipboard-list"></i>

                        </div>

                        <span class="cd-stat-label">
                            All Reports
                        </span>

                    </div>

                    <h3>
                        <?= (int) $stats['total'] ?>
                    </h3>

                    <h4>Total Complaints</h4>

                    <p>All submitted complaints</p>

                </div>

                <!-- Pending Complaints -->

                <div class="cd-stat-card">

                    <div class="cd-stat-top">

                        <div class="cd-stat-icon cd-icon-orange">

                            <i class="fa-regular fa-clock"></i>

                        </div>

                        <span class="cd-stat-label">
                            Awaiting Action
                        </span>

                    </div>

                    <h3>
                        <?= (int) $stats['pending'] ?>
                    </h3>

                    <h4>Pending</h4>

                    <p>Waiting for assignment</p>

                </div>

                <!-- In Progress -->

                <div class="cd-stat-card">

                    <div class="cd-stat-top">

                        <div class="cd-stat-icon cd-icon-purple">

                            <i class="fa-solid fa-spinner"></i>

                        </div>

                        <span class="cd-stat-label">
                            Active
                        </span>

                    </div>

                    <h3>
                        <?= (int) $stats['in_progress'] ?>
                    </h3>

                    <h4>In Progress</h4>

                    <p>Assigned or under resolution</p>

                </div>

                <!-- Resolved Complaints -->

                <div class="cd-stat-card">

                    <div class="cd-stat-top">

                        <div class="cd-stat-icon cd-icon-green">

                            <i class="fa-regular fa-circle-check"></i>

                        </div>

                        <span class="cd-stat-label">
                            Completed
                        </span>

                    </div>

                    <h3>
                        <?= (int) $stats['resolved'] ?>
                    </h3>

                    <h4>Resolved</h4>

                    <p>Successfully completed</p>

                </div>

            </div>

            <!-- ========================================
                 QUICK ACTIONS & RESOLUTION RATE
            ========================================= -->

            <div class="cd-middle-grid">

                <!-- Quick Actions -->

                <div class="cd-panel">

                    <div class="cd-panel-heading">

                        <div>

                            <h3>Quick Actions</h3>

                            <p>
                                Access frequently used services.
                            </p>

                        </div>

                    </div>

                    <div class="cd-quick-grid">

                        <a href="<?= BASE_URL ?>citizen/report-complaint.php"
                           class="cd-quick-item">

                            <div class="cd-quick-icon cd-icon-green">

                                <i class="fa-solid fa-circle-plus"></i>

                            </div>

                            <div class="cd-quick-info">

                                <h4>Report Problem</h4>

                                <p>Submit a new complaint</p>

                            </div>

                            <i class="fa-solid fa-chevron-right cd-quick-arrow"></i>

                        </a>

                        <a href="<?= BASE_URL ?>citizen/my-complaints.php"
                           class="cd-quick-item">

                            <div class="cd-quick-icon cd-icon-blue">

                                <i class="fa-solid fa-clipboard-list"></i>

                            </div>

                            <div class="cd-quick-info">

                                <h4>My Complaints</h4>

                                <p>View your complaint history</p>

                            </div>

                            <i class="fa-solid fa-chevron-right cd-quick-arrow"></i>

                        </a>

                        <a href="<?= BASE_URL ?>citizen/track-complaint.php"
                           class="cd-quick-item">

                            <div class="cd-quick-icon cd-icon-purple">

                                <i class="fa-solid fa-location-crosshairs"></i>

                            </div>

                            <div class="cd-quick-info">

                                <h4>Track Complaint</h4>

                                <p>Check complaint progress</p>

                            </div>

                            <i class="fa-solid fa-chevron-right cd-quick-arrow"></i>

                        </a>

                        <a href="<?= BASE_URL ?>notifications.php"
                           class="cd-quick-item">

                            <div class="cd-quick-icon cd-icon-orange">

                                <i class="fa-regular fa-bell"></i>

                            </div>

                            <div class="cd-quick-info">

                                <h4>Notifications</h4>

                                <p>View important updates</p>

                            </div>

                            <i class="fa-solid fa-chevron-right cd-quick-arrow"></i>

                        </a>

                    </div>

                </div>

                <!-- Resolution Rate -->

                <div class="cd-panel cd-resolution-panel">

                    <div class="cd-panel-heading">

                        <div>

                            <h3>Resolution Rate</h3>

                            <p>Your complaint performance</p>

                        </div>

                    </div>

                    <div class="cd-resolution-circle"
                         style="--progress: <?= (int) $resolutionRate ?>%;"
                         role="img"
                         aria-label="Resolution rate <?= (int) $resolutionRate ?> percent">

                        <div class="cd-resolution-inner">

                            <strong>
                                <?= (int) $resolutionRate ?>%
                            </strong>

                            <span>Resolved</span>

                        </div>

                    </div>

                    <div class="cd-resolution-summary">

                        <strong>
                            <?= $resolvedComplaints ?>
                            of
                            <?= $totalComplaints ?>
                        </strong>

                        <p>Complaints resolved</p>

                    </div>

                    <div class="cd-resolution-note">

                        <i class="fa-solid fa-circle-info"></i>

                        <span>
                            Every report helps improve our city.
                        </span>

                    </div>

                </div>

            </div>

            <!-- ========================================
                 RECENT COMPLAINTS
            ========================================= -->

            <div class="cd-panel cd-recent-panel">

                <div class="cd-panel-heading">

                    <div>

                        <h3>Recent Complaints</h3>

                        <p>
                            Your latest reported city problems.
                        </p>

                    </div>

                    <a href="<?= BASE_URL ?>citizen/my-complaints.php"
                       class="cd-view-all">

                        View All

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </div>

                <?php if ($dashboardError): ?>

                    <div class="cd-empty-state">

                        <i class="fa-solid fa-circle-exclamation"></i>

                        <h3>Unable to load complaints</h3>

                        <p>Please refresh the page.</p>

                    </div>

                <?php elseif (!empty($complaints)): ?>

                    <div class="cd-table-wrapper">

                        <table class="cd-table">

                            <thead>

                                <tr>

                                    <th>Tracking ID</th>
                                    <th>Complaint</th>
                                    <th>Priority</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($complaints as $complaint): ?>

                                    <tr>

                                        <!-- Tracking Code -->

                                        <td>

                                            <span class="cd-tracking-code">

                                                <?= dashboardE(
                                                    $complaint['tracking_code']
                                                ) ?>

                                            </span>

                                        </td>

                                        <!-- Complaint Title -->

                                        <td>

                                            <div class="cd-complaint-info">

                                                <strong>

                                                    <?= dashboardE(
                                                        $complaint['title']
                                                    ) ?>

                                                </strong>

                                                <span>

                                                    <?= dashboardE(
                                                        $complaint['category_name']
                                                        ?? 'Uncategorized'
                                                    ) ?>

                                                </span>

                                            </div>

                                        </td>

                                        <!-- Priority -->

                                        <td>

                                            <span class="cd-priority <?= dashboardE($complaint['priority']) ?>">

                                                <i class="fa-solid fa-circle"></i>

                                                <?= dashboardE(
                                                    ucfirst($complaint['priority'])
                                                ) ?>

                                            </span>

                                        </td>

                                        <!-- Status -->

                                        <td>

                                            <span class="citizen-status <?= dashboardE($complaint['status']) ?>">

                                                <?= dashboardE(
                                                    dashboardStatus(
                                                        $complaint['status']
                                                    )
                                                ) ?>

                                            </span>

                                        </td>

                                        <!-- Date -->

                                        <td class="cd-date">

                                            <?= dashboardE(
                                                date(
                                                    'd M Y',
                                                    strtotime(
                                                        $complaint['created_at']
                                                    )
                                                )
                                            ) ?>

                                        </td>

                                        <!-- Track Button -->

                                        <td>

                                            <a href="<?= BASE_URL ?>citizen/track-complaint.php?tracking_code=<?= rawurlencode($complaint['tracking_code']) ?>"
                                               class="cd-track-btn">

                                                <i class="fa-solid fa-location-crosshairs"></i>

                                                Track

                                            </a>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php else: ?>

                    <!-- Empty State -->

                    <div class="cd-empty-state">

                        <div class="cd-empty-icon">

                            <i class="fa-solid fa-clipboard-list"></i>

                        </div>

                        <h3>No complaints yet</h3>

                        <p>
                            You have not reported any city problems.
                            Submit your first complaint to get started.
                        </p>

                        <a href="<?= BASE_URL ?>citizen/report-complaint.php"
                           class="citizen-btn citizen-btn-primary">

                            <i class="fa-solid fa-plus"></i>

                            Report a Problem

                        </a>

                    </div>

                <?php endif; ?>

            </div>

            <!-- Dashboard Footer -->

            <footer class="cd-footer">

                <p>
                    &copy; <?= date('Y') ?> SmartCity Connect.
                    All rights reserved.
                </p>

                <span>
                    Building a better city, together.
                </span>

            </footer>

        </section>

    </main>

</div>

<!-- Common Citizen JavaScript -->

<script src="<?= BASE_URL ?>assets/js/citizen-layout.js"></script>

</body>

</html>