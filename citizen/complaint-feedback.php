<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('citizen');

// ========================================
// HELPER FUNCTIONS
// ========================================

function cfE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function cfRedirect($id)
{
    header(
        'Location: ' . BASE_URL .
        'citizen/complaint-feedback.php?id=' . $id
    );

    exit;
}

function cfInput($key)
{
    $value = $_POST[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}

function cfDate($value)
{
    return empty($value)
        ? 'Not available'
        : date('d M Y, h:i A', strtotime($value));
}

// ========================================
// INITIAL VARIABLES
// ========================================

$citizenId = (int) $_SESSION['user_id'];

$complaintId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$complaintId || $complaintId < 1) {

    header(
        'Location: ' . BASE_URL .
        'citizen/my-complaints.php'
    );

    exit;
}

if (empty($_SESSION['cf_csrf'])) {

    $_SESSION['cf_csrf'] = bin2hex(random_bytes(32));
}

$success = $_SESSION['cf_success'] ?? '';
$error = $_SESSION['cf_error'] ?? '';

unset(
    $_SESSION['cf_success'],
    $_SESSION['cf_error']
);

$complaint = null;
$feedback = null;

// ========================================
// FETCH COMPLAINT AND FEEDBACK
// ========================================

try {

    $stmt = $pdo->prepare("
        SELECT
            c.*,
            cat.category_name,
            d.department_name,
            u.name AS officer_name

        FROM complaints c

        LEFT JOIN categories cat
            ON c.category_id = cat.category_id

        LEFT JOIN departments d
            ON c.department_id = d.department_id

        LEFT JOIN users u
            ON c.assigned_officer_id = u.user_id

        WHERE c.complaint_id = ?
        AND c.user_id = ?

        LIMIT 1
    ");

    $stmt->execute([
        $complaintId,
        $citizenId
    ]);

    $complaint = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$complaint) {

        http_response_code(404);

        exit('Complaint not found or access denied.');
    }

    $feedbackStmt = $pdo->prepare("
        SELECT rating, comment, created_at

        FROM feedback

        WHERE complaint_id = ?
        AND user_id = ?

        LIMIT 1
    ");

    $feedbackStmt->execute([
        $complaintId,
        $citizenId
    ]);

    $feedback = $feedbackStmt->fetch(
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    error_log(
        'Feedback Load Error: ' . $e->getMessage()
    );

    http_response_code(500);

    exit('Unable to load complaint details.');
}

// ========================================
// HANDLE FORM SUBMISSION
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['cf_csrf'], $token)
    ) {

        $_SESSION['cf_error'] =
            'Invalid request. Please try again.';

        cfRedirect($complaintId);
    }

    $action = cfInput('action');

    try {

        $pdo->beginTransaction();

        // Lock current complaint

        $lockStmt = $pdo->prepare("
            SELECT
                status,
                assigned_officer_id

            FROM complaints

            WHERE complaint_id = ?
            AND user_id = ?

            LIMIT 1

            FOR UPDATE
        ");

        $lockStmt->execute([
            $complaintId,
            $citizenId
        ]);

        $current = $lockStmt->fetch(
            PDO::FETCH_ASSOC
        );

        if (!$current) {

            throw new RuntimeException(
                'Complaint not found.'
            );
        }

        if ($current['status'] !== 'resolved') {

            throw new RuntimeException(
                'Only resolved complaints can be reviewed or reopened.'
            );
        }

        // ========================================
        // SUBMIT FEEDBACK
        // ========================================

        if ($action === 'feedback') {

            $rating = filter_var(
                $_POST['rating'] ?? null,
                FILTER_VALIDATE_INT
            );

            $comment = cfInput('comment');

            if (
                $rating === false ||
                $rating < 1 ||
                $rating > 5
            ) {

                throw new RuntimeException(
                    'Please select a rating from 1 to 5.'
                );
            }

            if (mb_strlen($comment) > 1000) {

                throw new RuntimeException(
                    'Feedback must be within 1000 characters.'
                );
            }

            // Check existing feedback

            $checkStmt = $pdo->prepare("
                SELECT COUNT(*)

                FROM feedback

                WHERE complaint_id = ?
            ");

            $checkStmt->execute([
                $complaintId
            ]);

            if ((int) $checkStmt->fetchColumn() > 0) {

                throw new RuntimeException(
                    'Feedback has already been submitted for this complaint.'
                );
            }

            // Insert feedback

            $insertStmt = $pdo->prepare("
                INSERT INTO feedback (
                    complaint_id,
                    user_id,
                    rating,
                    comment
                )

                VALUES (?, ?, ?, ?)
            ");

            $insertStmt->execute([
                $complaintId,
                $citizenId,
                $rating,
                $comment !== '' ? $comment : null
            ]);

            $message =
                'Thank you! Your feedback has been submitted successfully.';

        }

        // ========================================
        // REOPEN COMPLAINT
        // ========================================

        elseif ($action === 'reopen') {

            $reason = cfInput('reason');

            if (
                mb_strlen($reason) < 10 ||
                mb_strlen($reason) > 1000
            ) {

                throw new RuntimeException(
                    'Reopening reason must contain 10 to 1000 characters.'
                );
            }

            // Update complaint status

            $updateStmt = $pdo->prepare("
                UPDATE complaints

                SET
                    status = 'reopened',
                    resolved_at = NULL,
                    updated_at = NOW()

                WHERE complaint_id = ?
                AND user_id = ?
                AND status = 'resolved'
            ");

            $updateStmt->execute([
                $complaintId,
                $citizenId
            ]);

            if ($updateStmt->rowCount() !== 1) {

                throw new RuntimeException(
                    'Unable to reopen complaint.'
                );
            }

            // Insert complaint history

            $historyStmt = $pdo->prepare("
                INSERT INTO complaint_updates (
                    complaint_id,
                    updated_by,
                    old_status,
                    new_status,
                    remarks
                )

                VALUES (
                    ?,
                    ?,
                    'resolved',
                    'reopened',
                    ?
                )
            ");

            $historyStmt->execute([
                $complaintId,
                $citizenId,
                $reason
            ]);

            // Notify assigned officer

            if (!empty($current['assigned_officer_id'])) {

                $notificationStmt = $pdo->prepare("
                    INSERT INTO notifications (
                        user_id,
                        complaint_id,
                        message,
                        is_read,
                        created_at
                    )

                    VALUES (?, ?, ?, 0, NOW())
                ");

                $notificationStmt->execute([
                    $current['assigned_officer_id'],
                    $complaintId,
                    'Complaint ' .
                    $complaint['tracking_code'] .
                    ' has been reopened by the citizen.'
                ]);
            }

            $message =
                'Your complaint has been reopened successfully.';

        } else {

            throw new RuntimeException(
                'Invalid action.'
            );
        }

        $pdo->commit();

        $_SESSION['cf_success'] = $message;

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();
        }

        error_log(
            'Complaint Feedback Error: ' .
            $e->getMessage()
        );

        $_SESSION['cf_error'] =
            'Unable to process your request. Please try again.';

    } catch (RuntimeException $e) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();
        }

        $_SESSION['cf_error'] = $e->getMessage();

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();
        }

        error_log(
            'Complaint Feedback Error: ' .
            $e->getMessage()
        );

        $_SESSION['cf_error'] =
            'Something went wrong. Please try again.';
    }

    cfRedirect($complaintId);
}

// ========================================
// DISPLAY VARIABLES
// ========================================

$currentStatus = $complaint['status'];

$isResolved = $currentStatus === 'resolved';

$ratingLabels = [

    1 => 'Very Poor',
    2 => 'Poor',
    3 => 'Average',
    4 => 'Good',
    5 => 'Excellent'

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Complaint Feedback | SmartCity Connect</title>

    <!-- Common Citizen Layout -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/citizen-layout.css">

    <!-- Page CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/complaint-feedback.css">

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

            <div class="cf-breadcrumb">

                <a href="<?= BASE_URL ?>citizen/dashboard.php">

                    <i class="fa-solid fa-house"></i>

                    Dashboard

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <a href="<?= BASE_URL ?>citizen/my-complaints.php">

                    My Complaints

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>Complaint Feedback</span>

            </div>

            <!-- Page Heading -->

            <div class="cf-heading">

                <div>

                    <h2>Complaint Feedback</h2>

                    <p>
                        Help us improve municipal services
                        with your valuable feedback.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>citizen/view-complaint.php?id=<?= $complaintId ?>"
                   class="citizen-btn citizen-btn-outline">

                    <i class="fa-solid fa-arrow-left"></i>

                    Complaint Details

                </a>

            </div>

            <!-- Success Message -->

            <?php if ($success !== ''): ?>

                <div class="cf-alert cf-alert-success"
                     role="status">

                    <i class="fa-solid fa-circle-check"></i>

                    <?= cfE($success) ?>

                </div>

            <?php endif; ?>

            <!-- Error Message -->

            <?php if ($error !== ''): ?>

                <div class="cf-alert cf-alert-error"
                     role="alert">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= cfE($error) ?>

                </div>

            <?php endif; ?>

            <!-- ========================================
                 COMPLAINT SUMMARY
            ========================================= -->

            <div class="cf-summary-card">

                <div class="cf-summary-top">

                    <div class="cf-summary-icon">

                        <i class="fa-solid fa-clipboard-check"></i>

                    </div>

                    <div class="cf-summary-info">

                        <span class="cf-tracking-id">

                            #<?= cfE($complaint['tracking_code']) ?>

                        </span>

                        <h2>

                            <?= cfE($complaint['title']) ?>

                        </h2>

                        <p>

                            Submitted on

                            <?= cfE(
                                cfDate($complaint['created_at'])
                            ) ?>

                        </p>

                    </div>

                    <span class="citizen-status <?= cfE($currentStatus) ?>">

                        <?= cfE(
                            ucwords(
                                str_replace('_', ' ', $currentStatus)
                            )
                        ) ?>

                    </span>

                </div>

                <div class="cf-summary-grid">

                    <div class="cf-summary-item">

                        <i class="fa-solid fa-layer-group"></i>

                        <div>

                            <span>Category</span>

                            <strong>

                                <?= cfE(
                                    $complaint['category_name']
                                    ?? 'Uncategorized'
                                ) ?>

                            </strong>

                        </div>

                    </div>

                    <div class="cf-summary-item">

                        <i class="fa-solid fa-building"></i>

                        <div>

                            <span>Department</span>

                            <strong>

                                <?= cfE(
                                    $complaint['department_name']
                                    ?? 'Not assigned'
                                ) ?>

                            </strong>

                        </div>

                    </div>

                    <div class="cf-summary-item">

                        <i class="fa-solid fa-user-tie"></i>

                        <div>

                            <span>Assigned Officer</span>

                            <strong>

                                <?= cfE(
                                    $complaint['officer_name']
                                    ?? 'Not assigned'
                                ) ?>

                            </strong>

                        </div>

                    </div>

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

                <div class="cf-resolution-card">

                    <div class="cf-resolution-icon">

                        <i class="fa-solid fa-circle-check"></i>

                    </div>

                    <div>

                        <h3>Complaint Resolved</h3>

                        <p>

                            <?= nl2br(
                                cfE(
                                    $complaint['resolution_description']
                                    ?: 'Your complaint has been marked as resolved.'
                                )
                            ) ?>

                        </p>

                        <span>

                            <i class="fa-regular fa-calendar-check"></i>

                            Resolved on:

                            <?= cfE(
                                cfDate($complaint['resolved_at'])
                            ) ?>

                        </span>

                    </div>

                </div>

            <?php endif; ?>

            <!-- ========================================
                 FEEDBACK AND REOPEN GRID
            ========================================= -->

            <div class="cf-main-grid">

                <!-- FEEDBACK CARD -->

                <div class="cf-card">

                    <div class="cf-card-header">

                        <div class="cf-card-icon">

                            <i class="fa-solid fa-star"></i>

                        </div>

                        <div>

                            <h3>Rate Our Service</h3>

                            <p>
                                Tell us about your experience.
                            </p>

                        </div>

                    </div>

                    <div class="cf-card-body">

                        <?php if ($feedback): ?>

                            <!-- Existing Feedback -->

                            <div class="cf-submitted-feedback">

                                <div class="cf-feedback-success-icon">

                                    <i class="fa-solid fa-check"></i>

                                </div>

                                <h3>Feedback Submitted</h3>

                                <p>
                                    Thank you for sharing your experience.
                                </p>

                                <div class="cf-existing-stars"
                                     aria-label="<?= (int) $feedback['rating'] ?> out of 5 stars">

                                    <?php for ($i = 1; $i <= 5; $i++): ?>

                                        <i class="<?= $i <= (int) $feedback['rating']
                                            ? 'fa-solid'
                                            : 'fa-regular' ?> fa-star"></i>

                                    <?php endfor; ?>

                                </div>

                                <div class="cf-existing-rating">

                                    <?= (int) $feedback['rating'] ?>/5

                                    —

                                    <?= cfE(
                                        $ratingLabels[(int) $feedback['rating']]
                                        ?? ''
                                    ) ?>

                                </div>

                            </div>

                            <div class="cf-feedback-comment">

                                <h4>Your Feedback</h4>

                                <p>

                                    <?= nl2br(
                                        cfE(
                                            $feedback['comment']
                                            ?: 'No additional comments.'
                                        )
                                    ) ?>

                                </p>

                            </div>

                            <div class="cf-feedback-date">

                                <i class="fa-regular fa-clock"></i>

                                Submitted on

                                <?= cfE(
                                    cfDate($feedback['created_at'])
                                ) ?>

                            </div>

                        <?php elseif ($isResolved): ?>

                            <!-- Feedback Form -->

                            <form method="POST"
                                  class="cf-form">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= cfE($_SESSION['cf_csrf']) ?>">

                                <input type="hidden"
                                       name="action"
                                       value="feedback">

                                <div class="cf-rating-box">

                                    <h4>
                                        How satisfied are you?
                                    </h4>

                                    <p>
                                        Select a star to rate the service.
                                    </p>

                                    <fieldset class="cf-star-rating">

                                        <legend class="cf-sr-only">
                                            Service rating
                                        </legend>

                                        <?php for ($i = 5; $i >= 1; $i--): ?>

                                            <input type="radio"
                                                   name="rating"
                                                   id="rating<?= $i ?>"
                                                   value="<?= $i ?>"
                                                   required>

                                            <label for="rating<?= $i ?>"
                                                   title="<?= cfE($ratingLabels[$i]) ?>">

                                                <i class="fa-solid fa-star"
                                                   aria-hidden="true"></i>

                                                <span class="cf-sr-only">

                                                    <?= $i ?> stars

                                                </span>

                                            </label>

                                        <?php endfor; ?>

                                    </fieldset>

                                    <div class="cf-rating-text"
                                         id="cfRatingText"
                                         aria-live="polite">

                                        Select your rating

                                    </div>

                                </div>

                                <div class="cf-form-group">

                                    <label for="cfComment">

                                        Your Feedback

                                        <span>(Optional)</span>

                                    </label>

                                    <textarea name="comment"
                                              id="cfComment"
                                              rows="6"
                                              maxlength="1000"
                                              placeholder="Share your experience with the complaint resolution..."></textarea>

                                    <div class="cf-character-count">

                                        <span id="cfCommentCount">0</span>/1000 characters

                                    </div>

                                </div>

                                <button type="submit"
                                        class="citizen-btn citizen-btn-primary cf-full-btn">

                                    <i class="fa-solid fa-paper-plane"></i>

                                    Submit Feedback

                                </button>

                            </form>

                        <?php else: ?>

                            <div class="cf-empty-state">

                                <i class="fa-solid fa-star-half-stroke"></i>

                                <h4>Feedback Unavailable</h4>

                                <p>
                                    You can submit feedback when
                                    your complaint is resolved.
                                </p>

                            </div>

                        <?php endif; ?>

                    </div>

                </div>

                <!-- ========================================
                     REOPEN COMPLAINT CARD
                ========================================= -->

                <div class="cf-card">

                    <div class="cf-card-header">

                        <div class="cf-card-icon cf-orange-icon">

                            <i class="fa-solid fa-rotate-left"></i>

                        </div>

                        <div>

                            <h3>Reopen Complaint</h3>

                            <p>
                                Still facing the same problem?
                            </p>

                        </div>

                    </div>

                    <div class="cf-card-body">

                        <?php if ($isResolved): ?>

                            <div class="cf-warning-box">

                                <i class="fa-solid fa-circle-info"></i>

                                <div>

                                    <strong>
                                        Problem not fully resolved?
                                    </strong>

                                    <p>
                                        Reopen your complaint if the issue
                                        still exists or the resolution
                                        was not satisfactory.
                                    </p>

                                </div>

                            </div>

                            <form method="POST"
                                  class="cf-form"
                                  id="cfReopenForm">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= cfE($_SESSION['cf_csrf']) ?>">

                                <input type="hidden"
                                       name="action"
                                       value="reopen">

                                <div class="cf-form-group">

                                    <label for="cfReason">

                                        Reason for Reopening

                                        <span class="cf-required">*</span>

                                    </label>

                                    <textarea name="reason"
                                              id="cfReason"
                                              rows="7"
                                              minlength="10"
                                              maxlength="1000"
                                              placeholder="Explain why the problem has not been resolved properly..."
                                              required></textarea>

                                    <div class="cf-character-count">

                                        <span id="cfReasonCount">0</span>/1000 characters

                                    </div>

                                    <small class="cf-field-help">

                                        Minimum 10 characters required.

                                    </small>

                                </div>

                                <div class="cf-reopen-info">

                                    <h4>What happens next?</h4>

                                    <div>

                                        <i class="fa-solid fa-check"></i>

                                        Complaint status changes to Reopened.

                                    </div>

                                    <div>

                                        <i class="fa-solid fa-check"></i>

                                        Assigned officer receives a notification,
                                        if an officer is assigned.

                                    </div>

                                    <div>

                                        <i class="fa-solid fa-check"></i>

                                        Your reason is added to complaint history.

                                    </div>

                                </div>

                                <button type="submit"
                                        class="cf-reopen-btn">

                                    <i class="fa-solid fa-rotate-left"></i>

                                    Reopen Complaint

                                </button>

                            </form>

                        <?php elseif ($currentStatus === 'reopened'): ?>

                            <div class="cf-empty-state cf-reopened-state">

                                <i class="fa-solid fa-rotate-left"></i>

                                <h4>Complaint Reopened</h4>

                                <p>
                                    Your complaint has been reopened
                                    for further action.
                                </p>

                                <a href="<?= BASE_URL ?>citizen/track-complaint.php?tracking_code=<?= rawurlencode($complaint['tracking_code']) ?>"
                                   class="citizen-btn citizen-btn-primary">

                                    Track Complaint

                                </a>

                            </div>

                        <?php else: ?>

                            <div class="cf-empty-state">

                                <i class="fa-solid fa-lock"></i>

                                <h4>Reopen Unavailable</h4>

                                <p>
                                    Only complaints with resolved status
                                    can be reopened.
                                </p>

                            </div>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

            <!-- ========================================
                 INFORMATION SECTION
            ========================================= -->

            <div class="cf-help-card">

                <div class="cf-help-icon">

                    <i class="fa-solid fa-headset"></i>

                </div>

                <div class="cf-help-info">

                    <h3>Your Opinion Matters</h3>

                    <p>
                        Your feedback helps us improve public services
                        and build a cleaner, safer and smarter city.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>contact.php"
                   class="citizen-btn citizen-btn-outline">

                    Contact Support

                    <i class="fa-solid fa-arrow-right"></i>

                </a>

            </div>

            <!-- Bottom Actions -->

            <div class="cf-bottom-actions">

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

            <footer class="cf-footer">

                &copy; <?= date('Y') ?> SmartCity Connect.
                All rights reserved.

            </footer>

        </section>

    </main>

</div>

<!-- Common Citizen JavaScript -->

<script src="<?= BASE_URL ?>assets/js/citizen-layout.js"></script>

<script>

    // ========================================
    // INTERACTIVE STAR RATING
    // ========================================

    const ratingLabels = {

        1: 'Very Poor',
        2: 'Poor',
        3: 'Average',
        4: 'Good',
        5: 'Excellent'

    };

    const ratingInputs = document.querySelectorAll(
        'input[name="rating"]'
    );

    const ratingText = document.getElementById(
        'cfRatingText'
    );

    ratingInputs.forEach(function (input) {

        input.addEventListener('change', function () {

            if (ratingText) {

                ratingText.textContent =
                    input.value + '/5 - ' +
                    ratingLabels[input.value];

                ratingText.classList.add('selected');
            }

        });

    });

    // ========================================
    // CHARACTER COUNTERS
    // ========================================

    function setupCounter(inputId, countId) {

        const input = document.getElementById(inputId);

        const counter = document.getElementById(countId);

        if (!input || !counter) {

            return;
        }

        function updateCounter() {

            counter.textContent = input.value.length;
        }

        input.addEventListener('input', updateCounter);

        updateCounter();
    }

    setupCounter(
        'cfComment',
        'cfCommentCount'
    );

    setupCounter(
        'cfReason',
        'cfReasonCount'
    );

    // ========================================
    // REOPEN CONFIRMATION
    // ========================================

    const reopenForm = document.getElementById(
        'cfReopenForm'
    );

    if (reopenForm) {

        reopenForm.addEventListener(
            'submit',
            function (event) {

                const confirmed = window.confirm(
                    'Are you sure you want to reopen this complaint?'
                );

                if (!confirmed) {

                    event.preventDefault();
                }

            }
        );
    }

</script>

</body>

</html>