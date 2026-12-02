<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('citizen');

// ========================================
// HELPER FUNCTIONS
// ========================================

function tcEscape($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function tcLabel($value)
{
    return ucwords(
        str_replace('_', ' ', (string) $value)
    );
}

function tcDate($value)
{
    if (empty($value)) {
        return 'Not available';
    }

    return date('d M Y, h:i A', strtotime($value));
}

// ========================================
// INITIAL VARIABLES
// ========================================

$citizenId = (int) $_SESSION['user_id'];

$trackingCode = $_GET['tracking_code'] ?? '';

$trackingCode = is_string($trackingCode)
    ? substr(trim($trackingCode), 0, 100)
    : '';

$complaint = null;
$history = [];
$error = '';

// ========================================
// COMPLAINT PROGRESS STEPS
// ========================================

$steps = [
    'pending' => 1,
    'verified' => 2,
    'assigned' => 3,
    'in_progress' => 4,
    'resolved' => 5,
    'closed' => 5,
    'reopened' => 4
];

$progressLabels = [

    1 => [
        'title' => 'Submitted',
        'icon' => 'fa-paper-plane',
        'description' => 'Complaint registered'
    ],

    2 => [
        'title' => 'Verified',
        'icon' => 'fa-shield-halved',
        'description' => 'Reviewed by admin'
    ],

    3 => [
        'title' => 'Assigned',
        'icon' => 'fa-user-check',
        'description' => 'Officer assigned'
    ],

    4 => [
        'title' => 'In Progress',
        'icon' => 'fa-screwdriver-wrench',
        'description' => 'Work in progress'
    ],

    5 => [
        'title' => 'Resolved',
        'icon' => 'fa-circle-check',
        'description' => 'Problem resolved'
    ]

];

// ========================================
// FETCH COMPLAINT DETAILS
// ========================================

try {

    if ($trackingCode !== '') {

        $stmt = $pdo->prepare("
            SELECT
                c.*,
                cat.category_name,
                officer.name AS officer_name,
                d.department_name

            FROM complaints c

            LEFT JOIN categories cat
                ON c.category_id = cat.category_id

            LEFT JOIN users officer
                ON c.assigned_officer_id = officer.user_id

            LEFT JOIN departments d
                ON c.department_id = d.department_id

            WHERE c.tracking_code = :tracking_code

            AND c.user_id = :citizen_id

            LIMIT 1
        ");

        $stmt->execute([

            ':tracking_code' => $trackingCode,

            ':citizen_id' => $citizenId

        ]);

        $complaint = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$complaint) {

            $error = 'No complaint found with this tracking ID in your account.';

        } else {

            // Fetch Complaint Update History

            $historyStmt = $pdo->prepare("
                SELECT
                    cu.old_status,
                    cu.new_status,
                    cu.remarks,
                    cu.created_at,
                    u.name AS updated_by_name

                FROM complaint_updates cu

                LEFT JOIN users u
                    ON cu.updated_by = u.user_id

                WHERE cu.complaint_id = :complaint_id

                ORDER BY
                    cu.created_at DESC,
                    cu.update_id DESC
            ");

            $historyStmt->execute([

                ':complaint_id' => $complaint['complaint_id']

            ]);

            $history = $historyStmt->fetchAll(
                PDO::FETCH_ASSOC
            );
        }
    }

} catch (PDOException $e) {

    error_log(
        'Citizen Tracking Error: ' . $e->getMessage()
    );

    $error = 'Unable to load tracking details. Please try again.';

    $complaint = null;

    $history = [];
}

// ========================================
// CURRENT STATUS
// ========================================

$currentStatus = $complaint['status'] ?? 'pending';

$currentStep = $steps[$currentStatus] ?? 1;

$statusMessages = [

    'pending' =>
        'Your complaint has been submitted and is awaiting verification.',

    'verified' =>
        'Your complaint has been verified by the administration.',

    'assigned' =>
        'Your complaint has been assigned to the concerned officer.',

    'in_progress' =>
        'The assigned officer is working on your reported problem.',

    'resolved' =>
        'Your reported problem has been marked as resolved.',

    'rejected' =>
        'Your complaint has been rejected. Please check the reason below.',

    'reopened' =>
        'Your complaint has been reopened for further action.',

    'closed' =>
        'Your complaint has been completed and officially closed.'

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Track Complaint | SmartCity Connect</title>

    <!-- Common Citizen Layout -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/citizen-layout.css">

    <!-- Page CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/track-complaint.css">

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

            <div class="tc-breadcrumb">

                <a href="<?= BASE_URL ?>citizen/dashboard.php">

                    <i class="fa-solid fa-house"></i>

                    Dashboard

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>Track Complaint</span>

            </div>

            <!-- Page Heading -->

            <div class="tc-heading">

                <div>

                    <h2>Track Your Complaint</h2>

                    <p>
                        Stay informed about the progress of your reported problems.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>citizen/my-complaints.php"
                   class="citizen-btn citizen-btn-outline">

                    <i class="fa-solid fa-clipboard-list"></i>

                    My Complaints

                </a>

            </div>

            <!-- ========================================
                 TRACKING SEARCH
            ========================================= -->

            <div class="tc-search-card">

                <div class="tc-search-header">

                    <div class="tc-search-icon">

                        <i class="fa-solid fa-location-crosshairs"></i>

                    </div>

                    <div>

                        <h3>Complaint Tracking</h3>

                        <p>
                            Enter your unique tracking ID to check the latest status.
                        </p>

                    </div>

                </div>

                <form method="GET"
                      action="<?= BASE_URL ?>citizen/track-complaint.php"
                      class="tc-search-form">

                    <div class="tc-search-field">

                        <label for="tracking_code">

                            Complaint Tracking ID

                        </label>

                        <div class="tc-input-wrap">

                            <i class="fa-solid fa-magnifying-glass"></i>

                            <input type="text"
                                   id="tracking_code"
                                   name="tracking_code"
                                   maxlength="100"
                                   value="<?= tcEscape($trackingCode) ?>"
                                   placeholder="Enter your tracking ID"
                                   required>

                        </div>

                    </div>

                    <button type="submit"
                            class="citizen-btn citizen-btn-primary">

                        <i class="fa-solid fa-location-crosshairs"></i>

                        Track Complaint

                    </button>

                    <?php if ($trackingCode !== ''): ?>

                        <a href="<?= BASE_URL ?>citizen/track-complaint.php"
                           class="citizen-btn citizen-btn-outline">

                            <i class="fa-solid fa-rotate-left"></i>

                            Reset

                        </a>

                    <?php endif; ?>

                </form>

                <div class="tc-search-note">

                    <i class="fa-solid fa-circle-info"></i>

                    You can find your tracking ID on the My Complaints page.

                </div>

            </div>

            <!-- Error Message -->

            <?php if ($error !== ''): ?>

                <div class="tc-error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= tcEscape($error) ?>

                </div>

            <?php endif; ?>

            <?php if ($complaint): ?>

                <!-- ========================================
                     COMPLAINT SUMMARY
                ========================================= -->

                <div class="tc-summary-card">

                    <div class="tc-summary-top">

                        <div class="tc-summary-info">

                            <span class="tc-tracking-id">

                                <i class="fa-solid fa-hashtag"></i>

                                <?= tcEscape($complaint['tracking_code']) ?>

                            </span>

                            <h2>

                                <?= tcEscape($complaint['title']) ?>

                            </h2>

                            <p>

                                <i class="fa-regular fa-calendar"></i>

                                Submitted on

                                <?= tcEscape(
                                    tcDate($complaint['created_at'])
                                ) ?>

                            </p>

                        </div>

                        <div class="tc-summary-badges">

                            <span class="tc-priority <?= tcEscape($complaint['priority']) ?>">

                                <?= tcEscape(
                                    tcLabel($complaint['priority'])
                                ) ?> Priority

                            </span>

                            <span class="citizen-status <?= tcEscape($currentStatus) ?>">

                                <?= tcEscape(
                                    tcLabel($currentStatus)
                                ) ?>

                            </span>

                        </div>

                    </div>

                    <div class="tc-current-status <?= tcEscape($currentStatus) ?>">

                        <i class="fa-solid fa-circle-info"></i>

                        <div>

                            <strong>

                                Current Status:
                                <?= tcEscape(tcLabel($currentStatus)) ?>

                            </strong>

                            <p>

                                <?= tcEscape(
                                    $statusMessages[$currentStatus]
                                    ?? 'Your complaint status has been updated.'
                                ) ?>

                            </p>

                        </div>

                    </div>

                </div>

                <!-- ========================================
                     COMPLAINT PROGRESS TRACKER
                ========================================= -->

                <div class="tc-card tc-progress-card">

                    <div class="tc-card-header">

                        <div class="tc-card-icon">

                            <i class="fa-solid fa-route"></i>

                        </div>

                        <div>

                            <h3>Complaint Progress</h3>

                            <p>
                                Follow the journey of your complaint.
                            </p>

                        </div>

                    </div>

                    <?php if ($currentStatus === 'rejected'): ?>

                        <div class="tc-rejected-box">

                            <i class="fa-solid fa-circle-xmark"></i>

                            <h3>Complaint Rejected</h3>

                            <p>

                                <?= tcEscape(
                                    $complaint['rejection_reason']
                                    ?: 'No rejection reason provided.'
                                ) ?>

                            </p>

                        </div>

                    <?php else: ?>

                        <div class="tc-progress-steps">

                            <?php foreach ($progressLabels as $number => $step): ?>

                                <?php

                                $stepClass = '';

                                if (
                                    $number < $currentStep ||
                                    (
                                        $currentStep === 5 &&
                                        $number === 5
                                    )
                                ) {

                                    $stepClass = 'completed';

                                } elseif ($number === $currentStep) {

                                    $stepClass = 'current';

                                }

                                ?>

                                <div class="tc-progress-step <?= $stepClass ?>">

                                    <div class="tc-step-circle">

                                        <i class="fa-solid <?= $stepClass === 'completed'
                                            ? 'fa-check'
                                            : tcEscape($step['icon']) ?>"></i>

                                    </div>

                                    <h4>

                                        <?= tcEscape($step['title']) ?>

                                    </h4>

                                    <p>

                                        <?= tcEscape($step['description']) ?>

                                    </p>

                                </div>

                            <?php endforeach; ?>

                        </div>

                        <?php if ($currentStatus === 'reopened'): ?>

                            <div class="tc-reopened-note">

                                <i class="fa-solid fa-rotate-left"></i>

                                This complaint has been reopened.
                                Check the latest updates below.

                            </div>

                        <?php endif; ?>

                    <?php endif; ?>

                </div>

                <!-- ========================================
                     DETAILS GRID
                ========================================= -->

                <div class="tc-details-grid">

                    <!-- Complaint Information -->

                    <div class="tc-card">

                        <div class="tc-card-header">

                            <div class="tc-card-icon">

                                <i class="fa-solid fa-file-lines"></i>

                            </div>

                            <div>

                                <h3>Complaint Information</h3>

                                <p>Details of your submitted report.</p>

                            </div>

                        </div>

                        <div class="tc-card-body">

                            <div class="tc-info-row">

                                <span>Category</span>

                                <strong>

                                    <?= tcEscape(
                                        $complaint['category_name']
                                        ?? 'Uncategorized'
                                    ) ?>

                                </strong>

                            </div>

                            <div class="tc-info-row">

                                <span>Department</span>

                                <strong>

                                    <?= tcEscape(
                                        $complaint['department_name']
                                        ?? 'Not assigned'
                                    ) ?>

                                </strong>

                            </div>

                            <div class="tc-info-row">

                                <span>Priority</span>

                                <strong>

                                    <?= tcEscape(
                                        tcLabel($complaint['priority'])
                                    ) ?>

                                </strong>

                            </div>

                            <div class="tc-description">

                                <h4>Problem Description</h4>

                                <p>

                                    <?= nl2br(
                                        tcEscape($complaint['description'])
                                    ) ?>

                                </p>

                            </div>

                        </div>

                    </div>

                    <!-- Location Information -->

                    <div class="tc-card">

                        <div class="tc-card-header">

                            <div class="tc-card-icon">

                                <i class="fa-solid fa-location-dot"></i>

                            </div>

                            <div>

                                <h3>Problem Location</h3>

                                <p>Reported location details.</p>

                            </div>

                        </div>

                        <div class="tc-card-body">

                            <div class="tc-info-row">

                                <span>Address</span>

                                <strong>

                                    <?= tcEscape($complaint['address']) ?>

                                </strong>

                            </div>

                            <div class="tc-info-row">

                                <span>Area</span>

                                <strong>

                                    <?= tcEscape(
                                        $complaint['area'] ?: 'Not available'
                                    ) ?>

                                </strong>

                            </div>

                            <div class="tc-info-row">

                                <span>City</span>

                                <strong>

                                    <?= tcEscape($complaint['city']) ?>

                                </strong>

                            </div>

                            <div class="tc-info-row">

                                <span>State</span>

                                <strong>

                                    <?= tcEscape(
                                        $complaint['state'] ?? 'Not available'
                                    ) ?>

                                </strong>

                            </div>

                            <div class="tc-info-row">

                                <span>PIN Code</span>

                                <strong>

                                    <?= tcEscape(
                                        $complaint['pincode'] ?? 'Not available'
                                    ) ?>

                                </strong>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- ========================================
                     ASSIGNED OFFICER
                ========================================= -->

                <div class="tc-card">

                    <div class="tc-card-header">

                        <div class="tc-card-icon">

                            <i class="fa-solid fa-user-tie"></i>

                        </div>

                        <div>

                            <h3>Assigned Officer</h3>

                            <p>
                                Officer responsible for your complaint.
                            </p>

                        </div>

                    </div>

                    <div class="tc-card-body">

                        <?php if (!empty($complaint['officer_name'])): ?>

                            <div class="tc-officer">

                                <div class="tc-officer-avatar">

                                    <?= tcEscape(
                                        strtoupper(
                                            substr(
                                                $complaint['officer_name'],
                                                0,
                                                1
                                            )
                                        )
                                    ) ?>

                                </div>

                                <div class="tc-officer-info">

                                    <h3>

                                        <?= tcEscape(
                                            $complaint['officer_name']
                                        ) ?>

                                    </h3>

                                    <p>

                                        <?= tcEscape(
                                            $complaint['department_name']
                                            ?? 'Municipal Department'
                                        ) ?>

                                    </p>

                                    <span>Assigned Officer</span>

                                </div>

                            </div>

                        <?php else: ?>

                            <div class="tc-unassigned">

                                <i class="fa-solid fa-user-clock"></i>

                                <div>

                                    <h4>Officer Not Assigned</h4>

                                    <p>
                                        Officer details will appear once an
                                        officer is assigned.
                                    </p>

                                </div>

                            </div>

                        <?php endif; ?>

                    </div>

                </div>

                <!-- ========================================
                     RESOLUTION DETAILS
                ========================================= -->

                <?php if (
                    in_array(
                        $currentStatus,
                        ['resolved', 'closed'],
                        true
                    )
                ): ?>

                    <div class="tc-resolution-card">

                        <div class="tc-resolution-icon">

                            <i class="fa-solid fa-circle-check"></i>

                        </div>

                        <div class="tc-resolution-info">

                            <h3>Complaint Resolution</h3>

                            <p>

                                <?= nl2br(
                                    tcEscape(
                                        $complaint['resolution_description']
                                        ?: 'Your complaint has been marked as resolved.'
                                    )
                                ) ?>

                            </p>

                            <div class="tc-resolution-date">

                                <i class="fa-regular fa-calendar-check"></i>

                                Resolved on:

                                <?= tcEscape(
                                    tcDate($complaint['resolved_at'])
                                ) ?>

                            </div>

                            <?php if ($currentStatus === 'resolved'): ?>

                                <a href="<?= BASE_URL ?>citizen/complaint-feedback.php?id=<?= (int) $complaint['complaint_id'] ?>"
                                   class="citizen-btn citizen-btn-primary">

                                    <i class="fa-regular fa-star"></i>

                                    Feedback & Reopen

                                </a>

                            <?php endif; ?>

                        </div>

                    </div>

                <?php endif; ?>

                <!-- ========================================
                     COMPLAINT UPDATE TIMELINE
                ========================================= -->

                <div class="tc-card">

                    <div class="tc-card-header">

                        <div class="tc-card-icon">

                            <i class="fa-solid fa-clock-rotate-left"></i>

                        </div>

                        <div>

                            <h3>Complaint Timeline</h3>

                            <p>
                                View all updates and status changes.
                            </p>

                        </div>

                        <span class="tc-update-count">

                            <?= count($history) ?> Updates

                        </span>

                    </div>

                    <div class="tc-card-body">

                        <div class="tc-timeline">

                            <?php foreach ($history as $update): ?>

                                <div class="tc-timeline-item">

                                    <div class="tc-timeline-dot">

                                        <i class="fa-solid fa-check"></i>

                                    </div>

                                    <div class="tc-timeline-content">

                                        <div class="tc-timeline-heading">

                                            <h4>Status Updated</h4>

                                            <span>

                                                <?= tcEscape(
                                                    tcDate($update['created_at'])
                                                ) ?>

                                            </span>

                                        </div>

                                        <div class="tc-status-change">

                                            <?php if (!empty($update['old_status'])): ?>

                                                <span class="citizen-status <?= tcEscape($update['old_status']) ?>">

                                                    <?= tcEscape(
                                                        tcLabel($update['old_status'])
                                                    ) ?>

                                                </span>

                                                <i class="fa-solid fa-arrow-right"></i>

                                            <?php endif; ?>

                                            <span class="citizen-status <?= tcEscape($update['new_status']) ?>">

                                                <?= tcEscape(
                                                    tcLabel($update['new_status'])
                                                ) ?>

                                            </span>

                                        </div>

                                        <?php if (!empty($update['remarks'])): ?>

                                            <div class="tc-timeline-remarks">

                                                <?= nl2br(
                                                    tcEscape($update['remarks'])
                                                ) ?>

                                            </div>

                                        <?php endif; ?>

                                        <div class="tc-updated-by">

                                            <i class="fa-regular fa-user"></i>

                                            Updated by:

                                            <?= tcEscape(
                                                $update['updated_by_name']
                                                ?? 'System'
                                            ) ?>

                                        </div>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                            <!-- Initial Complaint Submission -->

                            <div class="tc-timeline-item">

                                <div class="tc-timeline-dot">

                                    <i class="fa-solid fa-paper-plane"></i>

                                </div>

                                <div class="tc-timeline-content">

                                    <div class="tc-timeline-heading">

                                        <h4>Complaint Submitted</h4>

                                        <span>

                                            <?= tcEscape(
                                                tcDate($complaint['created_at'])
                                            ) ?>

                                        </span>

                                    </div>

                                    <p>
                                        Your complaint was successfully
                                        registered in the system.
                                    </p>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- Bottom Actions -->

                <div class="tc-bottom-actions">

                    <a href="<?= BASE_URL ?>citizen/my-complaints.php"
                       class="citizen-btn citizen-btn-outline">

                        <i class="fa-solid fa-arrow-left"></i>

                        Back to My Complaints

                    </a>

                    <a href="<?= BASE_URL ?>citizen/view-complaint.php?id=<?= (int) $complaint['complaint_id'] ?>"
                       class="citizen-btn citizen-btn-primary">

                        <i class="fa-regular fa-eye"></i>

                        View Full Complaint

                    </a>

                </div>

            <?php elseif ($trackingCode === '' && $error === ''): ?>

                <!-- ========================================
                     DEFAULT EMPTY STATE
                ========================================= -->

                <div class="tc-empty-card">

                    <div class="tc-empty-icon">

                        <i class="fa-solid fa-location-crosshairs"></i>

                    </div>

                    <h3>Track Your Reported Problem</h3>

                    <p>
                        Enter your complaint tracking ID above to view
                        its current status, officer details and progress.
                    </p>

                    <a href="<?= BASE_URL ?>citizen/my-complaints.php"
                       class="citizen-btn citizen-btn-primary">

                        <i class="fa-solid fa-clipboard-list"></i>

                        View My Complaints

                    </a>

                </div>

            <?php endif; ?>

            <!-- Footer -->

            <footer class="tc-footer">

                &copy; <?= date('Y') ?> SmartCity Connect.
                All rights reserved.

            </footer>

        </section>

    </main>

</div>

<script src="<?= BASE_URL ?>assets/js/citizen-layout.js"></script>

</body>

</html>