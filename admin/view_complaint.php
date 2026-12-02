<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');


// ========================================
// HELPER FUNCTIONS
// ========================================

function avE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function avLabel($value)
{
    return ucwords(str_replace('_', ' ', (string) $value));
}

function avDate($value)
{
    if (empty($value)) {
        return 'Not available';
    }

    $timestamp = strtotime($value);

    return $timestamp !== false
        ? date('d M Y, h:i A', $timestamp)
        : 'Not available';
}


// ========================================
// COMPLAINT ID
// ========================================

$complaintId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$complaintId || $complaintId < 1) {

    header(
        'Location: ' . BASE_URL .
        'admin/manage_complaints.php'
    );

    exit;
}


// ========================================
// CSRF TOKEN
// ========================================

if (empty($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

}


// ========================================
// FLASH MESSAGES
// ========================================

$successMessage = $_SESSION['admin_success'] ?? '';

$errorMessage = $_SESSION['admin_error'] ?? '';

unset(
    $_SESSION['admin_success'],
    $_SESSION['admin_error']
);


// ========================================
// DEFAULT VALUES
// ========================================

$complaint = null;

$departments = [];

$officers = [];

$images = [];

$history = [];

$error = '';


// ========================================
// FETCH DATABASE RECORDS
// ========================================

try {

    // Complaint details

    $stmt = $pdo->prepare("
        SELECT

            c.*,

            u.name AS citizen_name,
            u.email AS citizen_email,
            u.mobile AS citizen_mobile,

            cat.category_name,

            d.department_name,

            officer.name AS assigned_officer_name

        FROM complaints c

        LEFT JOIN users u
            ON c.user_id = u.user_id

        LEFT JOIN categories cat
            ON c.category_id = cat.category_id

        LEFT JOIN departments d
            ON c.department_id = d.department_id

        LEFT JOIN users officer
            ON c.assigned_officer_id = officer.user_id

        WHERE c.complaint_id = :id

        LIMIT 1
    ");

    $stmt->execute([
        ':id' => $complaintId
    ]);

    $complaint = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$complaint) {

        http_response_code(404);

        $error = 'Complaint not found.';

    } else {

        // Active departments

        $departments = $pdo->query("
            SELECT
                department_id,
                department_name

            FROM departments

            WHERE status = 'active'

            ORDER BY department_name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);


        // Eligible officers

        $officers = $pdo->query("
            SELECT

                u.user_id,
                u.name,
                u.department_id,
                d.department_name

            FROM users u

            INNER JOIN departments d
                ON u.department_id = d.department_id

            WHERE u.role = 'officer'

            AND u.status = 'active'

            AND d.status = 'active'

            ORDER BY u.name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);


        // Uploaded evidence

        $stmt = $pdo->prepare("
            SELECT
                image_path,
                uploaded_at

            FROM complaint_images

            WHERE complaint_id = :id

            ORDER BY uploaded_at ASC
        ");

        $stmt->execute([
            ':id' => $complaintId
        ]);

        $images = $stmt->fetchAll(PDO::FETCH_ASSOC);


        // Complaint history

        $stmt = $pdo->prepare("
            SELECT

                cu.old_status,
                cu.new_status,
                cu.remarks,
                cu.created_at,

                u.name AS updated_by_name,
                u.role AS updated_by_role

            FROM complaint_updates cu

            LEFT JOIN users u
                ON cu.updated_by = u.user_id

            WHERE cu.complaint_id = :id

            ORDER BY
                cu.created_at DESC,
                cu.update_id DESC
        ");

        $stmt->execute([
            ':id' => $complaintId
        ]);

        $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

    }

} catch (PDOException $e) {

    error_log($e->getMessage());

    $error = 'Unable to load complaint details.';

}


// ========================================
// STATUS OPTIONS
// ========================================

$statusOptions = [

    'pending' => 'Pending',

    'verified' => 'Verified',

    'assigned' => 'Assigned',

    'in_progress' => 'In Progress',

    'resolved' => 'Resolved',

    'rejected' => 'Rejected',

    'reopened' => 'Reopened',

    'closed' => 'Closed'

];

$currentStatus = $complaint['status'] ?? 'pending';

$currentDepartmentId = (int) (
    $complaint['department_id'] ?? 0
);

$currentOfficerId = (int) (
    $complaint['assigned_officer_id'] ?? 0
);


// ========================================
// COMPLAINT PROGRESS
// ========================================

$progressSteps = [

    [
        'title' => 'Reported',
        'icon' => 'fa-file-lines'
    ],

    [
        'title' => 'Verified',
        'icon' => 'fa-circle-check'
    ],

    [
        'title' => 'Assigned',
        'icon' => 'fa-user-shield'
    ],

    [
        'title' => 'In Progress',
        'icon' => 'fa-screwdriver-wrench'
    ],

    [
        'title' => 'Resolved',
        'icon' => 'fa-check-double'
    ]

];

$progressLevels = [

    'pending' => 1,

    'verified' => 2,

    'assigned' => 3,

    'in_progress' => 4,

    'resolved' => 5,

    'closed' => 5,

    'reopened' => 3,

    'rejected' => 0

];

$currentProgress = $progressLevels[$currentStatus] ?? 0;


// ========================================
// COMPLETE ADDRESS
// ========================================

$addressParts = [

    $complaint['address'] ?? '',

    $complaint['area'] ?? '',

    $complaint['city'] ?? '',

    $complaint['state'] ?? '',

    $complaint['pincode'] ?? ''

];

$addressParts = array_filter(
    $addressParts,
    function ($value) {
        return trim((string) $value) !== '';
    }
);

$fullAddress = implode(', ', $addressParts);


// ========================================
// VALID IMAGE PATHS
// ========================================

$validImages = [];

foreach ($images as $image) {

    $path = ltrim($image['image_path'], '/');

    if (preg_match(
        '~^uploads/complaints/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$~i',
        $path
    )) {

        $image['image_path'] = $path;

        $validImages[] = $image;

    }

}


// ========================================
// CHECK CURRENT ASSIGNMENT
// ========================================

$departmentAvailable = $currentDepartmentId === 0;

$officerAvailable = $currentOfficerId === 0;

foreach ($departments as $department) {

    if ((int) $department['department_id'] === $currentDepartmentId) {

        $departmentAvailable = true;

    }

}

foreach ($officers as $officer) {

    if (
        (int) $officer['user_id'] === $currentOfficerId
        && (int) $officer['department_id'] === $currentDepartmentId
    ) {

        $officerAvailable = true;

    }

}

$assignmentUnavailable =
    !$departmentAvailable || !$officerAvailable;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Complaint Details | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/view-complaint.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content av-page">


            <!-- PAGE HEADER -->

            <div class="admin-page-header">

                <div>

                    <div class="av-breadcrumb">

                        <a href="<?= BASE_URL ?>admin/dashboard.php">
                            Dashboard
                        </a>

                        <i class="fa-solid fa-chevron-right"></i>

                        <a href="<?= BASE_URL ?>admin/manage_complaints.php">
                            Complaints
                        </a>

                        <i class="fa-solid fa-chevron-right"></i>

                        <span>Details</span>

                    </div>

                    <h1>Complaint Details</h1>

                    <p>
                        Review complaint information,
                        assignment and status history.
                    </p>

                </div>

                <div class="admin-page-actions">

                    <a href="<?= BASE_URL ?>admin/manage_complaints.php"
                       class="admin-btn admin-btn-outline">

                        <i class="fa-solid fa-arrow-left"></i>

                        Back to Complaints

                    </a>

                </div>

            </div>


            <!-- SUCCESS MESSAGE -->

            <?php if ($successMessage): ?>

                <div class="admin-alert admin-alert-success">

                    <i class="fa-solid fa-circle-check"></i>

                    <div class="admin-alert-content">

                        <?= avE($successMessage) ?>

                    </div>

                    <button type="button"
                            class="admin-alert-close"
                            data-admin-dismiss
                            aria-label="Dismiss message">

                        <i class="fa-solid fa-xmark"></i>

                    </button>

                </div>

            <?php endif; ?>


            <!-- ERROR MESSAGE -->

            <?php if ($errorMessage): ?>

                <div class="admin-alert admin-alert-error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <div class="admin-alert-content">

                        <?= avE($errorMessage) ?>

                    </div>

                </div>

            <?php endif; ?>


            <?php if ($error): ?>

                <div class="admin-alert admin-alert-error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <div class="admin-alert-content">

                        <?= avE($error) ?>

                    </div>

                </div>

            <?php else: ?>


                <!-- COMPLAINT SUMMARY -->

                <div class="admin-card av-summary-card">

                    <div class="av-summary-top">

                        <div class="av-summary-info">

                            <span class="av-tracking-code">

                                <i class="fa-solid fa-hashtag"></i>

                                <?= avE($complaint['tracking_code']) ?>

                            </span>

                            <h2><?= avE($complaint['title']) ?></h2>

                            <div class="av-summary-meta">

                                <span>

                                    <i class="fa-regular fa-calendar"></i>

                                    <?= avE(avDate($complaint['created_at'])) ?>

                                </span>

                                <span>

                                    <i class="fa-solid fa-tag"></i>

                                    <?= avE(
                                        $complaint['category_name']
                                        ?? 'Uncategorized'
                                    ) ?>

                                </span>

                            </div>

                        </div>


                        <div class="av-summary-badges">

                            <span class="admin-status <?= avE($currentStatus) ?>">

                                <?= avE(avLabel($currentStatus)) ?>

                            </span>

                            <span class="admin-priority <?= avE($complaint['priority']) ?>">

                                <?= avE(avLabel($complaint['priority'])) ?>

                                Priority

                            </span>

                        </div>

                    </div>


                    <!-- PROGRESS TRACKER -->

                    <?php if ($currentStatus === 'rejected'): ?>

                        <div class="av-rejected-notice">

                            <i class="fa-solid fa-circle-xmark"></i>

                            This complaint has been rejected.

                        </div>

                    <?php else: ?>

                        <div class="av-progress">

                            <?php foreach ($progressSteps as $index => $step): ?>

                                <?php

                                $stepNumber = $index + 1;

                                $stepClass = '';

                                if ($stepNumber < $currentProgress) {

                                    $stepClass = 'completed';

                                } elseif ($stepNumber === $currentProgress) {

                                    $stepClass = 'current';

                                }

                                ?>

                                <div class="av-progress-step <?= $stepClass ?>">

                                    <div class="av-step-icon">

                                        <i class="fa-solid <?= avE($step['icon']) ?>"></i>

                                    </div>

                                    <span><?= avE($step['title']) ?></span>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>


                    <?php if ($currentStatus === 'reopened'): ?>

                        <div class="av-reopened-notice">

                            <i class="fa-solid fa-rotate-left"></i>

                            This complaint has been reopened
                            and requires further review.

                        </div>

                    <?php endif; ?>

                </div>


                <!-- MAIN CONTENT GRID -->

                <div class="av-content-grid">


                    <!-- LEFT COLUMN -->

                    <div class="av-left-column">


                        <!-- COMPLAINT INFORMATION -->

                        <div class="admin-card av-card">

                            <div class="av-card-heading">

                                <div class="av-card-icon">

                                    <i class="fa-solid fa-file-lines"></i>

                                </div>

                                <div>

                                    <h3>Complaint Information</h3>

                                    <p>Complete reported problem details</p>

                                </div>

                            </div>


                            <div class="av-info-grid">

                                <div class="av-info-item">

                                    <label>Complaint ID</label>

                                    <strong>
                                        #<?= (int) $complaintId ?>
                                    </strong>

                                </div>

                                <div class="av-info-item">

                                    <label>Category</label>

                                    <strong>

                                        <?= avE(
                                            $complaint['category_name']
                                            ?? 'Uncategorized'
                                        ) ?>

                                    </strong>

                                </div>

                                <div class="av-info-item">

                                    <label>Submitted On</label>

                                    <strong>

                                        <?= avE(avDate($complaint['created_at'])) ?>

                                    </strong>

                                </div>

                                <div class="av-info-item">

                                    <label>Last Updated</label>

                                    <strong>

                                        <?= avE(
                                            avDate($complaint['updated_at'] ?? '')
                                        ) ?>

                                    </strong>

                                </div>

                            </div>


                            <div class="av-description">

                                <label>Complaint Description</label>

                                <p>

                                    <?= nl2br(avE($complaint['description'])) ?>

                                </p>

                            </div>

                        </div>


                        <!-- LOCATION INFORMATION -->

                        <div class="admin-card av-card">

                            <div class="av-card-heading">

                                <div class="av-card-icon">

                                    <i class="fa-solid fa-location-dot"></i>

                                </div>

                                <div>

                                    <h3>Location Information</h3>

                                    <p>Address provided by the citizen</p>

                                </div>

                            </div>

                            <div class="av-address-box">

                                <i class="fa-solid fa-map-pin"></i>

                                <p>

                                    <?= avE(
                                        $fullAddress ?: 'Address not available'
                                    ) ?>

                                </p>

                            </div>

                            <div class="av-info-grid">

                                <?php

                                $locationFields = [

                                    'area' => 'Area',

                                    'city' => 'City',

                                    'state' => 'State',

                                    'pincode' => 'PIN Code'

                                ];

                                ?>

                                <?php foreach ($locationFields as $key => $label): ?>

                                    <div class="av-info-item">

                                        <label><?= avE($label) ?></label>

                                        <strong>

                                            <?= avE(
                                                ($complaint[$key] ?? '')
                                                ?: 'Not available'
                                            ) ?>

                                        </strong>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        </div>


                        <!-- UPLOADED EVIDENCE -->

                        <div class="admin-card av-card">

                            <div class="av-card-heading">

                                <div class="av-card-icon">

                                    <i class="fa-solid fa-images"></i>

                                </div>

                                <div>

                                    <h3>Uploaded Evidence</h3>

                                    <p>Photos submitted by the citizen</p>

                                </div>

                                <span class="av-image-count">

                                    <?= count($validImages) ?> Photos

                                </span>

                            </div>


                            <?php if (!empty($validImages)): ?>

                                <div class="av-image-grid">

                                    <?php foreach ($validImages as $index => $image): ?>

                                        <a href="<?= BASE_URL . avE($image['image_path']) ?>"
                                           class="av-image-item"
                                           data-av-image
                                           target="_blank"
                                           rel="noopener noreferrer">

                                            <img
                                                src="<?= BASE_URL . avE($image['image_path']) ?>"
                                                alt="Complaint evidence <?= $index + 1 ?>"
                                                loading="lazy"
                                            >

                                            <div class="av-image-overlay">

                                                <i class="fa-solid fa-expand"></i>

                                                View Image

                                            </div>

                                        </a>

                                    <?php endforeach; ?>

                                </div>

                            <?php else: ?>

                                <div class="admin-empty-state">

                                    <div class="admin-empty-icon">

                                        <i class="fa-regular fa-image"></i>

                                    </div>

                                    <h3>No Evidence Uploaded</h3>

                                    <p>No supported photos are available.</p>

                                </div>

                            <?php endif; ?>

                        </div>


                        <!-- RESOLUTION DETAILS -->

                        <?php if (!empty($complaint['resolution_description'])): ?>

                            <div class="admin-card av-card">

                                <div class="av-card-heading">

                                    <div class="av-card-icon">

                                        <i class="fa-solid fa-circle-check"></i>

                                    </div>

                                    <div>

                                        <h3>Resolution Details</h3>

                                        <p>Recorded resolution information</p>

                                    </div>

                                </div>

                                <div class="av-resolution-box">

                                    <p>

                                        <?= nl2br(
                                            avE($complaint['resolution_description'])
                                        ) ?>

                                    </p>

                                    <small>

                                        Resolved On:

                                        <?= avE(
                                            avDate($complaint['resolved_at'] ?? '')
                                        ) ?>

                                    </small>

                                </div>

                            </div>

                        <?php endif; ?>


                        <!-- REJECTION REASON -->

                        <?php if (
                            $currentStatus === 'rejected'
                            && !empty($complaint['rejection_reason'])
                        ): ?>

                            <div class="admin-card av-card">

                                <div class="av-card-heading">

                                    <div class="av-card-icon av-red-icon">

                                        <i class="fa-solid fa-circle-xmark"></i>

                                    </div>

                                    <div>

                                        <h3>Rejection Reason</h3>

                                        <p>Reason recorded for rejection</p>

                                    </div>

                                </div>

                                <div class="av-rejection-box">

                                    <?= nl2br(
                                        avE($complaint['rejection_reason'])
                                    ) ?>

                                </div>

                            </div>

                        <?php endif; ?>

                    </div>


                    <!-- RIGHT COLUMN -->

                    <div class="av-right-column">


                        <!-- MANAGE COMPLAINT -->

                        <div class="admin-card av-card av-management-card">

                            <div class="av-card-heading">

                                <div class="av-card-icon">

                                    <i class="fa-solid fa-clipboard-check"></i>

                                </div>

                                <div>

                                    <h3>Manage Complaint</h3>

                                    <p>Assignment and status management</p>

                                </div>

                            </div>


                            <?php if ($assignmentUnavailable): ?>

                                <div class="admin-alert admin-alert-warning">

                                    <i class="fa-solid fa-triangle-exclamation"></i>

                                    <div class="admin-alert-content">

                                        The current department or officer
                                        is no longer eligible for assignment.
                                        Review the assignment before saving.

                                    </div>

                                </div>

                            <?php endif; ?>


                            <form method="POST"
                                  id="avManagementForm"
                                  action="<?= BASE_URL ?>admin/update_complaint.php"
                                  data-admin-confirm="Are you sure you want to save these complaint changes?">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= avE($_SESSION['csrf_token']) ?>">

                                <input type="hidden"
                                       name="complaint_id"
                                       value="<?= (int) $complaintId ?>">


                                <!-- DEPARTMENT -->

                                <div class="admin-form-group">

                                    <label for="department_id">

                                        Select Department

                                    </label>

                                    <select name="department_id"
                                            id="department_id"
                                            class="admin-form-control">

                                        <option value="">

                                            -- Select Department --

                                        </option>

                                        <?php foreach ($departments as $department): ?>

                                            <option
                                                value="<?= (int) $department['department_id'] ?>"
                                                <?= $currentDepartmentId ===
                                                    (int) $department['department_id']
                                                    ? 'selected'
                                                    : '' ?>
                                            >

                                                <?= avE($department['department_name']) ?>

                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <small class="admin-form-help">

                                        Only active departments are available.

                                    </small>

                                </div>


                                <!-- OFFICER -->

                                <div class="admin-form-group">

                                    <label for="officer_id">

                                        Assign Officer

                                    </label>

                                    <select name="officer_id"
                                            id="officer_id"
                                            class="admin-form-control">

                                        <option value="">

                                            -- Unassigned --

                                        </option>

                                        <?php foreach ($officers as $officer): ?>

                                            <option
                                                value="<?= (int) $officer['user_id'] ?>"
                                                data-department="<?= (int) $officer['department_id'] ?>"
                                                <?= $currentOfficerId ===
                                                    (int) $officer['user_id']
                                                    ? 'selected'
                                                    : '' ?>
                                            >

                                                <?= avE($officer['name']) ?>

                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <small id="officerHelp"
                                           class="admin-form-help"
                                           aria-live="polite">

                                        Select a department first.

                                    </small>

                                </div>


                                <!-- STATUS -->

                                <div class="admin-form-group">

                                    <label for="status">

                                        Complaint Status

                                        <span class="admin-required">*</span>

                                    </label>

                                    <select name="status"
                                            id="status"
                                            class="admin-form-control"
                                            required>

                                        <?php foreach ($statusOptions as $value => $label): ?>

                                            <option
                                                value="<?= avE($value) ?>"
                                                <?= $currentStatus === $value
                                                    ? 'selected'
                                                    : '' ?>
                                            >

                                                <?= avE($label) ?>

                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>


                                <!-- REMARKS -->

                                <div class="admin-form-group">

                                    <label for="remarks">

                                        Admin Remarks

                                    </label>

                                    <textarea
                                        name="remarks"
                                        id="remarks"
                                        class="admin-form-control"
                                        rows="5"
                                        maxlength="1000"
                                        data-admin-counter="avRemarksCounter"
                                        placeholder="Enter assignment or status update remarks..."
                                    ></textarea>

                                    <div class="av-remarks-footer">

                                        <small>

                                            Add relevant update information.

                                        </small>

                                        <small id="avRemarksCounter">

                                            0 / 1000

                                        </small>

                                    </div>

                                </div>


                                <!-- VALIDATION MESSAGE -->

                                <div class="admin-alert admin-alert-error"
                                     id="avFormError"
                                     role="alert"
                                     hidden>

                                    <i class="fa-solid fa-circle-exclamation"></i>

                                    <div id="avFormErrorText"
                                         class="admin-alert-content">
                                    </div>

                                </div>


                                <!-- FORM INFORMATION -->

                                <div class="av-management-note">

                                    <i class="fa-solid fa-circle-info"></i>

                                    <p>

                                        Relevant users will receive
                                        notifications when the complaint
                                        assignment or status changes.

                                    </p>

                                </div>


                                <button type="submit"
                                        class="admin-btn admin-btn-primary admin-btn-block">

                                    <i class="fa-solid fa-floppy-disk"></i>

                                    Save Changes

                                </button>

                            </form>

                        </div>


                        <!-- CURRENT ASSIGNMENT -->

                        <div class="admin-card av-card">

                            <div class="av-card-heading">

                                <div class="av-card-icon">

                                    <i class="fa-solid fa-user-shield"></i>

                                </div>

                                <div>

                                    <h3>Current Assignment</h3>

                                    <p>Responsible department and officer</p>

                                </div>

                            </div>

                            <div class="av-person-row">

                                <div class="av-person-icon">

                                    <i class="fa-solid fa-building"></i>

                                </div>

                                <div>

                                    <small>Department</small>

                                    <strong>

                                        <?= avE(
                                            $complaint['department_name']
                                            ?? 'Not Assigned'
                                        ) ?>

                                    </strong>

                                </div>

                            </div>

                            <div class="av-person-row">

                                <div class="av-person-icon">

                                    <i class="fa-solid fa-user-shield"></i>

                                </div>

                                <div>

                                    <small>Assigned Officer</small>

                                    <strong>

                                        <?= avE(
                                            $complaint['assigned_officer_name']
                                            ?? 'Not Assigned'
                                        ) ?>

                                    </strong>

                                </div>

                            </div>

                        </div>


                        <!-- CITIZEN INFORMATION -->

                        <div class="admin-card av-card">

                            <div class="av-card-heading">

                                <div class="av-card-icon">

                                    <i class="fa-solid fa-user"></i>

                                </div>

                                <div>

                                    <h3>Citizen Information</h3>

                                    <p>Complaint submitted by</p>

                                </div>

                            </div>

                            <div class="av-citizen-profile">

                                <div class="av-citizen-avatar">

                                    <i class="fa-solid fa-user"></i>

                                </div>

                                <div>

                                    <h4>

                                        <?= avE(
                                            $complaint['citizen_name']
                                            ?? 'Unknown Citizen'
                                        ) ?>

                                    </h4>

                                    <small>

                                        Citizen ID:
                                        #<?= (int) $complaint['user_id'] ?>

                                    </small>

                                </div>

                            </div>

                            <div class="av-contact-row">

                                <i class="fa-regular fa-envelope"></i>

                                <div>

                                    <small>Email Address</small>

                                    <strong>

                                        <?= avE(
                                            $complaint['citizen_email']
                                            ?? 'Not available'
                                        ) ?>

                                    </strong>

                                </div>

                            </div>

                            <div class="av-contact-row">

                                <i class="fa-solid fa-phone"></i>

                                <div>

                                    <small>Mobile Number</small>

                                    <strong>

                                        <?= avE(
                                            $complaint['citizen_mobile']
                                            ?? 'Not available'
                                        ) ?>

                                    </strong>

                                </div>

                            </div>

                        </div>


                        <!-- MANAGEMENT GUIDELINES -->

                        <div class="admin-card av-card">

                            <div class="av-card-heading">

                                <div class="av-card-icon">

                                    <i class="fa-solid fa-circle-info"></i>

                                </div>

                                <div>

                                    <h3>Management Guidelines</h3>

                                </div>

                            </div>

                            <ul class="av-guidelines">

                                <li>

                                    <i class="fa-solid fa-check"></i>

                                    Verify complaint information before assignment.

                                </li>

                                <li>

                                    <i class="fa-solid fa-check"></i>

                                    Select the appropriate department.

                                </li>

                                <li>

                                    <i class="fa-solid fa-check"></i>

                                    Assign an eligible officer.

                                </li>

                                <li>

                                    <i class="fa-solid fa-check"></i>

                                    Add meaningful remarks for updates.

                                </li>

                                <li>

                                    <i class="fa-solid fa-check"></i>

                                    Review emergency complaints promptly.

                                </li>

                            </ul>

                        </div>

                    </div>

                </div>


                <!-- COMPLAINT HISTORY -->

                <div class="admin-card av-card av-history-card">

                    <div class="av-card-heading">

                        <div class="av-card-icon">

                            <i class="fa-solid fa-clock-rotate-left"></i>

                        </div>

                        <div>

                            <h3>Complaint History</h3>

                            <p>Complete complaint activity timeline</p>

                        </div>

                        <span class="av-image-count">

                            <?= count($history) ?> Updates

                        </span>

                    </div>


                    <div class="av-timeline">

                        <?php foreach ($history as $update): ?>

                            <div class="av-timeline-item">

                                <div class="av-timeline-icon">

                                    <i class="fa-solid fa-arrows-rotate"></i>

                                </div>

                                <div class="av-timeline-content">

                                    <div class="av-timeline-heading">

                                        <h4>Complaint Updated</h4>

                                        <small>

                                            <?= avE(
                                                avDate($update['created_at'])
                                            ) ?>

                                        </small>

                                    </div>

                                    <div class="av-status-change">

                                        <?php if (!empty($update['old_status'])): ?>

                                            <span class="admin-status <?= avE($update['old_status']) ?>">

                                                <?= avE(
                                                    avLabel($update['old_status'])
                                                ) ?>

                                            </span>

                                            <i class="fa-solid fa-arrow-right"></i>

                                        <?php endif; ?>

                                        <span class="admin-status <?= avE($update['new_status']) ?>">

                                            <?= avE(
                                                avLabel($update['new_status'])
                                            ) ?>

                                        </span>

                                    </div>

                                    <?php if (!empty($update['remarks'])): ?>

                                        <p>

                                            <?= nl2br(avE($update['remarks'])) ?>

                                        </p>

                                    <?php endif; ?>

                                    <div class="av-updated-by">

                                        <i class="fa-regular fa-user"></i>

                                        <?= avE(
                                            $update['updated_by_name']
                                            ?? 'System / Unknown'
                                        ) ?>

                                        <?php if (!empty($update['updated_by_role'])): ?>

                                            ·

                                            <?= avE(
                                                avLabel($update['updated_by_role'])
                                            ) ?>

                                        <?php endif; ?>

                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>


                        <!-- ORIGINAL COMPLAINT -->

                        <div class="av-timeline-item">

                            <div class="av-timeline-icon">

                                <i class="fa-solid fa-file-circle-plus"></i>

                            </div>

                            <div class="av-timeline-content">

                                <div class="av-timeline-heading">

                                    <h4>Complaint Submitted</h4>

                                    <small>

                                        <?= avE(
                                            avDate($complaint['created_at'])
                                        ) ?>

                                    </small>

                                </div>

                                <p>

                                    Complaint originally submitted by

                                    <?= avE(
                                        $complaint['citizen_name']
                                        ?? 'Citizen'
                                    ) ?>.

                                </p>

                            </div>

                        </div>

                    </div>

                </div>


                <!-- IMAGE PREVIEW DIALOG -->

                <dialog id="avImageDialog"
                        class="av-image-dialog"
                        aria-label="Complaint evidence preview">

                    <button type="button"
                            id="avCloseImage"
                            class="av-close-image"
                            aria-label="Close image preview">

                        <i class="fa-solid fa-xmark"></i>

                    </button>

                    <img id="avPreviewImage"
                         alt="Complaint evidence preview">

                </dialog>

            <?php endif; ?>

        </section>

        <footer class="admin-footer">

            &copy; <?= date('Y') ?> SmartCity Connect.
            All Rights Reserved.

        </footer>

    </main>

</div>

<script defer
        src="<?= BASE_URL ?>admin/assets/js/view-complaint.js">
</script>

</body>
</html>