<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('citizen');

$userId = (int) $_SESSION['user_id'];

// ========================================
// HELPER FUNCTIONS
// ========================================

function vcE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function vcLabel($value)
{
    return ucwords(
        str_replace('_', ' ', (string) $value)
    );
}

function vcDate($value)
{
    if (empty($value)) {
        return 'Not available';
    }

    return date('d M Y, h:i A', strtotime($value));
}

function vcValue($value)
{
    return $value === null || $value === ''
        ? 'Not available'
        : $value;
}

// ========================================
// VALIDATE COMPLAINT ID
// ========================================

$complaintId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$complaintId || $complaintId < 1) {

    header(
        'Location: ' .
        BASE_URL .
        'citizen/my-complaints.php'
    );

    exit;
}

$complaint = null;
$images = [];
$history = [];
$error = '';
$notFound = false;

// ========================================
// FETCH COMPLAINT DETAILS
// ========================================

try {

    $stmt = $pdo->prepare("
        SELECT
            c.*,
            cat.category_name,
            d.department_name,
            officer.name AS officer_name,

            EXISTS (
                SELECT 1
                FROM feedback f
                WHERE f.complaint_id = c.complaint_id
                AND f.user_id = c.user_id
            ) AS has_feedback

        FROM complaints c

        LEFT JOIN categories cat
            ON c.category_id = cat.category_id

        LEFT JOIN departments d
            ON c.department_id = d.department_id

        LEFT JOIN users officer
            ON c.assigned_officer_id = officer.user_id

        WHERE c.complaint_id = :complaint_id

        AND c.user_id = :user_id

        LIMIT 1
    ");

    $stmt->execute([

        ':complaint_id' => $complaintId,

        ':user_id' => $userId

    ]);

    $complaint = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$complaint) {

        http_response_code(404);

        $notFound = true;

    } else {

        // ========================================
        // FETCH COMPLAINT IMAGES
        // ========================================

        $imageStmt = $pdo->prepare("
            SELECT image_path
            FROM complaint_images
            WHERE complaint_id = :complaint_id
            ORDER BY uploaded_at ASC, image_id ASC
        ");

        $imageStmt->execute([

            ':complaint_id' => $complaintId

        ]);

        $imageRecords = $imageStmt->fetchAll(
            PDO::FETCH_ASSOC
        );

        foreach ($imageRecords as $image) {

            $imagePath = (string) $image['image_path'];

            $validPath = preg_match(
                '#^uploads/complaints/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$#i',
                $imagePath
            );

            if ($validPath) {

                $images[] = BASE_URL . $imagePath;
            }
        }

        // ========================================
        // FETCH COMPLAINT HISTORY
        // ========================================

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

            ':complaint_id' => $complaintId

        ]);

        $history = $historyStmt->fetchAll(
            PDO::FETCH_ASSOC
        );
    }

} catch (PDOException $e) {

    error_log(
        'View Complaint Error: ' . $e->getMessage()
    );

    http_response_code(500);

    $error = 'Unable to load complaint details. Please try again.';

    $complaint = null;
}


