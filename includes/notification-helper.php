
<?php

require_once __DIR__ . '/../config/config.php';

// Create notification
function createNotification(
    PDO $pdo,
    int $userId,
    ?int $complaintId,
    string $message
): bool {

    if ($userId <= 0 || trim($message) === '') {
        return false;
    }

    try {

        $stmt = $pdo->prepare("
            INSERT INTO notifications
            (
                user_id,
                complaint_id,
                message,
                is_read,
                created_at
            )
            VALUES (?, ?, ?, 0, NOW())
        ");

        $result = $stmt->execute([
            $userId,
            $complaintId,
            $message
        ]);

        if (!$result) {
            error_log(
                'Notification Insert Error: ' .
                implode(' | ', $stmt->errorInfo())
            );
        }

        return $result;

    } catch (PDOException $e) {

        error_log(
            'Notification Error: ' . $e->getMessage()
        );

        return false;
    }
}


// Get unread notification count
function getUnreadNotificationCount(
    PDO $pdo,
    int $userId
): int {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM notifications
        WHERE user_id = ?
          AND is_read = 0
    ");

    $stmt->execute([$userId]);

    return (int)$stmt->fetchColumn();
}


// Notify all active admins
function notifyAdmins(
    PDO $pdo,
    int $complaintId,
    string $message
): bool {

    try {

        $stmt = $pdo->prepare("
            INSERT INTO notifications
            (
                user_id,
                complaint_id,
                message,
                is_read,
                created_at
            )
            SELECT user_id, ?, ?, 0, NOW()
            FROM users
            WHERE role = 'admin'
              AND status = 'active'
        ");

        $result = $stmt->execute([
            $complaintId,
            $message
        ]);

        if (!$result) {
            error_log(
                'Admin Notification Insert Error: ' .
                implode(' | ', $stmt->errorInfo())
            );
        }

        return $result;

    } catch (PDOException $e) {

        error_log(
            'Admin Notification Error: ' .
            $e->getMessage()
        );

        return false;
    }
}
