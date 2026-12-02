<?php

require_once __DIR__ . '/../config/config.php';

function createAuditLog(
    PDO $pdo,
    string $action,
    string $details = ''
): bool {

    $userId = (int) ($_SESSION['user_id'] ?? 0);

    if ($userId <= 0) {
        return false;
    }

    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;

    if (!filter_var($ipAddress, FILTER_VALIDATE_IP)) {
        $ipAddress = null;
    }

    try {

        $stmt = $pdo->prepare("
            INSERT INTO audit_logs
            (
                user_id,
                action,
                details,
                ip_address,
                created_at
            )
            VALUES (?, ?, ?, ?, NOW())
        ");

        return $stmt->execute([
            $userId,
            $action,
            $details,
            $ipAddress
        ]);

    } catch (PDOException $e) {

        error_log(
            'Audit log error: ' . $e->getMessage()
        );

        return false;
    }
}