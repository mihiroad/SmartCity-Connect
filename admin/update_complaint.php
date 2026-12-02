<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notification-helper.php';
require_once __DIR__ . '/../includes/audit-helper.php';

requireRole('admin');


// ========================================
// REDIRECT FUNCTION
// ========================================

function complaintRedirect($complaintId = 0)
{
    $url = BASE_URL . 'admin/manage_complaints.php';

    if ($complaintId > 0) {

        $url = BASE_URL .
            'admin/view_complaint.php?id=' .
            $complaintId;
    }

    header('Location: ' . $url);
    exit;
}


// ========================================
// REQUEST VALIDATION
// ========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    complaintRedirect();
}

$adminId = (int) $_SESSION['user_id'];

$complaintId = filter_var(
    $_POST['complaint_id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$complaintId || $complaintId < 1) {

    $_SESSION['admin_error'] = 'Invalid complaint ID.';

    complaintRedirect();
}


// ========================================
// CSRF VALIDATION
// ========================================

$csrfToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfToken) ||
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $csrfToken)
) {

    $_SESSION['admin_error'] = 'Invalid security token.';

    complaintRedirect($complaintId);
}


// ========================================
// FORM DATA
// ========================================

$departmentInput = $_POST['department_id'] ?? '';
$officerInput = $_POST['officer_id'] ?? '';
$status = $_POST['status'] ?? '';
$remarks = $_POST['remarks'] ?? '';

if (
    !is_string($departmentInput) ||
    !is_string($officerInput) ||
    !is_string($status) ||
    !is_string($remarks)
) {

    $_SESSION['admin_error'] = 'Invalid form data.';

    complaintRedirect($complaintId);
}

$remarks = trim($remarks);

$departmentId = null;
$officerId = null;


// ========================================
// DEPARTMENT VALIDATION
// ========================================

if ($departmentInput !== '') {

    $departmentId = filter_var(
        $departmentInput,
        FILTER_VALIDATE_INT
    );

    if (!$departmentId || $departmentId < 1) {

        $_SESSION['admin_error'] =
            'Invalid department selection.';

        complaintRedirect($complaintId);
    }
}


// ========================================
// OFFICER VALIDATION
// ========================================

if ($officerInput !== '') {

    $officerId = filter_var(
        $officerInput,
        FILTER_VALIDATE_INT
    );

    if (!$officerId || $officerId < 1) {

        $_SESSION['admin_error'] =
            'Invalid officer selection.';

        complaintRedirect($complaintId);
    }
}


// ========================================
// STATUS VALIDATION
// ========================================

$allowedStatuses = [
    'pending',
    'verified',
    'assigned',
    'in_progress',
    'resolved',
    'rejected',
    'reopened',
    'closed'
];

if (!in_array($status, $allowedStatuses, true)) {

    $_SESSION['admin_error'] =
        'Invalid complaint status.';

    complaintRedirect($complaintId);
}

if (mb_strlen($remarks) > 1000) {

    $_SESSION['admin_error'] =
        'Remarks cannot exceed 1000 characters.';

    complaintRedirect($complaintId);
}

if ($officerId !== null && $departmentId === null) {

    $_SESSION['admin_error'] =
        'Please select a department first.';

    complaintRedirect($complaintId);
}

if (
    in_array($status, ['assigned', 'in_progress'], true) &&
    ($departmentId === null || $officerId === null)
) {

    $_SESSION['admin_error'] =
        'Department and officer are required for this status.';

    complaintRedirect($complaintId);
}

if (
    $officerId !== null &&
    in_array($status, ['pending', 'verified'], true)
) {

    $_SESSION['admin_error'] =
        'Select Assigned status when assigning an officer.';

    complaintRedirect($complaintId);
}


// ========================================
// UPDATE COMPLAINT
// ========================================

