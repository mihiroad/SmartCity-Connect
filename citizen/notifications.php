<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('citizen');

header('Location: ' . BASE_URL . 'notifications.php');

exit;

$userId = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';

$allowedRoles = ['citizen', 'officer', 'admin'];

if (!in_array($role, $allowedRoles, true)) {
    http_response_code(403);
    exit('Access denied.');
}

$dashboardUrl = BASE_URL . $role . '/dashboard.php';

// CSRF Protection
if (empty($_SESSION['notification_csrf'])) {
    $_SESSION['notification_csrf'] = bin2hex(random_bytes(32));
}

$success = $_SESSION['notification_success'] ?? '';
$error = $_SESSION['notification_error'] ?? '';

unset(
    $_SESSION['notification_success'],
    $_SESSION['notification_error']
);

function e($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Notification Filter
$filter = $_GET['filter'] ?? 'all';

if (!in_array($filter, ['all', 'unread'], true)) {
    $filter = 'all';
}

// Handle Notification Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['notification_csrf'], $token)
    ) {

        $_SESSION['notification_error'] =
            'Invalid request. Please try again.';

    } else {

        try {

            // Mark All as Read
            if (isset($_POST['mark_all_read'])) {

                $stmt = $pdo->prepare("
                    UPDATE notifications
                    SET is_read = 1
                    WHERE user_id = ?
                      AND is_read = 0
                ");

                $stmt->execute([$userId]);

                $_SESSION['notification_success'] =
                    'All notifications marked as read.';

            }

            // Mark Individual Notification
            elseif (isset($_POST['mark_read'])) {

                $notificationId = filter_input(
                    INPUT_POST,
                    'notification_id',
                    FILTER_VALIDATE_INT
                );

                if (!$notificationId || $notificationId < 1) {

                    $_SESSION['notification_error'] =
                        'Invalid notification.';

                } else {

                    $stmt = $pdo->prepare("
                        UPDATE notifications
                        SET is_read = 1
                        WHERE notification_id = ?
                          AND user_id = ?
                          AND is_read = 0
                    ");

                    $stmt->execute([
                        $notificationId,
                        $userId
                    ]);

                    if ($stmt->rowCount() > 0) {

                        $_SESSION['notification_success'] =
                            'Notification marked as read.';

                    } else {

                        $_SESSION['notification_error'] =
                            'Notification unavailable or already read.';
                    }
                }
            }

        } catch (PDOException $exception) {

            error_log(
                'Notification Update: ' .
                $exception->getMessage()
            );

            $_SESSION['notification_error'] =
                'Unable to update notifications.';
        }
    }

    header(
        'Location: ' . BASE_URL .
        'notifications.php?filter=' . urlencode($filter)
    );

    exit;
}

// Default Values
$totalCount = 0;
$unreadCount = 0;
$readCount = 0;
$notifications = [];

try {

    // Total Notifications
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM notifications
        WHERE user_id = ?
    ");

    $stmt->execute([$userId]);

    $totalCount = (int)$stmt->fetchColumn();

    // Unread Notifications
    $unreadCount = getUnreadNotificationCount(
        $pdo,
        $userId
    );

    $readCount = $totalCount - $unreadCount;

    // Fetch Notifications
    $sql = "
        SELECT *
        FROM notifications
        WHERE user_id = ?
    ";

    if ($filter === 'unread') {
        $sql .= " AND is_read = 0";
    }

    $sql .= "
        ORDER BY created_at DESC,
                 notification_id DESC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([$userId]);

    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $exception) {

    error_log(
        'Notification Load: ' .
        $exception->getMessage()
    );

    $error = 'Unable to load notifications.';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Notifications | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/notifications.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<header class="notification-navbar">

    <div class="navbar-inner">

        <a href="<?= BASE_URL ?>index.php"
           class="notification-logo">

            <i class="fa-solid fa-city"></i>

            SmartCity<span>Connect</span>

        </a>

        <span class="role-badge">

            <i class="fa-solid fa-user-shield"></i>

            <?= e(ucfirst($role)) ?> Panel

        </span>

    </div>

</header>

<div class="notification-container">

    <!-- Page Header -->

    <div class="page-header">

        <a href="<?= e($dashboardUrl) ?>"
           class="back-link">

            <i class="fa-solid fa-arrow-left"></i>
            Back to Dashboard

        </a>

        <div class="header-content">

            <div>

                <h1>Notifications</h1>

                <p>
                    Stay updated with your latest complaints
                    and activities.
                </p>

            </div>

            <div class="unread-badge">

                <i class="fa-regular fa-bell"></i>

                <?= $unreadCount ?> Unread

            </div>

        </div>

    </div>

    <!-- Messages -->

    <?php if ($success): ?>

        <div class="alert success">

            <i class="fa-solid fa-circle-check"></i>

            <?= e($success) ?>

        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="alert error">

            <i class="fa-solid fa-circle-exclamation"></i>

            <?= e($error) ?>

        </div>

    <?php endif; ?>

    <!-- Notification Statistics -->

    <div class="notification-stats">

        <div class="notification-stat">

            <div class="stat-icon green">
                <i class="fa-solid fa-bell"></i>
            </div>

            <div>
                <p>Total Notifications</p>
                <h2><?= $totalCount ?></h2>
            </div>

        </div>

        <div class="notification-stat">

            <div class="stat-icon orange">
                <i class="fa-solid fa-envelope"></i>
            </div>

            <div>
                <p>Unread Notifications</p>
                <h2><?= $unreadCount ?></h2>
            </div>

        </div>

        <div class="notification-stat">

            <div class="stat-icon blue">
                <i class="fa-solid fa-envelope-open"></i>
            </div>

            <div>
                <p>Read Notifications</p>
                <h2><?= $readCount ?></h2>
            </div>

        </div>

    </div>

    <!-- Notification Section -->

    <div class="notification-card">

        <div class="notification-heading">

            <div>

                <h2>Recent Notifications</h2>

                <p>
                    Showing <?= count($notifications) ?>
                    notifications.
                </p>

            </div>

            <?php if ($unreadCount > 0): ?>

                <form method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION['notification_csrf']) ?>">

                    <button type="submit"
                            name="mark_all_read"
                            class="mark-all-btn">

                        <i class="fa-solid fa-check-double"></i>

                        Mark All as Read

                    </button>

                </form>

            <?php endif; ?>

        </div>

        <!-- Filters -->

        <div class="notification-filters">

            <a href="?filter=all"
               class="<?= $filter === 'all' ? 'active' : '' ?>">

                All (<?= $totalCount ?>)

            </a>

            <a href="?filter=unread"
               class="<?= $filter === 'unread' ? 'active' : '' ?>">

                Unread (<?= $unreadCount ?>)

            </a>

        </div>

        <!-- Notification List -->

        <?php if (!empty($notifications)): ?>

            <div class="notification-list">

                <?php foreach ($notifications as $notification): ?>

                    <?php

                    $isRead = (int)$notification['is_read'] === 1;

                    $type = $notification['notification_type']
                        ?? 'general';

                    $title = $notification['title']
                        ?? 'Complaint Update';

                    $icons = [
                        'complaint' => 'fa-clipboard-list',
                        'status' => 'fa-bell',
                        'assignment' => 'fa-user-check',
                        'general' => 'fa-circle-info'
                    ];

                    $icon = $icons[$type] ?? 'fa-bell';

                    ?>

                    <div class="notification-item <?= $isRead ? 'read' : 'unread' ?>">

                        <div class="notification-icon <?= e($type) ?>">

                            <i class="fa-solid <?= e($icon) ?>"></i>

                        </div>

                        <div class="notification-content">

                            <div class="notification-title">

                                <h3><?= e($title) ?></h3>

                                <?php if (!$isRead): ?>

                                    <span class="new-badge">
                                        New
                                    </span>

                                <?php endif; ?>

                            </div>

                            <p>
                                <?= nl2br(e($notification['message'])) ?>
                            </p>

                            <span class="notification-date">

                                <i class="fa-regular fa-clock"></i>

                                <?= e(date(
                                    'd M Y, h:i A',
                                    strtotime($notification['created_at'])
                                )) ?>

                            </span>

                        </div>

                        <?php if (!$isRead): ?>

                            <form method="POST"
                                  class="read-form">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= e($_SESSION['notification_csrf']) ?>">

                                <input type="hidden"
                                       name="notification_id"
                                       value="<?= (int)$notification['notification_id'] ?>">

                                <button type="submit"
                                        name="mark_read"
                                        class="mark-read-btn"
                                        title="Mark as read"
                                        aria-label="Mark as read">

                                    <i class="fa-solid fa-check"></i>

                                </button>

                            </form>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty-state">

                <div class="empty-icon">
                    <i class="fa-regular fa-bell-slash"></i>
                </div>

                <h3>No Notifications</h3>

                <p>

                    <?= $filter === 'unread'
                        ? 'You have no unread notifications.'
                        : 'Your latest notifications will appear here.' ?>

                </p>

                <a href="<?= e($dashboardUrl) ?>"
                   class="dashboard-btn">

                    Back to Dashboard

                </a>

            </div>

        <?php endif; ?>

    </div>

    <footer class="notification-footer">

        &copy; <?= date('Y') ?> SmartCity Connect.
        All rights reserved.

    </footer>

</div>

</body>
</html>
