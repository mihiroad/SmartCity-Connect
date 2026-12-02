<?php

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notification-helper.php';

requireRole('citizen');

$userId = (int) $_SESSION['user_id'];

$errors = [];
$success = '';

$old = [
    'title' => '',
    'category_id' => '',
    'priority' => 'medium',
    'description' => '',
    'address' => '',
    'area' => '',
    'city' => '',
    'state' => '',
    'pincode' => ''
];


// ========================================
// CSRF TOKEN
// ========================================

if (empty($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] = bin2hex(
        random_bytes(32)
    );
}


// ========================================
// ESCAPE OUTPUT
// ========================================

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}


// ========================================
// FETCH ACTIVE CATEGORIES
// ========================================

try {

    $categoryStmt = $pdo->query("
        SELECT
            category_id,
            category_name
        FROM categories
        WHERE status = 'active'
        ORDER BY category_name ASC
    ");

    $categories = $categoryStmt->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    $categories = [];

    error_log(
        'Category loading error: ' . $e->getMessage()
    );

    $errors[] = 'Unable to load complaint categories.';
}


// ========================================
// HANDLE FORM SUBMISSION
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($old as $key => $value) {

        if (
            isset($_POST[$key]) &&
            is_string($_POST[$key])
        ) {

            $old[$key] = trim($_POST[$key]);
        }
    }


    // ========================================
    // VERIFY CSRF TOKEN
    // ========================================

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $submittedToken
        )
    ) {

        $errors[] = 'Invalid form request. Please refresh the page.';
    }


    // ========================================
    // VALIDATE TITLE
    // ========================================

    if ($old['title'] === '') {

        $errors[] = 'Please enter a complaint title.';

    } elseif (
        mb_strlen($old['title']) < 5 ||
        mb_strlen($old['title']) > 150
    ) {

        $errors[] = 'Complaint title must be between 5 and 150 characters.';
    }


    // ========================================
    // VALIDATE ACTIVE CATEGORY
    // ========================================

    $categoryId = filter_var(
        $old['category_id'],
        FILTER_VALIDATE_INT
    );

    if (!$categoryId || $categoryId < 1) {

        $errors[] = 'Please select a valid complaint category.';

    } else {

        try {

            $checkCategory = $pdo->prepare("
                SELECT category_id
                FROM categories
                WHERE category_id = ?
                AND status = 'active'
                LIMIT 1
            ");

            $checkCategory->execute([
                $categoryId
            ]);

            if (!$checkCategory->fetch()) {

                $errors[] = 'Selected category is unavailable or inactive.';
            }

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $errors[] = 'Unable to validate complaint category.';
        }
    }


    // ========================================
    // VALIDATE PRIORITY
    // ========================================

    $allowedPriorities = [
        'low',
        'medium',
        'high',
        'emergency'
    ];

    if (!in_array(
        $old['priority'],
        $allowedPriorities,
        true
    )) {

        $errors[] = 'Please select a valid priority.';
    }


    // ========================================
    // VALIDATE DESCRIPTION
    // ========================================

    if ($old['description'] === '') {

        $errors[] = 'Please describe the problem.';

    } elseif (mb_strlen($old['description']) < 20) {

        $errors[] = 'Description must contain at least 20 characters.';

    } elseif (mb_strlen($old['description']) > 5000) {

        $errors[] = 'Description cannot exceed 5000 characters.';
    }


    // ========================================
    // VALIDATE LOCATION
    // ========================================

    if ($old['address'] === '') {

        $errors[] = 'Please enter the complete address.';

    } elseif (mb_strlen($old['address']) > 255) {

        $errors[] = 'Address cannot exceed 255 characters.';
    }


    if ($old['area'] === '') {

        $errors[] = 'Please enter the area or locality.';

    } elseif (mb_strlen($old['area']) > 150) {

        $errors[] = 'Area cannot exceed 150 characters.';
    }


    if ($old['city'] === '') {

        $errors[] = 'Please enter the city.';

    } elseif (mb_strlen($old['city']) > 100) {

        $errors[] = 'City cannot exceed 100 characters.';
    }


    if ($old['state'] === '') {

        $errors[] = 'Please enter the state.';

    } elseif (mb_strlen($old['state']) > 100) {

        $errors[] = 'State cannot exceed 100 characters.';
    }


    if (!preg_match(
        '/^[0-9]{6}$/',
        $old['pincode']
    )) {

        $errors[] = 'Please enter a valid 6-digit PIN code.';
    }


    // ========================================
    // VALIDATE UPLOADED IMAGES
    // ========================================

    $uploadedFiles = [];

    $allowedMimeTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    $uploadDirectory =
        __DIR__ . '/../uploads/complaints/';


    if (
        isset($_FILES['images']) &&
        is_array($_FILES['images']['name'])
    ) {

        $fileCount = count(
            $_FILES['images']['name']
        );

        $selectedCount = 0;


        // Count selected images

        for ($i = 0; $i < $fileCount; $i++) {

            if (
                $_FILES['images']['error'][$i]
                !== UPLOAD_ERR_NO_FILE
            ) {

                $selectedCount++;
            }
        }


        if ($selectedCount > 5) {

            $errors[] = 'You can upload a maximum of 5 images.';
        }


        // Create upload directory

        if ($selectedCount > 0 && empty($errors)) {

            if (
                !is_dir($uploadDirectory) &&
                !mkdir($uploadDirectory, 0755, true) &&
                !is_dir($uploadDirectory)
            ) {

                $errors[] = 'Unable to create the complaint upload directory.';
            }
        }


        // Validate each image

        if (empty($errors)) {

            $finfo = new finfo(FILEINFO_MIME_TYPE);

            for ($i = 0; $i < $fileCount; $i++) {

                $fileError =
                    $_FILES['images']['error'][$i];

                if ($fileError === UPLOAD_ERR_NO_FILE) {

                    continue;
                }


                if ($fileError !== UPLOAD_ERR_OK) {

                    $errors[] = 'One of the images could not be uploaded.';

                    break;
                }


                $tmpName =
                    $_FILES['images']['tmp_name'][$i];

                $fileSize = (int)
                    $_FILES['images']['size'][$i];


                // Check uploaded file

                if (!is_uploaded_file($tmpName)) {

                    $errors[] = 'Invalid image upload detected.';

                    break;
                }


                // Maximum 5 MB per image

                if (
                    $fileSize <= 0 ||
                    $fileSize > 5 * 1024 * 1024
                ) {

                    $errors[] = 'Each image must be valid and no larger than 5 MB.';

                    break;
                }


                // Verify MIME type

                $mimeType = $finfo->file($tmpName);

                if (!isset(
                    $allowedMimeTypes[$mimeType]
                )) {

                    $errors[] = 'Only JPG, PNG, and WEBP images are allowed.';

                    break;
                }


                // Verify actual image

                if (@getimagesize($tmpName) === false) {

                    $errors[] = 'One of the uploaded files is not a valid image.';

                    break;
                }


                // Generate secure filename

                $extension =
                    $allowedMimeTypes[$mimeType];

                $fileName =
                    bin2hex(random_bytes(16))
                    . '.'
                    . $extension;

                $destination =
                    $uploadDirectory . $fileName;


                $uploadedFiles[] = [

                    'tmp_name' => $tmpName,

                    'destination' => $destination,

                    'relative_path' =>
                        'uploads/complaints/' . $fileName

                ];
            }
        }
    }


    // ========================================
    // SAVE COMPLAINT
    // ========================================

    if (empty($errors)) {

        $movedFiles = [];

        try {

            $pdo->beginTransaction();


            // Recheck category before inserting

            $checkCategory = $pdo->prepare("
                SELECT category_id
                FROM categories
                WHERE category_id = ?
                AND status = 'active'
                FOR UPDATE
            ");

            $checkCategory->execute([
                $categoryId
            ]);

            if (!$checkCategory->fetch()) {

                throw new RuntimeException(
                    'Selected category is no longer available.'
                );
            }


            // Generate unique tracking code

            $trackingCode =
                'SC'
                . date('Ymd')
                . strtoupper(
                    bin2hex(random_bytes(3))
                );


            // Insert complaint

            $insertComplaint = $pdo->prepare("
                INSERT INTO complaints
                (
                    tracking_code,
                    user_id,
                    category_id,
                    title,
                    description,
                    address,
                    area,
                    city,
                    state,
                    pincode,
                    priority,
                    status
                )
                VALUES
                (
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, 'pending'
                )
            ");


            $insertComplaint->execute([

                $trackingCode,

                $userId,

                $categoryId,

                $old['title'],

                $old['description'],

                $old['address'],

                $old['area'],

                $old['city'],

                $old['state'],

                $old['pincode'],

                $old['priority']

            ]);


            $complaintId = (int)
                $pdo->lastInsertId();


            // ========================================
            // INSERT COMPLAINT IMAGES
            // ========================================

            if (!empty($uploadedFiles)) {

                $insertImage = $pdo->prepare("
                    INSERT INTO complaint_images
                    (
                        complaint_id,
                        image_path,
                        uploaded_at
                    )
                    VALUES (?, ?, NOW())
                ");


                foreach ($uploadedFiles as $file) {

                    if (!move_uploaded_file(

                        $file['tmp_name'],

                        $file['destination']

                    )) {

                        throw new RuntimeException(
                            'Unable to save an uploaded image.'
                        );
                    }


                    $movedFiles[] =
                        $file['destination'];


                    $insertImage->execute([

                        $complaintId,

                        $file['relative_path']

                    ]);
                }
            }


            // ========================================
            // NOTIFY ADMINS
            // ========================================

            $notificationMessage =
                'New complaint submitted: "'
                . $old['title']
                . '". Tracking ID: '
                . $trackingCode
                . '.';


            if (!notifyAdmins(

                $pdo,

                $complaintId,

                $notificationMessage

            )) {

                throw new RuntimeException(
                    'Unable to create admin notification.'
                );
            }


            // Commit transaction

            $pdo->commit();


            // Generate fresh CSRF token

            $_SESSION['csrf_token'] =
                bin2hex(random_bytes(32));


            // Store success message

            $_SESSION['complaint_success'] =
                $trackingCode;


            // Redirect after submission

            header(
                'Location: report-complaint.php?submitted=1'
            );

            exit;


        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();
            }


            // Remove images if submission fails

            foreach ($movedFiles as $filePath) {

                if (is_file($filePath)) {

                    unlink($filePath);
                }
            }


            error_log(
                'Complaint submission error: '
                . $e->getMessage()
            );


            $errors[] = 'Something went wrong while submitting your complaint. Please try again.';
        }
    }
}


// ========================================
// SUCCESS MESSAGE AFTER REDIRECT
// ========================================

if (
    isset($_GET['submitted']) &&
    $_GET['submitted'] === '1'
) {

    if (!empty($_SESSION['complaint_success'])) {

        $success = $_SESSION['complaint_success'];

        unset($_SESSION['complaint_success']);
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Report Complaint | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/citizen-layout.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/report-complaint.css">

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

            <div class="rc-breadcrumb">

                <a href="<?= BASE_URL ?>citizen/dashboard.php">
                    <i class="fa-solid fa-house"></i>
                    Dashboard
                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>Report Complaint</span>

            </div>

            <!-- Page Heading -->

            <div class="rc-heading">

                <div>

                    <h2>Report a Problem</h2>

                    <p>
                        Help us build a cleaner, safer and smarter city.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>citizen/my-complaints.php"
                   class="citizen-btn citizen-btn-outline">

                    <i class="fa-solid fa-clipboard-list"></i>

                    My Complaints

                </a>

            </div>

            <!-- Error Messages -->

            <?php if (!empty($errors)): ?>

                <div class="citizen-alert citizen-alert-error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <div>

                        <strong>
                            Please correct the following:
                        </strong>

                        <ul class="rc-error-list">

                            <?php foreach ($errors as $error): ?>

                                <li><?= e($error) ?></li>

                            <?php endforeach; ?>

                        </ul>

                    </div>

                </div>

            <?php endif; ?>

            <!-- Success Message -->

            <?php if ($success !== ''): ?>

                <div class="rc-success-card">

                    <div class="rc-success-icon">

                        <i class="fa-solid fa-check"></i>

                    </div>

                    <div class="rc-success-info">

                        <h3>Complaint Submitted Successfully!</h3>

                        <p>
                            Your complaint has been received.
                            Save your tracking ID for future reference.
                        </p>

                        <div class="rc-tracking-id">

                            Tracking ID:

                            <strong><?= e($success) ?></strong>

                        </div>

                        <a href="<?= BASE_URL ?>citizen/track-complaint.php?tracking_code=<?= rawurlencode($success) ?>"
                           class="citizen-btn citizen-btn-primary">

                            <i class="fa-solid fa-location-crosshairs"></i>

                            Track Complaint

                        </a>

                    </div>

                </div>

            <?php endif; ?>

            <!-- Main Grid -->

            <div class="rc-layout">

                <!-- Complaint Form -->

                <form method="POST"
                      action="<?= BASE_URL ?>citizen/report-complaint.php"
                      enctype="multipart/form-data"
                      class="rc-form"
                      id="reportComplaintForm">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION['csrf_token']) ?>">

                    <!-- ========================================
                         COMPLAINT DETAILS
                    ========================================= -->

                    <div class="rc-card">

                        <div class="rc-card-header">

                            <div class="rc-section-icon">

                                <i class="fa-solid fa-clipboard-list"></i>

                            </div>

                            <div>

                                <h3>Complaint Details</h3>

                                <p>
                                    Tell us about the problem you are facing.
                                </p>

                            </div>

                            <span class="rc-step">01</span>

                        </div>

                        <div class="rc-card-body">

                            <div class="rc-form-grid">

                                <!-- Title -->

                                <div class="rc-field rc-full">

                                    <label for="title">

                                        Complaint Title <span>*</span>

                                    </label>

                                    <input type="text"
                                           id="title"
                                           name="title"
                                           minlength="5"
                                           maxlength="150"
                                           placeholder="Example: Damaged road near main market"
                                           value="<?= e($old['title']) ?>"
                                           required>

                                </div>

                                <!-- Category -->

                                <div class="rc-field">

                                    <label for="category_id">

                                        Complaint Category <span>*</span>

                                    </label>

                                    <select id="category_id"
                                            name="category_id"
                                            required>

                                        <option value="">
                                            Select Category
                                        </option>

                                        <?php foreach ($categories as $category): ?>

                                            <option
                                                value="<?= e($category['category_id']) ?>"
                                                <?= (string) $old['category_id'] ===
                                                    (string) $category['category_id']
                                                    ? 'selected' : '' ?>>

                                                <?= e($category['category_name']) ?>

                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                                <!-- Priority -->

                                <div class="rc-field">

                                    <label for="priority">

                                        Priority Level <span>*</span>

                                    </label>

                                    <select id="priority"
                                            name="priority"
                                            required>

                                        <option value="low"
                                            <?= $old['priority'] === 'low'
                                                ? 'selected' : '' ?>>
                                            Low
                                        </option>

                                        <option value="medium"
                                            <?= $old['priority'] === 'medium'
                                                ? 'selected' : '' ?>>
                                            Medium
                                        </option>

                                        <option value="high"
                                            <?= $old['priority'] === 'high'
                                                ? 'selected' : '' ?>>
                                            High
                                        </option>

                                        <option value="emergency"
                                            <?= $old['priority'] === 'emergency'
                                                ? 'selected' : '' ?>>
                                            Emergency
                                        </option>

                                    </select>

                                </div>

                                <!-- Description -->

                                <div class="rc-field rc-full">

                                    <label for="description">

                                        Problem Description <span>*</span>

                                    </label>

                                    <textarea
                                        id="description"
                                        name="description"
                                        minlength="20"
                                        maxlength="5000"
                                        placeholder="Describe the problem in detail. Explain when it started and how it affects the residents..."
                                        required
                                    ><?= e($old['description']) ?></textarea>

                                    <div class="rc-field-bottom">

                                        <small>
                                            Minimum 20 characters
                                        </small>

                                        <small id="descriptionCount">
                                            0 / 5000
                                        </small>

                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>

                    <!-- ========================================
                         PROBLEM LOCATION
                    ========================================= -->

                    <div class="rc-card">

                        <div class="rc-card-header">

                            <div class="rc-section-icon">

                                <i class="fa-solid fa-location-dot"></i>

                            </div>

                            <div>

                                <h3>Problem Location</h3>

                                <p>
                                    Provide the exact address of the issue.
                                </p>

                            </div>

                            <span class="rc-step">02</span>

                        </div>

                        <div class="rc-card-body">

                            <div class="rc-form-grid">

                                <!-- Address -->

                                <div class="rc-field rc-full">

                                    <label for="address">

                                        Complete Address <span>*</span>

                                    </label>

                                    <input type="text"
                                           id="address"
                                           name="address"
                                           maxlength="255"
                                           placeholder="Street name, house number or nearby landmark"
                                           value="<?= e($old['address']) ?>"
                                           required>

                                </div>

                                <!-- Area -->

                                <div class="rc-field">

                                    <label for="area">

                                        Area / Locality <span>*</span>

                                    </label>

                                    <input type="text"
                                           id="area"
                                           name="area"
                                           maxlength="150"
                                           placeholder="Enter area or locality"
                                           value="<?= e($old['area']) ?>"
                                           required>

                                </div>

                                <!-- City -->

                                <div class="rc-field">

                                    <label for="city">

                                        City <span>*</span>

                                    </label>

                                    <input type="text"
                                           id="city"
                                           name="city"
                                           maxlength="100"
                                           placeholder="Enter city"
                                           value="<?= e($old['city']) ?>"
                                           required>

                                </div>

                                <!-- State -->

                                <div class="rc-field">

                                    <label for="state">

                                        State <span>*</span>

                                    </label>

                                    <input type="text"
                                           id="state"
                                           name="state"
                                           maxlength="100"
                                           placeholder="Enter state"
                                           value="<?= e($old['state']) ?>"
                                           required>

                                </div>

                                <!-- PIN Code -->

                                <div class="rc-field">

                                    <label for="pincode">

                                        PIN Code <span>*</span>

                                    </label>

                                    <input type="text"
                                           id="pincode"
                                           name="pincode"
                                           maxlength="6"
                                           inputmode="numeric"
                                           pattern="[0-9]{6}"
                                           placeholder="Enter 6-digit PIN code"
                                           value="<?= e($old['pincode']) ?>"
                                           required>

                                </div>

                            </div>

                        </div>

                    </div>

                    <!-- ========================================
                         PHOTO EVIDENCE
                    ========================================= -->

                    <div class="rc-card">

                        <div class="rc-card-header">

                            <div class="rc-section-icon">

                                <i class="fa-solid fa-camera"></i>

                            </div>

                            <div>

                                <h3>Photo Evidence</h3>

                                <p>
                                    Upload photos to help officers understand the issue.
                                </p>

                            </div>

                            <span class="rc-step">03</span>

                        </div>

                        <div class="rc-card-body">

                            <label for="images"
                                   class="rc-upload-zone"
                                   id="uploadZone">

                                <div class="rc-upload-icon">

                                    <i class="fa-solid fa-cloud-arrow-up"></i>

                                </div>

                                <h4>Click to upload or drag and drop</h4>

                                <p>
                                    JPG, PNG or WEBP
                                </p>

                                <span class="rc-upload-btn">

                                    <i class="fa-solid fa-folder-open"></i>

                                    Browse Files

                                </span>

                                <small>
                                    Maximum 5 images, 5 MB each
                                </small>

                                <input type="file"
                                       id="images"
                                       name="images[]"
                                       accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                       multiple>

                            </label>

                            <p id="uploadError"
                               class="rc-upload-error"
                               role="alert"
                               hidden>
                            </p>

                            <div class="rc-image-preview"
                                 id="imagePreview">
                            </div>

                            <div class="rc-upload-footer"
                                 id="uploadFooter"
                                 hidden>

                                <span id="fileCount"></span>

                                <button type="button"
                                        id="clearImages"
                                        class="rc-clear-btn">

                                    <i class="fa-solid fa-trash"></i>

                                    Remove All

                                </button>

                            </div>

                        </div>

                    </div>

                    <!-- Submit Section -->

                    <div class="rc-submit-card">

                        <div class="rc-submit-note">

                            <i class="fa-solid fa-circle-info"></i>

                            <p>
                                Please verify your complaint details
                                before submitting.
                            </p>

                        </div>

                        <div class="rc-submit-actions">

                            <a href="<?= BASE_URL ?>citizen/dashboard.php"
                               class="citizen-btn citizen-btn-outline">

                                Cancel

                            </a>

                            <button type="submit"
                                    class="citizen-btn citizen-btn-primary"
                                    <?= empty($categories)
                                        ? 'disabled' : '' ?>>

                                <i class="fa-solid fa-paper-plane"></i>

                                Submit Complaint

                            </button>

                        </div>

                    </div>

                </form>

                <!-- ========================================
                     RIGHT INFORMATION PANEL
                ========================================= -->

                <aside class="rc-info-panel">

                    <!-- Guidelines -->

                    <div class="rc-info-card">

                        <div class="rc-info-heading">

                            <div class="rc-info-icon">

                                <i class="fa-solid fa-lightbulb"></i>

                            </div>

                            <h3>Reporting Guidelines</h3>

                        </div>

                        <div class="rc-guideline">

                            <i class="fa-solid fa-circle-check"></i>

                            <p>
                                Provide a clear and meaningful complaint title.
                            </p>

                        </div>

                        <div class="rc-guideline">

                            <i class="fa-solid fa-circle-check"></i>

                            <p>
                                Select the appropriate complaint category.
                            </p>

                        </div>

                        <div class="rc-guideline">

                            <i class="fa-solid fa-circle-check"></i>

                            <p>
                                Enter an accurate location and nearby landmark.
                            </p>

                        </div>

                        <div class="rc-guideline">

                            <i class="fa-solid fa-circle-check"></i>

                            <p>
                                Upload clear photos whenever possible.
                            </p>

                        </div>

                        <div class="rc-guideline">

                            <i class="fa-solid fa-circle-check"></i>

                            <p>
                                Avoid submitting duplicate complaints.
                            </p>

                        </div>

                    </div>

                    <!-- Priority Guide -->

                    <div class="rc-info-card">

                        <div class="rc-info-heading">

                            <div class="rc-info-icon">

                                <i class="fa-solid fa-flag"></i>

                            </div>

                            <h3>Priority Guide</h3>

                        </div>

                        <div class="rc-priority-item">

                            <span class="rc-priority low">
                                Low
                            </span>

                            <p>Minor issues that are not urgent.</p>

                        </div>

                        <div class="rc-priority-item">

                            <span class="rc-priority medium">
                                Medium
                            </span>

                            <p>Issues affecting daily activities.</p>

                        </div>

                        <div class="rc-priority-item">

                            <span class="rc-priority high">
                                High
                            </span>

                            <p>Serious problems requiring prompt attention.</p>

                        </div>

                        <div class="rc-priority-item">

                            <span class="rc-priority emergency">
                                Emergency
                            </span>

                            <p>Critical civic issues requiring urgent action.</p>

                        </div>

                    </div>

                    <!-- What Happens Next -->

                    <div class="rc-info-card">

                        <div class="rc-info-heading">

                            <div class="rc-info-icon">

                                <i class="fa-solid fa-route"></i>

                            </div>

                            <h3>What Happens Next?</h3>

                        </div>

                        <div class="rc-process">

                            <div class="rc-process-item">

                                <span>1</span>

                                <div>
                                    <h4>Submit Complaint</h4>
                                    <p>Your report is registered.</p>
                                </div>

                            </div>

                            <div class="rc-process-item">

                                <span>2</span>

                                <div>
                                    <h4>Verification</h4>
                                    <p>Admin reviews your complaint.</p>
                                </div>

                            </div>

                            <div class="rc-process-item">

                                <span>3</span>

                                <div>
                                    <h4>Officer Assignment</h4>
                                    <p>A concerned officer is assigned.</p>
                                </div>

                            </div>

                            <div class="rc-process-item">

                                <span>4</span>

                                <div>
                                    <h4>Resolution</h4>
                                    <p>Track updates until completion.</p>
                                </div>

                            </div>

                        </div>

                    </div>

                    <!-- Help Card -->

                    <div class="rc-help-card">

                        <i class="fa-solid fa-headset"></i>

                        <h3>Need Assistance?</h3>

                        <p>
                            Contact our support team if you need help
                            submitting a complaint.
                        </p>

                        <a href="<?= BASE_URL ?>contact.php">

                            Contact Support

                            <i class="fa-solid fa-arrow-right"></i>

                        </a>

                    </div>

                </aside>

            </div>

        </section>

    </main>

</div>

<script src="<?= BASE_URL ?>assets/js/citizen-layout.js"></script>

<script src="<?= BASE_URL ?>assets/js/report-complaint.js"></script>

</body>

</html>