$currentStatus = $complaint['status'] ?? '';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Complaint Details | SmartCity Connect</title>

    <!-- Common Citizen CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/citizen-layout.css">

    <!-- Page CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/view-complaint.css">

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

            <div class="vc-breadcrumb">

                <a href="<?= BASE_URL ?>citizen/dashboard.php">

                    <i class="fa-solid fa-house"></i>

                    Dashboard

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <a href="<?= BASE_URL ?>citizen/my-complaints.php">

                    My Complaints

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>Complaint Details</span>

            </div>

            <!-- Page Heading -->

            <div class="vc-heading">

                <div>

                    <h2>Complaint Details</h2>

                    <p>
                        View complete information about your reported problem.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>citizen/my-complaints.php"
                   class="citizen-btn citizen-btn-outline">

                    <i class="fa-solid fa-arrow-left"></i>

                    Back to Complaints

                </a>

            </div>

            <!-- Error / Not Found -->

            <?php if ($error !== '' || $notFound): ?>

                <div class="vc-empty-card">

                    <div class="vc-empty-icon">

                        <i class="fa-solid fa-file-circle-exclamation"></i>

                    </div>

                    <h3>

                        <?= $notFound
                            ? 'Complaint Not Found'
                            : 'Unable to Load Complaint' ?>

                    </h3>

                    <p>

                        <?= vcE(
                            $notFound
                                ? 'This complaint does not exist or you do not have permission to view it.'
                                : $error
                        ) ?>

                    </p>

                    <a href="<?= BASE_URL ?>citizen/my-complaints.php"
                       class="citizen-btn citizen-btn-primary">

                        Return to My Complaints

                    </a>

                </div>

            <?php elseif ($complaint): ?>

                <!-- ========================================
                     COMPLAINT SUMMARY
                ========================================= -->

                <div class="vc-summary-card">

                    <div class="vc-summary-top">

                        <div class="vc-summary-icon">

                            <i class="fa-solid fa-clipboard-list"></i>

                        </div>

                        <div class="vc-summary-info">

                            <span class="vc-tracking-id">

                                #<?= vcE($complaint['tracking_code']) ?>

                            </span>

                            <h2>

                                <?= vcE($complaint['title']) ?>

                            </h2>

                            <p>

                                <i class="fa-regular fa-calendar"></i>

                                Submitted on

                                <?= vcE(
                                    vcDate($complaint['created_at'])
                                ) ?>

                            </p>

                        </div>

                        <div class="vc-summary-badges">

                            <span class="vc-priority <?= vcE($complaint['priority']) ?>">

                                <?= vcE(
                                    vcLabel($complaint['priority'])
                                ) ?> Priority

                            </span>

                            <span class="citizen-status <?= vcE($currentStatus) ?>">

                                <?= vcE(
                                    vcLabel($currentStatus)
                                ) ?>

                            </span>

                        </div>

                    </div>

                    <div class="vc-summary-actions">

                        <a href="<?= BASE_URL ?>citizen/track-complaint.php?tracking_code=<?= rawurlencode($complaint['tracking_code']) ?>"
                           class="citizen-btn citizen-btn-primary">

                            <i class="fa-solid fa-location-crosshairs"></i>

                            Track Complaint

                        </a>

                        <?php if ($currentStatus === 'resolved'): ?>

                            <a href="<?= BASE_URL ?>citizen/complaint-feedback.php?id=<?= $complaintId ?>"
                               class="citizen-btn citizen-btn-outline">

                                <i class="fa-regular fa-star"></i>

                                <?= (int) $complaint['has_feedback'] === 1
                                    ? 'View Feedback / Reopen'
                                    : 'Give Feedback / Reopen' ?>

                            </a>

                        <?php endif; ?>

                    </div>

                </div>

                <!-- ========================================
                     COMPLAINT AND LOCATION DETAILS
                ========================================= -->

                <div class="vc-details-grid">

                    <!-- Complaint Information -->

                    <div class="vc-card">

                        <div class="vc-card-header">

                            <div class="vc-card-icon">

                                <i class="fa-solid fa-file-lines"></i>

                            </div>

                            <div>

                                <h3>Complaint Information</h3>

                                <p>Details of your reported problem.</p>

                            </div>

                        </div>

                        <div class="vc-card-body">

                            <div class="vc-info-row">

                                <span>Complaint Title</span>

                                <strong>
                                    <?= vcE($complaint['title']) ?>
                                </strong>

                            </div>

                            <div class="vc-info-row">

                                <span>Category</span>

                                <strong>

                                    <?= vcE(
                                        $complaint['category_name']
                                        ?? 'Uncategorized'
                                    ) ?>

                                </strong>

                            </div>

                            <div class="vc-info-row">

                                <span>Priority</span>

                                <strong>

                                    <?= vcE(
                                        vcLabel($complaint['priority'])
                                    ) ?>

                                </strong>

                            </div>

                            <div class="vc-info-row">

                                <span>Current Status</span>

                                <span class="citizen-status <?= vcE($currentStatus) ?>">

                                    <?= vcE(
                                        vcLabel($currentStatus)
                                    ) ?>

                                </span>

                            </div>

                            <div class="vc-info-row">

                                <span>Last Updated</span>

                                <strong>

                                    <?= vcE(
                                        vcDate($complaint['updated_at'])
                                    ) ?>

                                </strong>

                            </div>

                            <div class="vc-description">

                                <h4>Problem Description</h4>

                                <p>

                                    <?= nl2br(
                                        vcE($complaint['description'])
                                    ) ?>

                                </p>

                            </div>

                        </div>

                    </div>

                    <!-- Location Information -->

                    <div class="vc-card">

                        <div class="vc-card-header">

                            <div class="vc-card-icon">

                                <i class="fa-solid fa-location-dot"></i>

                            </div>

                            <div>

                                <h3>Location Information</h3>

                                <p>Address of the reported problem.</p>

                            </div>

                        </div>

                        <div class="vc-card-body">

                            <?php

                            $locationFields = [

                                'Complete Address' => 'address',

                                'Area / Locality' => 'area',

                                'City' => 'city',

                                'State' => 'state',

                                'PIN Code' => 'pincode'

                            ];

                            ?>

                            <?php foreach ($locationFields as $label => $field): ?>

                                <div class="vc-info-row">

                                    <span>

                                        <?= vcE($label) ?>

                                    </span>

                                    <strong>

                                        <?= vcE(
                                            vcValue(
                                                $complaint[$field] ?? null
                                            )
                                        ) ?>

                                    </strong>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    </div>

                </div>

               
               
                <!-- ========================================
                     UPLOADED EVIDENCE
                ========================================= -->

                <div class="vc-card">

                    <div class="vc-card-header">

                        <div class="vc-card-icon">

                            <i class="fa-regular fa-images"></i>

                        </div>

                        <div>

                            <h3>Uploaded Evidence</h3>

                            <p>Photos submitted with your complaint.</p>

                        </div>

                        <span class="vc-count">

                            <?= count($images) ?> Photos

                        </span>

                    </div>

                    <div class="vc-card-body">

                        <?php if (!empty($images)): ?>

                            <div class="vc-image-grid">

                                <?php foreach ($images as $index => $imageUrl): ?>

                                    <button type="button"
                                            class="vc-image-item"
                                            data-image="<?= vcE($imageUrl) ?>"
                                            aria-label="Preview complaint photo <?= $index + 1 ?>">

                                        <img src="<?= vcE($imageUrl) ?>"
                                             alt="Complaint evidence <?= $index + 1 ?>"
                                             loading="lazy">

                                        <span class="vc-image-overlay">

                                            <i class="fa-solid fa-expand"></i>

                                            View Image

                                        </span>

                                    </button>

                                <?php endforeach; ?>

                            </div>

                        <?php else: ?>

                            <div class="vc-small-empty">

                                <i class="fa-regular fa-image"></i>

                                <h4>No Evidence Images</h4>

                                <p>
                                    No photos were uploaded with this complaint.
                                </p>

                            </div>

                        <?php endif; ?>

                    </div>

                </div>

                <!-- ========================================
                     ASSIGNED OFFICER
                ========================================= -->

                <div class="vc-card">

                    <div class="vc-card-header">

                        <div class="vc-card-icon">

                            <i class="fa-solid fa-user-tie"></i>

                        </div>

                        <div>

                            <h3>Assigned Officer & Department</h3>

                            <p>Responsible municipal authority.</p>

                        </div>

                    </div>

                    <div class="vc-card-body">

                        <div class="vc-officer-grid">

                            <div class="vc-officer-box">

                                <div class="vc-officer-avatar">

                                    <i class="fa-solid fa-user-tie"></i>

                                </div>

                                <div>

                                    <span>Assigned Officer</span>

                                    <h4>

                                        <?= vcE(
                                            $complaint['officer_name']
                                            ?? 'Not assigned yet'
                                        ) ?>

                                    </h4>

                                </div>

                            </div>

                            <div class="vc-officer-box">

                                <div class="vc-officer-avatar">

                                    <i class="fa-solid fa-building"></i>

                                </div>

                                <div>

                                    <span>Department</span>

                                    <h4>

                                        <?= vcE(
                                            $complaint['department_name']
                                            ?? 'Not assigned yet'
                                        ) ?>

                                    </h4>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- ========================================
                     REJECTION DETAILS
                ========================================= -->

                <?php if ($currentStatus === 'rejected'): ?>

                    <div class="vc-rejection-card">

                        <i class="fa-solid fa-circle-xmark"></i>

                        <div>

                            <h3>Complaint Rejected</h3>

                            <p>

                                <?= nl2br(
                                    vcE(
                                        $complaint['rejection_reason']
                                        ?: 'No rejection reason provided.'
                                    )
                                ) ?>

                            </p>

                        </div>

                    </div>

                <?php endif; ?>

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

                    <div class="vc-resolution-card">

                        <div class="vc-resolution-icon">

                            <i class="fa-solid fa-circle-check"></i>

                        </div>

                        <div class="vc-resolution-info">

                            <h3>Complaint Resolution</h3>

                            <p>

                                <?= nl2br(
                                    vcE(
                                        $complaint['resolution_description']
                                        ?: 'The complaint has been marked as resolved.'
                                    )
                                ) ?>

                            </p>

                            <span class="vc-resolution-date">

                                <i class="fa-regular fa-calendar-check"></i>

                                Resolved on:

                                <?= vcE(
                                    vcDate($complaint['resolved_at'])
                                ) ?>

                            </span>

                            <?php if ($currentStatus === 'resolved'): ?>

                                <a href="<?= BASE_URL ?>citizen/complaint-feedback.php?id=<?= $complaintId ?>"
                                   class="citizen-btn citizen-btn-primary">

                                    <i class="fa-regular fa-star"></i>

                                    Feedback & Reopen

                                </a>

                            <?php endif; ?>

                        </div>

                    </div>

                <?php endif; ?>

                <!-- ========================================
                     COMPLAINT STATUS HISTORY
                ========================================= -->

                <div class="vc-card">

                    <div class="vc-card-header">

                        <div class="vc-card-icon">

                            <i class="fa-solid fa-clock-rotate-left"></i>

                        </div>

                        <div>

                            <h3>Complaint Status History</h3>

                            <p>All recorded updates and activities.</p>

                        </div>

                        <span class="vc-count">

                            <?= count($history) ?> Updates

                        </span>

                    </div>

                    <div class="vc-card-body">

                        <div class="vc-timeline">

                            <?php foreach ($history as $item): ?>

                                <div class="vc-timeline-item">

                                    <div class="vc-timeline-dot">

                                        <i class="fa-solid fa-check"></i>

                                    </div>

                                    <div class="vc-timeline-content">

                                        <div class="vc-timeline-heading">

                                            <h4>Status Updated</h4>

                                            <span>

                                                <?= vcE(
                                                    vcDate($item['created_at'])
                                                ) ?>

                                            </span>

                                        </div>

                                        <div class="vc-status-change">

                                            <?php if (!empty($item['old_status'])): ?>

                                                <span class="citizen-status <?= vcE($item['old_status']) ?>">

                                                    <?= vcE(
                                                        vcLabel($item['old_status'])
                                                    ) ?>

                                                </span>

                                                <i class="fa-solid fa-arrow-right"></i>

                                            <?php endif; ?>

                                            <span class="citizen-status <?= vcE($item['new_status']) ?>">

                                                <?= vcE(
                                                    vcLabel($item['new_status'])
                                                ) ?>

                                            </span>

                                        </div>

                                        <?php if (!empty($item['remarks'])): ?>

                                            <div class="vc-timeline-remarks">

                                                <?= nl2br(
                                                    vcE($item['remarks'])
                                                ) ?>

                                            </div>

                                        <?php endif; ?>

                                        <div class="vc-updated-by">

                                            <i class="fa-regular fa-user"></i>

                                            Updated by:

                                            <?= vcE(
                                                $item['updated_by_name']
                                                ?? 'System'
                                            ) ?>

                                        </div>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                            <!-- Initial Submission -->

                            <div class="vc-timeline-item">

                                <div class="vc-timeline-dot">

                                    <i class="fa-solid fa-paper-plane"></i>

                                </div>

                                <div class="vc-timeline-content">

                                    <div class="vc-timeline-heading">

                                        <h4>Complaint Submitted</h4>

                                        <span>

                                            <?= vcE(
                                                vcDate($complaint['created_at'])
                                            ) ?>

                                        </span>

                                    </div>

                                    <p>
                                        Your complaint was successfully
                                        registered in SmartCity Connect.
                                    </p>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- Bottom Actions -->

                <div class="vc-bottom-actions">

                    <a href="<?= BASE_URL ?>citizen/my-complaints.php"
                       class="citizen-btn citizen-btn-outline">

                        <i class="fa-solid fa-arrow-left"></i>

                        Back to My Complaints

                    </a>

                    <a href="<?= BASE_URL ?>citizen/track-complaint.php?tracking_code=<?= rawurlencode($complaint['tracking_code']) ?>"
                       class="citizen-btn citizen-btn-primary">

                        <i class="fa-solid fa-location-crosshairs"></i>

                        Track Complaint

                    </a>

                </div>

            <?php endif; ?>

            <footer class="vc-footer">

                &copy; <?= date('Y') ?> SmartCity Connect.
                All rights reserved.

            </footer>

        </section>

    </main>