try {

    $pdo->beginTransaction();


    // Fetch and lock complaint

    $stmt = $pdo->prepare("
        SELECT
            complaint_id,
            user_id,
            tracking_code,
            title,
            department_id,
            assigned_officer_id,
            status,
            resolved_at
        FROM complaints
        WHERE complaint_id = ?
        FOR UPDATE
    ");

    $stmt->execute([$complaintId]);

    $complaint = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$complaint) {

        throw new RuntimeException(
            'Complaint not found.'
        );
    }


    // Existing complaint information

    $citizenId = (int) $complaint['user_id'];

    $trackingCode = $complaint['tracking_code'];

    $complaintTitle = $complaint['title'];

    $oldStatus = $complaint['status'];

    $oldDepartmentId = $complaint['department_id'] !== null
        ? (int) $complaint['department_id']
        : null;

    $oldOfficerId = $complaint['assigned_officer_id'] !== null
        ? (int) $complaint['assigned_officer_id']
        : null;


    $departmentName = 'Not Assigned';
    $officerName = 'Not Assigned';


    // ========================================
    // CHECK ACTIVE DEPARTMENT
    // ========================================

    if ($departmentId !== null) {

        $stmt = $pdo->prepare("
            SELECT department_id, department_name, status
            FROM departments
            WHERE department_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$departmentId]);

        $department = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !$department ||
            $department['status'] !== 'active'
        ) {

            throw new RuntimeException(
                'Selected department is inactive or unavailable.'
            );
        }

        $departmentName =
            $department['department_name'];
    }


    // ========================================
    // CHECK ELIGIBLE OFFICER
    // ========================================

    if ($officerId !== null) {

        $stmt = $pdo->prepare("
            SELECT
                user_id,
                name,
                department_id,
                role,
                status
            FROM users
            WHERE user_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$officerId]);

        $officer = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !$officer ||
            $officer['role'] !== 'officer' ||
            $officer['status'] !== 'active'
        ) {

            throw new RuntimeException(
                'Selected officer is inactive or unavailable.'
            );
        }

        if (
            (int) $officer['department_id'] !== $departmentId
        ) {

            throw new RuntimeException(
                'Selected officer does not belong to this department.'
            );
        }

        $officerName = $officer['name'];
    }


    // ========================================
    // CHECK CHANGES
    // ========================================

    $departmentChanged =
        $oldDepartmentId !== $departmentId;

    $officerChanged =
        $oldOfficerId !== $officerId;

    $statusChanged =
        $oldStatus !== $status;


    if (
        !$departmentChanged &&
        !$officerChanged &&
        !$statusChanged &&
        $remarks === ''
    ) {

        $pdo->commit();

        $_SESSION['admin_success'] =
            'No changes were required.';

        complaintRedirect($complaintId);
    }


    // ========================================
    // RESOLUTION DATE
    // ========================================

    $resolvedAt = $complaint['resolved_at'];

    if (in_array($status, ['resolved', 'closed'], true)) {

        if (
            !in_array($oldStatus, ['resolved', 'closed'], true) ||
            empty($resolvedAt)
        ) {

            $resolvedAt = date('Y-m-d H:i:s');
        }

    } else {

        $resolvedAt = null;
    }


    // ========================================
    // UPDATE COMPLAINT RECORD
    // ========================================

    $stmt = $pdo->prepare("
        UPDATE complaints
        SET
            department_id = ?,

            assigned_by = CASE
                WHEN ? IS NULL THEN NULL
                WHEN ? = 1 THEN ?
                ELSE assigned_by
            END,

            assigned_officer_id = ?,
            status = ?,
            resolved_at = ?,
            updated_at = NOW()

        WHERE complaint_id = ?
    ");

    $stmt->execute([

        $departmentId,

        $officerId,

        ($officerChanged || $departmentChanged) ? 1 : 0,

        $adminId,

        $officerId,

        $status,

        $resolvedAt,

        $complaintId

    ]);


    // ========================================
    // GENERATE HISTORY REMARKS
    // ========================================

    $history = [];

    if ($departmentChanged) {

        $history[] =
            'Department changed to: ' . $departmentName;
    }

    if ($officerChanged) {

        $history[] =
            'Assigned officer changed to: ' . $officerName;
    }

    if ($statusChanged) {

        $history[] =
            'Status changed from ' .
            ucwords(str_replace('_', ' ', $oldStatus)) .
            ' to ' .
            ucwords(str_replace('_', ' ', $status));
    }

    if ($remarks !== '') {

        $history[] = 'Admin remarks: ' . $remarks;
    }

    $historyRemarks = implode('. ', $history);


    // ========================================
    // SAVE COMPLAINT HISTORY
    // ========================================

    $stmt = $pdo->prepare("
        INSERT INTO complaint_updates
        (
            complaint_id,
            updated_by,
            old_status,
            new_status,
            remarks,
            created_at
        )
        VALUES (?, ?, ?, ?, ?, NOW())
    ");

    $stmt->execute([

        $complaintId,

        $adminId,

        $oldStatus,

        $status,

        $historyRemarks

    ]);


    // ========================================
    // NOTIFY NEW OFFICER
    // ========================================

    if ($officerChanged && $officerId !== null) {

        $message =
            "New complaint assigned to you: " .
            $complaintTitle .
            " (" . $trackingCode . "). " .
            "Department: " . $departmentName . ".";

        if (!createNotification(
            $pdo,
            $officerId,
            $complaintId,
            $message
        )) {

            throw new RuntimeException(
                'Unable to notify assigned officer.'
            );
        }
    }


    // ========================================
    // NOTIFY PREVIOUS OFFICER
    // ========================================

    if ($officerChanged && $oldOfficerId !== null) {

        $message =
            "Complaint " . $trackingCode .
            " is no longer assigned to you.";

        if (!createNotification(
            $pdo,
            $oldOfficerId,
            $complaintId,
            $message
        )) {

            throw new RuntimeException(
                'Unable to notify previous officer.'
            );
        }
    }


    // ========================================
    // NOTIFY EXISTING OFFICER
    // ========================================

    if (
        !$officerChanged &&
        $officerId !== null &&
        ($statusChanged || $departmentChanged)
    ) {

        $message =
            "Complaint " . $trackingCode .
            " has been updated by the administrator. " .
            "Current status: " .
            ucwords(str_replace('_', ' ', $status)) . ".";

        if (!createNotification(
            $pdo,
            $officerId,
            $complaintId,
            $message
        )) {

            throw new RuntimeException(
                'Unable to notify officer.'
            );
        }
    }


    // ========================================
    // NOTIFY CITIZEN
    // ========================================

    if (
        $departmentChanged ||
        $officerChanged ||
        $statusChanged
    ) {

        $message =
            "Your complaint " . $trackingCode .
            " has been updated. " .
            "Department: " . $departmentName . ". " .
            "Officer: " . $officerName . ". " .
            "Status: " .
            ucwords(str_replace('_', ' ', $status)) . ".";

        if (!createNotification(
            $pdo,
            $citizenId,
            $complaintId,
            $message
        )) {

            throw new RuntimeException(
                'Unable to notify citizen.'
            );
        }
    }

    // Record complaint activity

$auditAction = $officerChanged
    ? 'Assign Complaint'
    : 'Update Complaint';

$auditDetails =
    'Complaint: ' . $trackingCode .
    ' | Department: ' . $departmentName .
    ' | Officer: ' . $officerName .
    ' | Old Status: ' . $oldStatus .
    ' | New Status: ' . $status;

if (!createAuditLog(
    $pdo,
    $auditAction,
    $auditDetails
)) {
    throw new RuntimeException(
        'Unable to record complaint activity.'
    );
}

    // ========================================
    // COMMIT TRANSACTION
    // ========================================

    $pdo->commit();

    $_SESSION['admin_success'] =
        'Complaint updated successfully.';

    complaintRedirect($complaintId);


} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Complaint assignment error: ' .
        $e->getMessage()
    );

    $_SESSION['admin_error'] =
        'Unable to update complaint. Please try again.';

    complaintRedirect($complaintId);


} catch (RuntimeException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['admin_error'] = $e->getMessage();

    complaintRedirect($complaintId);


} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    $_SESSION['admin_error'] =
        'Something went wrong. Please try again.';

    complaintRedirect($complaintId);
}