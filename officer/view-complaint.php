<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notification-helper.php';

requireRole('officer');

$officerId = (int) $_SESSION['user_id'];

function vcE($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function vcLabel($value)
{
    return ucwords(str_replace('_', ' ', (string)$value));
}

$complaintId = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$complaintId || $complaintId < 1) {
    header('Location: ' . BASE_URL . 'officer/complaints.php');
    exit;
}

if (empty($_SESSION['officer_csrf'])) {
    $_SESSION['officer_csrf'] = bin2hex(random_bytes(32));
}

$success = $_SESSION['officer_success'] ?? '';
$error = $_SESSION['officer_error'] ?? '';

unset(
    $_SESSION['officer_success'],
    $_SESSION['officer_error']
);

function vcRedirect($id)
{
    header(
        'Location: ' . BASE_URL .
        'officer/view-complaint.php?id=' . $id
    );
    exit;
}

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['officer_csrf'], $token)
    ) {
        $_SESSION['officer_error'] = 'Invalid security token.';
        vcRedirect($complaintId);
    }

    $newStatus = trim((string)($_POST['status'] ?? ''));
    $remarks = trim((string)($_POST['remarks'] ?? ''));

    if (!in_array(
        $newStatus,
        ['in_progress', 'resolved'],
        true
    )) {
        $_SESSION['officer_error'] = 'Invalid status selected.';
        vcRedirect($complaintId);
    }

    if (strlen($remarks) < 10) {
        $_SESSION['officer_error'] =
            'Please enter at least 10 characters in remarks.';
        vcRedirect($complaintId);
    }

    if (strlen($remarks) > 2000) {
        $_SESSION['officer_error'] =
            'Remarks cannot exceed 2000 characters.';
        vcRedirect($complaintId);
    }

    try {

        $pdo->beginTransaction();

        // Lock and verify complaint ownership
        $stmt = $pdo->prepare("
            SELECT
                complaint_id,
                user_id,
                title,
                tracking_code,
                status
            FROM complaints
            WHERE complaint_id = :complaint_id
              AND assigned_officer_id = :officer_id
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([
            ':complaint_id' => $complaintId,
            ':officer_id' => $officerId
        ]);

        $current = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$current) {
            throw new RuntimeException(
                'Complaint not found or not assigned to you.'
            );
        }

        $oldStatus = $current['status'];

        // Restrict status transitions
        $allowedTransitions = [
            'assigned' => ['in_progress'],
            'verified' => ['in_progress'],
            'reopened' => ['in_progress'],
            'in_progress' => ['resolved']
        ];

        $allowedNext = $allowedTransitions[$oldStatus] ?? [];

        if (!in_array($newStatus, $allowedNext, true)) {
            throw new RuntimeException(
                'This status change is not allowed.'
            );
        }

        // Update complaint
        $updateStmt = $pdo->prepare("
            UPDATE complaints
            SET
                status = :status,
                resolution_description =
                    CASE
                        WHEN :check_status = 'resolved'
                        THEN :resolution
                        ELSE resolution_description
                    END,
                resolved_at =
                    CASE
                        WHEN :check_resolved = 'resolved'
                        THEN NOW()
                        ELSE NULL
                    END
            WHERE complaint_id = :complaint_id
              AND assigned_officer_id = :officer_id
        ");

        $updateStmt->execute([
            ':status' => $newStatus,
            ':check_status' => $newStatus,
            ':resolution' => $remarks,
            ':check_resolved' => $newStatus,
            ':complaint_id' => $complaintId,
            ':officer_id' => $officerId
        ]);

        // Save status history
        $historyStmt = $pdo->prepare("
            INSERT INTO complaint_updates
            (
                complaint_id,
                updated_by,
                old_status,
                new_status,
                remarks
            )
            VALUES
            (
                :complaint_id,
                :updated_by,
                :old_status,
                :new_status,
                :remarks
            )
        ");

        $historyStmt->execute([
            ':complaint_id' => $complaintId,
            ':updated_by' => $officerId,
            ':old_status' => $oldStatus,
            ':new_status' => $newStatus,
            ':remarks' => $remarks
        ]);

        // Notify citizen before committing the transaction
        $message = 'Your complaint "' . $current['title'] .
            '" (Tracking ID: ' . $current['tracking_code'] .
            ') has been updated to ' . vcLabel($newStatus) . '.';

        if (!createNotification(
            $pdo,
            (int)$current['user_id'],
            $complaintId,
            $message
        )) {
            throw new RuntimeException('Unable to create citizen notification.');
        }

        $pdo->commit();

        $_SESSION['officer_success'] =
            'Complaint status updated and citizen notified successfully.';

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Officer Update: ' . $e->getMessage());

        $_SESSION['officer_error'] =
            ($e instanceof RuntimeException && !($e instanceof PDOException))
            ? $e->getMessage()
            : 'Unable to update complaint.';
    }

    vcRedirect($complaintId);
}

// Fetch complaint details
try {

    $stmt = $pdo->prepare("
        SELECT
            c.*,
            u.name AS citizen_name,
            u.email AS citizen_email,
            u.mobile AS citizen_mobile,
            cat.category_name

        FROM complaints c

        LEFT JOIN users u
            ON c.user_id = u.user_id

        LEFT JOIN categories cat
            ON c.category_id = cat.category_id

        WHERE c.complaint_id = :complaint_id
          AND c.assigned_officer_id = :officer_id

        LIMIT 1
    ");

    $stmt->execute([
        ':complaint_id' => $complaintId,
        ':officer_id' => $officerId
    ]);

    $complaint = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$complaint) {
        http_response_code(404);
        exit('Complaint not found or access denied.');
    }

    // Complaint images
    $imageStmt = $pdo->prepare("
        SELECT image_path
        FROM complaint_images
        WHERE complaint_id = :complaint_id
        ORDER BY uploaded_at ASC
    ");

    $imageStmt->execute([
        ':complaint_id' => $complaintId
    ]);

    $images = $imageStmt->fetchAll(PDO::FETCH_ASSOC);

    // Complaint history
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

        ORDER BY cu.created_at DESC, cu.update_id DESC
    ");

    $historyStmt->execute([
        ':complaint_id' => $complaintId
    ]);

    $history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log('Officer Complaint Details: ' . $e->getMessage());

    http_response_code(500);
    exit('Unable to load complaint details.');
}

$currentStatus = $complaint['status'];

$nextStatuses = [
    'assigned' => ['in_progress'],
    'verified' => ['in_progress'],
    'reopened' => ['in_progress'],
    'in_progress' => ['resolved']
];

$availableStatuses = $nextStatuses[$currentStatus] ?? [];

// ========================================
// COMPLETE ADDRESS
// ========================================

$addressParts = array_filter([
    $complaint['address'] ?? '',
    $complaint['area'] ?? '',
    $complaint['city'] ?? '',
    $complaint['state'] ?? '',
    $complaint['pincode'] ?? ''
], function ($value) {
    return trim((string) $value) !== '';
});

$fullAddress = implode(', ', $addressParts);

// ========================================
// VALID COMPLAINT IMAGES
// ========================================

$validImages = [];

foreach ($images as $image) {

    $imagePath = $image['image_path'] ?? '';

    if (preg_match(
        '~^uploads/complaints/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$~i',
        $imagePath
    )) {
        $validImages[] = $imagePath;
    }
}

// ========================================
// COMPLAINT PROGRESS
// ========================================

$progressSteps = [
    'pending' => 'Reported',
    'verified' => 'Verified',
    'assigned' => 'Assigned',
    'in_progress' => 'In Progress',
    'resolved' => 'Resolved'
];

$progressLevels = [
    'pending' => 1,
    'verified' => 2,
    'assigned' => 3,
    'in_progress' => 4,
    'resolved' => 5,
    'closed' => 5,
    'reopened' => 3
];

$currentProgress = $progressLevels[$currentStatus] ?? 0;

$progressIcons = [
    'fa-file-circle-check',
    'fa-shield-halved',
    'fa-user-check',
    'fa-screwdriver-wrench',
    'fa-circle-check'
];

function ovcDate($value)
{
    if (empty($value)) {
        return 'Not available';
    }

    $timestamp = strtotime($value);

    return $timestamp !== false
        ? date('d M Y, h:i A', $timestamp)
        : 'Not available';
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Complaint Details | SmartCity Connect</title>

    <!-- Common Officer Layout -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/officer-layout.css">

    <!-- Page CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/officer-view-complaint.css">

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

            <div class="ovc-breadcrumb">

                <a href="<?= BASE_URL ?>officer/dashboard.php">

                    <i class="fa-solid fa-house"></i>

                    Dashboard

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <a href="<?= BASE_URL ?>officer/complaints.php">

                    My Complaints

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>Complaint Details</span>

            </div>

            <!-- ========================================
                 PAGE HEADING
            ========================================= -->

            <div class="ovc-page-heading">

                <div>

                    <h2>Complaint Details</h2>

                    <p>

                        Review complaint information,
                        evidence and update its progress.

                    </p>

                </div>

                <a href="<?= BASE_URL ?>officer/complaints.php"
                   class="officer-btn officer-btn-outline">

                    <i class="fa-solid fa-arrow-left"></i>

                    Back to Complaints

                </a>

            </div>

            <!-- ========================================
                 ALERT MESSAGES
            ========================================= -->

            <?php if ($success): ?>

                <div class="officer-alert success"
                     role="status">

                    <i class="fa-solid fa-circle-check"></i>

                    <?= vcE($success) ?>

                </div>

            <?php endif; ?>

            <?php if ($error): ?>

                <div class="officer-alert error"
                     role="alert">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= vcE($error) ?>

                </div>

            <?php endif; ?>

            <!-- ========================================
                 COMPLAINT SUMMARY
            ========================================= -->

            <section class="ovc-hero">

                <div class="ovc-hero-content">

                    <div class="ovc-hero-label">

                        <i class="fa-solid fa-clipboard-list"></i>

                        COMPLAINT #<?= (int) $complaintId ?>

                    </div>

                    <h2><?= vcE($complaint['title']) ?></h2>

                    <div class="ovc-hero-meta">

                        <span>

                            <i class="fa-solid fa-hashtag"></i>

                            <?= vcE($complaint['tracking_code']) ?>

                        </span>

                        <span>

                            <i class="fa-regular fa-calendar"></i>

                            <?= vcE(ovcDate($complaint['created_at'])) ?>

                        </span>

                    </div>

                </div>

                <div class="ovc-hero-status">

                    <span>Current Status</span>

                    <div class="officer-status <?= vcE($currentStatus) ?>">

                        <?= vcE(vcLabel($currentStatus)) ?>

                    </div>

                    <div class="officer-priority <?= vcE($complaint['priority']) ?>">

                        <i class="fa-solid fa-flag"></i>

                        <?= vcE(vcLabel($complaint['priority'])) ?>

                        Priority

                    </div>

                </div>

            </section>

            <!-- ========================================
                 COMPLAINT PROGRESS
            ========================================= -->

            <section class="ovc-card ovc-progress-card">

                <div class="ovc-card-heading">

                    <div class="ovc-heading-icon">

                        <i class="fa-solid fa-route"></i>

                    </div>

                    <div>

                        <h3>Complaint Progress</h3>

                        <p>Current complaint lifecycle stage</p>

                    </div>

                </div>

                <?php if ($currentStatus === 'rejected'): ?>

                    <div class="ovc-progress-message rejected">

                        <i class="fa-solid fa-circle-xmark"></i>

                        This complaint has been rejected.

                    </div>

                <?php else: ?>

                    <div class="ovc-progress-steps">

                        <?php
                        $stepIndex = 0;

                        foreach ($progressSteps as $key => $label):

                            $stepIndex++;

                            $stepClass = '';

                            if ($stepIndex < $currentProgress) {
                                $stepClass = 'completed';
                            } elseif ($stepIndex === $currentProgress) {
                                $stepClass = 'current';
                            }
                        ?>

                            <div class="ovc-step <?= $stepClass ?>">

                                <div class="ovc-step-icon">

                                    <i class="fa-solid <?= vcE(
                                        $stepIndex < $currentProgress
                                        ? 'fa-check'
                                        : $progressIcons[$stepIndex - 1]
                                    ) ?>"></i>

                                </div>

                                <strong><?= vcE($label) ?></strong>

                                <small>

                                    <?php if ($stepIndex < $currentProgress): ?>

                                        Completed

                                    <?php elseif ($stepIndex === $currentProgress): ?>

                                        Current Stage

                                    <?php else: ?>

                                        Upcoming

                                    <?php endif; ?>

                                </small>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <?php if ($currentStatus === 'reopened'): ?>

                        <div class="ovc-progress-message reopened">

                            <i class="fa-solid fa-rotate-left"></i>

                            This complaint has been reopened
                            and requires further action.

                        </div>

                    <?php elseif ($currentStatus === 'closed'): ?>

                        <div class="ovc-progress-message closed">

                            <i class="fa-solid fa-circle-check"></i>

                            This complaint has been closed.

                        </div>

                    <?php endif; ?>

                <?php endif; ?>

            </section>

            <!-- ========================================
                 MAIN CONTENT GRID
            ========================================= -->

            <div class="ovc-grid">

                <div class="ovc-main-column">

                    <!-- Complaint Information -->

                    <section class="ovc-card">

                        <div class="ovc-card-heading">

                            <div class="ovc-heading-icon">

                                <i class="fa-solid fa-file-lines"></i>

                            </div>

                            <div>

                                <h3>Complaint Information</h3>

                                <p>Basic details of the reported issue</p>

                            </div>

                        </div>

                        <div class="ovc-details-grid">

                            <div class="ovc-detail">

                                <label>Tracking ID</label>

                                <p class="ovc-tracking">

                                    <?= vcE($complaint['tracking_code']) ?>

                                </p>

                            </div>

                            <div class="ovc-detail">

                                <label>Category</label>

                                <p>

                                    <?= vcE(
                                        $complaint['category_name']
                                        ?? 'Not available'
                                    ) ?>

                                </p>

                            </div>

                            <div class="ovc-detail">

                                <label>Priority Level</label>

                                <span class="officer-priority <?= vcE($complaint['priority']) ?>">

                                    <?= vcE(vcLabel($complaint['priority'])) ?>

                                </span>

                            </div>

                            <div class="ovc-detail">

                                <label>Complaint Status</label>

                                <span class="officer-status <?= vcE($currentStatus) ?>">

                                    <?= vcE(vcLabel($currentStatus)) ?>

                                </span>

                            </div>

                            <div class="ovc-detail">

                                <label>Reported Date</label>

                                <p>

                                    <?= vcE(ovcDate($complaint['created_at'])) ?>

                                </p>

                            </div>

                            <div class="ovc-detail">

                                <label>Last Updated</label>

                                <p>

                                    <?= vcE(ovcDate(
                                        $complaint['updated_at'] ?? null
                                    )) ?>

                                </p>

                            </div>

                        </div>

                        <div class="ovc-description-box">

                            <h4>Problem Description</h4>

                            <p>

                                <?= nl2br(vcE(
                                    $complaint['description']
                                )) ?>

                            </p>

                        </div>

                    </section>

                    <!-- ========================================
                         LOCATION WITHOUT MAP
                    ========================================= -->

                    <section class="ovc-card">

                        <div class="ovc-card-heading">

                            <div class="ovc-heading-icon">

                                <i class="fa-solid fa-location-dot"></i>

                            </div>

                            <div>

                                <h3>Complaint Location</h3>

                                <p>Address of the reported problem</p>

                            </div>

                        </div>

                        <div class="ovc-address-box">

                            <div class="ovc-address-icon">

                                <i class="fa-solid fa-location-dot"></i>

                            </div>

                            <div>

                                <h4>Complete Address</h4>

                                <p>

                                    <?= vcE(
                                        $fullAddress !== ''
                                        ? $fullAddress
                                        : 'Address not available'
                                    ) ?>

                                </p>

                            </div>

                        </div>

                        <div class="ovc-details-grid">

                            <div class="ovc-detail ovc-full">

                                <label>Street Address</label>

                                <p>

                                    <?= vcE(
                                        $complaint['address']
                                        ?? 'Not available'
                                    ) ?>

                                </p>

                            </div>

                            <div class="ovc-detail">

                                <label>Area / Locality</label>

                                <p>

                                    <?= vcE(
                                        $complaint['area']
                                        ?? 'Not available'
                                    ) ?>

                                </p>

                            </div>

                            <div class="ovc-detail">

                                <label>City</label>

                                <p>

                                    <?= vcE(
                                        $complaint['city']
                                        ?? 'Not available'
                                    ) ?>

                                </p>

                            </div>

                            <div class="ovc-detail">

                                <label>State</label>

                                <p>

                                    <?= vcE(
                                        $complaint['state']
                                        ?? 'Not available'
                                    ) ?>

                                </p>

                            </div>

                            <div class="ovc-detail">

                                <label>PIN Code</label>

                                <p>

                                    <?= vcE(
                                        $complaint['pincode']
                                        ?? 'Not available'
                                    ) ?>

                                </p>

                            </div>

                        </div>

                    </section>

                    <!-- ========================================
                         PHOTO EVIDENCE
                    ========================================= -->

                    <section class="ovc-card">

                        <div class="ovc-card-heading">

                            <div class="ovc-heading-icon">

                                <i class="fa-solid fa-images"></i>

                            </div>

                            <div>

                                <h3>Uploaded Evidence</h3>

                                <p>Photos submitted by the citizen</p>

                            </div>

                            <span class="ovc-photo-count">

                                <?= count($validImages) ?> Photos

                            </span>

                        </div>

                        <?php if (!empty($validImages)): ?>

                            <div class="ovc-image-grid">

                                <?php foreach ($validImages as $index => $imagePath): ?>

                                    <a href="<?= vcE(BASE_URL . $imagePath) ?>"
                                       class="ovc-image-item"
                                       target="_blank"
                                       rel="noopener noreferrer">

                                        <img src="<?= vcE(BASE_URL . $imagePath) ?>"
                                             alt="Complaint evidence <?= $index + 1 ?>"
                                             loading="lazy">

                                        <div class="ovc-image-overlay">

                                            <i class="fa-solid fa-expand"></i>

                                            View Photo

                                        </div>

                                        <span class="ovc-image-number">

                                            <?= $index + 1 ?>

                                        </span>

                                    </a>

                                <?php endforeach; ?>

                            </div>

                            <p class="ovc-image-note">

                                <i class="fa-solid fa-circle-info"></i>

                                Click on any photo to view its full size.

                            </p>

                        <?php else: ?>

                            <div class="ovc-empty">

                                <div class="ovc-empty-icon">

                                    <i class="fa-regular fa-image"></i>

                                </div>

                                <h4>No Evidence Available</h4>

                                <p>No supported complaint photos are available.</p>

                            </div>

                        <?php endif; ?>

                    </section>

                    <!-- ========================================
                         COMPLAINT HISTORY
                    ========================================= -->

                    <section class="ovc-card">

                        <div class="ovc-card-heading">

                            <div class="ovc-heading-icon">

                                <i class="fa-solid fa-clock-rotate-left"></i>

                            </div>

                            <div>

                                <h3>Complaint History</h3>

                                <p>Status updates and activity timeline</p>

                            </div>

                        </div>

                        <div class="ovc-timeline">

                            <?php foreach ($history as $item): ?>

                                <div class="ovc-timeline-item">

                                    <div class="ovc-timeline-icon">

                                        <i class="fa-solid fa-check"></i>

                                    </div>

                                    <div class="ovc-timeline-content">

                                        <div class="ovc-timeline-top">

                                            <h4>

                                                <?= vcE(
                                                    vcLabel($item['new_status'])
                                                ) ?>

                                            </h4>

                                            <span>

                                                <?= vcE(
                                                    ovcDate($item['created_at'])
                                                ) ?>

                                            </span>

                                        </div>

                                        <?php if (!empty($item['old_status'])): ?>

                                            <div class="ovc-status-transition">

                                                <span class="officer-status <?= vcE($item['old_status']) ?>">

                                                    <?= vcE(vcLabel($item['old_status'])) ?>

                                                </span>

                                                <i class="fa-solid fa-arrow-right"></i>

                                                <span class="officer-status <?= vcE($item['new_status']) ?>">

                                                    <?= vcE(vcLabel($item['new_status'])) ?>

                                                </span>

                                            </div>

                                        <?php endif; ?>

                                        <?php if (!empty($item['remarks'])): ?>

                                            <p>

                                                <?= nl2br(vcE($item['remarks'])) ?>

                                            </p>

                                        <?php endif; ?>

                                        <small>

                                            <i class="fa-regular fa-user"></i>

                                            Updated by

                                            <?= vcE(
                                                $item['updated_by_name']
                                                ?? 'System'
                                            ) ?>

                                        </small>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                            <!-- Initial Complaint Submission -->

                            <div class="ovc-timeline-item">

                                <div class="ovc-timeline-icon initial">

                                    <i class="fa-solid fa-file-circle-check"></i>

                                </div>

                                <div class="ovc-timeline-content">

                                    <div class="ovc-timeline-top">

                                        <h4>Complaint Submitted</h4>

                                        <span>

                                            <?= vcE(
                                                ovcDate($complaint['created_at'])
                                            ) ?>

                                        </span>

                                    </div>

                                    <p>

                                        Complaint successfully submitted
                                        by the citizen.

                                    </p>

                                    <small>

                                        <i class="fa-regular fa-user"></i>

                                        <?= vcE(
                                            $complaint['citizen_name']
                                            ?? 'Citizen'
                                        ) ?>

                                    </small>

                                </div>

                            </div>

                        </div>

                    </section>

                </div>

                <!-- ========================================
                     RIGHT SIDE COLUMN
                ========================================= -->

                <div class="ovc-side-column">

                    <!-- Citizen Information -->

                    <section class="ovc-card">

                        <div class="ovc-card-heading">

                            <div class="ovc-heading-icon">

                                <i class="fa-solid fa-user"></i>

                            </div>

                            <div>

                                <h3>Citizen Information</h3>

                                <p>Reported by</p>

                            </div>

                        </div>

                        <div class="ovc-citizen-profile">

                            <div class="ovc-citizen-avatar">

                                <?= vcE(strtoupper(substr(
                                    $complaint['citizen_name'] ?? 'C',
                                    0,
                                    1
                                ))) ?>

                            </div>

                            <div>

                                <h4>

                                    <?= vcE(
                                        $complaint['citizen_name']
                                        ?? 'Citizen'
                                    ) ?>

                                </h4>

                                <span>Registered Citizen</span>

                            </div>

                        </div>

                        <div class="ovc-contact-item">

                            <div class="ovc-contact-icon">

                                <i class="fa-regular fa-envelope"></i>

                            </div>

                            <div>

                                <label>Email Address</label>

                                <p>

                                    <?= vcE(
                                        $complaint['citizen_email']
                                        ?? 'Not available'
                                    ) ?>

                                </p>

                            </div>

                        </div>

                        <div class="ovc-contact-item">

                            <div class="ovc-contact-icon">

                                <i class="fa-solid fa-phone"></i>

                            </div>

                            <div>

                                <label>Mobile Number</label>

                                <p>

                                    <?= vcE(
                                        $complaint['citizen_mobile']
                                        ?? 'Not available'
                                    ) ?>

                                </p>

                            </div>

                        </div>

                    </section>

                    <!-- ========================================
                         UPDATE COMPLAINT STATUS
                    ========================================= -->

                    <section class="ovc-card ovc-update-card">

                        <div class="ovc-card-heading">

                            <div class="ovc-heading-icon">

                                <i class="fa-solid fa-clipboard-check"></i>

                            </div>

                            <div>

                                <h3>Update Complaint</h3>

                                <p>Manage complaint progress</p>

                            </div>

                        </div>

                        <div class="ovc-current-status">

                            <span>Current Status</span>

                            <span class="officer-status <?= vcE($currentStatus) ?>">

                                <?= vcE(vcLabel($currentStatus)) ?>

                            </span>

                        </div>

                        <?php if (!empty($availableStatuses)): ?>

                            <form method="POST"
                                  id="ovcUpdateForm"
                                  action="<?= BASE_URL ?>officer/view-complaint.php?id=<?= (int) $complaintId ?>">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= vcE($_SESSION['officer_csrf']) ?>">

                                <div class="officer-form-group">

                                    <label for="status">

                                        New Status

                                        <span class="ovc-required">*</span>

                                    </label>

                                    <select name="status"
                                            id="status"
                                            class="officer-form-control"
                                            required>

                                        <option value="">

                                            Select New Status

                                        </option>

                                        <?php foreach ($availableStatuses as $option): ?>

                                            <option value="<?= vcE($option) ?>">

                                                <?= vcE(vcLabel($option)) ?>

                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                                <div class="officer-form-group">

                                    <label for="remarks">

                                        Work / Resolution Remarks

                                        <span class="ovc-required">*</span>

                                    </label>

                                    <textarea name="remarks"
                                              id="remarks"
                                              class="officer-form-control"
                                              rows="6"
                                              minlength="10"
                                              maxlength="2000"
                                              placeholder="Describe the work completed or action taken..."
                                              required></textarea>

                                    <div class="ovc-textarea-footer">

                                        <small>Minimum 10 characters</small>

                                        <small id="ovcCharacterCount">

                                            0 / 2000

                                        </small>

                                    </div>

                                </div>

                                <div class="ovc-notify-info">

                                    <i class="fa-regular fa-bell"></i>

                                    <p>

                                        The citizen will automatically
                                        receive a notification when
                                        the status is updated.

                                    </p>

                                </div>

                                <button type="submit"
                                        class="officer-btn officer-btn-primary ovc-submit-btn">

                                    <i class="fa-solid fa-floppy-disk"></i>

                                    Save Status Update

                                </button>

                            </form>

                        <?php else: ?>

                            <div class="ovc-locked">

                                <div class="ovc-locked-icon">

                                    <i class="fa-solid <?= in_array(
                                        $currentStatus,
                                        ['resolved', 'closed'],
                                        true
                                    ) ? 'fa-circle-check' : 'fa-lock' ?>"></i>

                                </div>

                                <h4>No Further Action Available</h4>

                                <p>

                                    This complaint cannot be updated
                                    from its current status.

                                </p>

                            </div>

                        <?php endif; ?>

                    </section>

                    <!-- ========================================
                         RESOLUTION DETAILS
                    ========================================= -->

                    <?php if (!empty($complaint['resolution_description'])): ?>

                        <section class="ovc-card">

                            <div class="ovc-card-heading">

                                <div class="ovc-heading-icon">

                                    <i class="fa-solid fa-circle-check"></i>

                                </div>

                                <div>

                                    <h3>Resolution Details</h3>

                                    <p>

                                        <?= in_array(
                                            $currentStatus,
                                            ['resolved', 'closed'],
                                            true
                                        )
                                        ? 'Completed work information'
                                        : 'Previously recorded resolution' ?>

                                    </p>

                                </div>

                            </div>

                            <div class="ovc-resolution-box">

                                <h4>Resolution Remarks</h4>

                                <p>

                                    <?= nl2br(vcE(
                                        $complaint['resolution_description']
                                    )) ?>

                                </p>

                                <?php if (!empty($complaint['resolved_at'])): ?>

                                    <div class="ovc-resolution-date">

                                        <i class="fa-regular fa-calendar-check"></i>

                                        <?= vcE(
                                            ovcDate($complaint['resolved_at'])
                                        ) ?>

                                    </div>

                                <?php endif; ?>

                            </div>

                        </section>

                    <?php endif; ?>

                    <!-- Rejection Details -->

                    <?php if (
                        $currentStatus === 'rejected' &&
                        !empty($complaint['rejection_reason'])
                    ): ?>

                        <section class="ovc-card">

                            <div class="ovc-card-heading">

                                <div class="ovc-heading-icon red">

                                    <i class="fa-solid fa-circle-xmark"></i>

                                </div>

                                <div>

                                    <h3>Rejection Details</h3>

                                    <p>Reason for complaint rejection</p>

                                </div>

                            </div>

                            <div class="ovc-rejection-box">

                                <?= nl2br(vcE(
                                    $complaint['rejection_reason']
                                )) ?>

                            </div>

                        </section>

                    <?php endif; ?>

                    <!-- ========================================
                         OFFICER GUIDELINES
                    ========================================= -->

                    <section class="ovc-guidelines">

                        <div class="ovc-guidelines-heading">

                            <i class="fa-solid fa-shield-halved"></i>

                            <h3>Officer Guidelines</h3>

                        </div>

                        <div class="ovc-guideline-item">

                            <i class="fa-solid fa-check"></i>

                            <span>Review all complaint details carefully.</span>

                        </div>

                        <div class="ovc-guideline-item">

                            <i class="fa-solid fa-check"></i>

                            <span>Verify the submitted photo evidence.</span>

                        </div>

                        <div class="ovc-guideline-item">

                            <i class="fa-solid fa-check"></i>

                            <span>Provide clear and accurate work remarks.</span>

                        </div>

                        <div class="ovc-guideline-item">

                            <i class="fa-solid fa-check"></i>

                            <span>Mark resolved only after completing the work.</span>

                        </div>

                    </section>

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

<!-- Common Officer JavaScript -->

<script src="<?= BASE_URL ?>assets/js/officer-layout.js"></script>

<!-- Page Specific JavaScript -->

<script>

document.addEventListener("DOMContentLoaded", function () {

    const remarks = document.getElementById("remarks");

    const counter = document.getElementById(
        "ovcCharacterCount"
    );

    const form = document.getElementById(
        "ovcUpdateForm"
    );

    const status = document.getElementById("status");

    // Remarks Character Counter

    if (remarks && counter) {

        function updateCounter() {

            counter.textContent =
                remarks.value.length + " / 2000";

            counter.classList.toggle(
                "limit",
                remarks.value.length >= 1900
            );
        }

        remarks.addEventListener(
            "input",
            updateCounter
        );

        updateCounter();
    }

    // Status Update Confirmation

    if (form && status && remarks) {

        form.addEventListener("submit", function (event) {

            if (remarks.value.trim().length < 10) {

                event.preventDefault();

                alert(
                    "Please enter at least 10 characters in remarks."
                );

                remarks.focus();

                return;
            }

            let message =
                "Are you sure you want to update this complaint?";

            if (status.value === "resolved") {

                message =
                    "Are you sure the complaint has been completely resolved? " +
                    "The citizen will receive a notification.";
            }

            if (!window.confirm(message)) {

                event.preventDefault();
            }
        });
    }

});

</script>

</body>

</html>