</div>

<!-- ========================================
     IMAGE PREVIEW MODAL
======================================== -->

<dialog class="vc-image-modal" id="vcImageModal">

    <button type="button"
            class="vc-modal-close"
            id="vcModalClose"
            aria-label="Close image preview">

        <i class="fa-solid fa-xmark"></i>

    </button>

    <img id="vcPreviewImage"
         alt="Complaint evidence preview">

</dialog>

<!-- Common Citizen JavaScript -->

<script src="<?= BASE_URL ?>assets/js/citizen-layout.js"></script>


<!-- Image Preview JavaScript -->

<script>

    const imageModal = document.getElementById(
        'vcImageModal'
    );

    const previewImage = document.getElementById(
        'vcPreviewImage'
    );

    const closeModal = document.getElementById(
        'vcModalClose'
    );

    document.querySelectorAll('.vc-image-item')
        .forEach(function (item) {

            item.addEventListener('click', function () {

                previewImage.src = item.dataset.image;

                imageModal.showModal();

            });

        });

    closeModal.addEventListener('click', function () {

        imageModal.close();

    });

    imageModal.addEventListener('click', function (event) {

        if (event.target === imageModal) {

            imageModal.close();
        }

    });

    imageModal.addEventListener('close', function () {

        previewImage.removeAttribute('src');

    });

</script>

</body>

</html>