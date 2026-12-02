<?php

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/notification-helper.php';

requireLogin();

// ========================================
// INITIAL VARIABLES
// ========================================

$userId = (int) $_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';
$userName = $_SESSION['name'] ?? 'User';

if (!in_array($role, ['citizen', 'officer', 'admin'], true)) {
    http_response_code(403);
    exit('Access denied.');
}

if (empty($_SESSION['notification_csrf'])) {
    $_SESSION['notification_csrf'] = bin2hex(random_bytes(32));
}

function ntEscape($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

$filter = $_GET['filter'] ?? 'all';

if (!in_array($filter, ['all', 'unread', 'read'], true)) {
    $filter = 'all';
}

$success = $_SESSION['nt_success'] ?? '';
$error = $_SESSION['nt_error'] ?? '';

unset($_SESSION['nt_success'], $_SESSION['nt_error']);

// ========================================
// HANDLE NOTIFICATION ACTIONS
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['notification_csrf'], $token)
    ) {
        http_response_code(403);
        exit('Invalid security token.');
    }

    $action = $_POST['action'] ?? '';

    try {

        // Mark all notifications as read

        if ($action === 'mark_all') {

            $stmt = $pdo->prepare("
                UPDATE notifications
                SET is_read = 1
                WHERE user_id = ?
                AND is_read = 0
            ");

            $stmt->execute([$userId]);

            $_SESSION['nt_success'] =
                'All notifications have been marked as read.';

        }

        // Mark individual notification as read

        elseif ($action === 'mark_read') {

            $notificationId = filter_input(
                INPUT_POST,
                'notification_id',
                FILTER_VALIDATE_INT
            );

            if (!$notificationId || $notificationId < 1) {

                throw new RuntimeException(
                    'Invalid notification.'
                );
            }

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

            $_SESSION['nt_success'] =
                $stmt->rowCount() > 0
                    ? 'Notification marked as read.'
                    : 'No unread notification was updated.';

        } else {

            throw new RuntimeException(
                'Invalid notification action.'
            );
        }

    } catch (PDOException $e) {

        error_log(
            'Notification Error: ' . $e->getMessage()
        );

        $_SESSION['nt_error'] =
            'Unable to update notifications.';

    } catch (RuntimeException $e) {

        $_SESSION['nt_error'] = $e->getMessage();
    }

    header(
        'Location: ' . BASE_URL .
        'notifications.php?filter=' . urlencode($filter)
    );

    exit;
}

// ========================================
// NOTIFICATION STATISTICS
// ========================================

$totalCount = 0;
$unreadCount = 0;
$readCount = 0;
$notifications = [];
$totalPages = 1;

$page = filter_input(
    INPUT_GET,
    'page',
    FILTER_VALIDATE_INT
);

$page = max(1, (int) $page);

$limit = 10;

try {

    $countStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_count,
            COALESCE(
                SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END),
                0
            ) AS unread_count

        FROM notifications

        WHERE user_id = ?
    ");

    $countStmt->execute([$userId]);

    $stats = $countStmt->fetch(PDO::FETCH_ASSOC);

    $totalCount = (int) $stats['total_count'];

    $unreadCount = (int) $stats['unread_count'];

    $readCount = $totalCount - $unreadCount;

    // ========================================
    // FILTER AND PAGINATION
    // ========================================

    $filteredCount = $totalCount;

    if ($filter === 'unread') {
        $filteredCount = $unreadCount;
    }

    if ($filter === 'read') {
        $filteredCount = $readCount;
    }

    $totalPages = max(
        1,
        (int) ceil($filteredCount / $limit)
    );

    $page = min($page, $totalPages);

    $offset = ($page - 1) * $limit;

    // ========================================
    // FETCH NOTIFICATIONS
    // ========================================

    $sql = "
        SELECT
            n.*,
            c.tracking_code,
            c.title AS complaint_title,
            c.user_id AS complaint_owner_id,
            c.assigned_officer_id

        FROM notifications n

        LEFT JOIN complaints c
            ON n.complaint_id = c.complaint_id

        WHERE n.user_id = :user_id
    ";

    if ($filter === 'unread') {

        $sql .= " AND n.is_read = 0";

    } elseif ($filter === 'read') {

        $sql .= " AND n.is_read = 1";
    }

    $sql .= "
        ORDER BY
            n.created_at DESC,
            n.notification_id DESC

        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->bindValue(
        ':user_id',
        $userId,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':limit',
        $limit,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        ':offset',
        $offset,
        PDO::PARAM_INT
    );

    $stmt->execute();

    $notifications = $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    error_log(
        'Notification Load Error: ' . $e->getMessage()
    );

    $error = 'Unable to load notifications.';
}

// ========================================
// ROLE BASED COMPLAINT URL
// ========================================

function ntComplaintUrl($notification, $role, $userId)
{
    $complaintId = (int) (
        $notification['complaint_id'] ?? 0
    );

    if (
        $complaintId < 1 ||
        empty($notification['tracking_code'])
    ) {
        return '';
    }

    if (
        $role === 'citizen' &&
        (int) $notification['complaint_owner_id'] === $userId
    ) {
        return BASE_URL .
            'citizen/view-complaint.php?id=' .
            $complaintId;
    }

    if (
        $role === 'officer' &&
        (int) $notification['assigned_officer_id'] === $userId
    ) {
        return BASE_URL .
            'officer/view-complaint.php?id=' .
            $complaintId;
    }

    if ($role === 'admin') {

        return BASE_URL .
            'admin/view_complaint.php?id=' .
            $complaintId;
    }

    return '';
}

$dashboardUrl = BASE_URL . $role . '/dashboard.php';

$dashboardUrl = BASE_URL . $role . '/dashboard.php';

// ========================================
// ROLE BASED COMMON LAYOUT
// ========================================

$layouts = [

    'citizen' => [

        'body' => 'citizen-body',

        'layout' => 'citizen-layout',

        'main' => 'citizen-main',

        'content' => 'citizen-content',

        'css' => 'assets/css/citizen-layout.css',

        'js' => 'assets/js/citizen-layout.js',

        'sidebar' => __DIR__ . '/citizen/includes/sidebar.php',

        'header' => __DIR__ . '/citizen/includes/header.php'

    ],

    'officer' => [

        'body' => 'officer-body',

        'layout' => 'officer-layout',

        'main' => 'officer-main',

        'content' => 'officer-content',

        'css' => 'assets/css/officer-layout.css',

        'js' => 'assets/js/officer-layout.js',

        'sidebar' => __DIR__ . '/officer/includes/sidebar.php',

        'header' => __DIR__ . '/officer/includes/header.php'

    ],

    'admin' => [

        'body' => '',

        'layout' => 'admin-layout',

        'main' => 'main-content',

        'content' => 'dashboard-content',

        'css' => 'admin/assets/css/admin.css',

        'js' => '',

        'sidebar' => __DIR__ . '/admin/includes/sidebar.php',

        'header' => __DIR__ . '/admin/includes/header.php'

    ]

];

$ntLayout = $layouts[$role];

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Notifications | SmartCity Connect</title>

    <!-- ========================================
         ROLE BASED COMMON LAYOUT CSS
    ========================================= -->

    <link rel="stylesheet"
          href="<?= ntEscape(BASE_URL . $ntLayout['css']) ?>">

    <!-- ========================================
         NOTIFICATIONS PAGE CSS
    ========================================= -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/notifications.css">

    <!-- Font Awesome -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

          <?php if ($role === 'admin'): ?>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/notifications.css">

<?php endif; ?>

</head>

<body class="<?= ntEscape($ntLayout['body']) ?>">

<div class="<?= ntEscape($ntLayout['layout']) ?>">

    <!-- ========================================
         ROLE BASED COMMON SIDEBAR
    ========================================= -->

    <?php include $ntLayout['sidebar']; ?>

    <!-- ========================================
         MAIN CONTENT
    ========================================= -->

    <main class="<?= ntEscape($ntLayout['main']) ?>">

        <!-- ========================================
             ROLE BASED COMMON HEADER
        ========================================= -->

        <?php include $ntLayout['header']; ?>

        <!-- ========================================
             NOTIFICATION CONTENT
        ========================================= -->

        <section class="<?= ntEscape($ntLayout['content']) ?> nt-page">
            <!-- Breadcrumb -->

            <div class="nt-breadcrumb">

                <a href="<?= ntEscape($dashboardUrl) ?>">

                    <i class="fa-solid fa-house"></i>

                    Dashboard

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>Notifications</span>

            </div>

            <!-- Page Heading -->

            <div class="nt-heading">

                <div>

                    <h2>Notifications</h2>

                    <p>
                        Stay informed about your latest updates
                        and complaint activities.
                    </p>

                </div>

                <?php if ($unreadCount > 0): ?>

                    <form method="POST">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= ntEscape($_SESSION['notification_csrf']) ?>">

                        <input type="hidden"
                               name="action"
                               value="mark_all">

                        <button type="submit"
                                class="nt-primary-btn">

                            <i class="fa-solid fa-check-double"></i>

                            Mark All as Read

                        </button>

                    </form>

                <?php endif; ?>

            </div>

            <!-- Alert Messages -->

            <?php if ($success !== ''): ?>

                <div class="nt-alert success"
                     role="status">

                    <i class="fa-solid fa-circle-check"></i>

                    <?= ntEscape($success) ?>

                </div>

            <?php endif; ?>

            <?php if ($error !== ''): ?>

                <div class="nt-alert error"
                     role="alert">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= ntEscape($error) ?>

                </div>

            <?php endif; ?>

            <!-- ========================================
                 NOTIFICATION STATISTICS
            ========================================= -->

            <div class="nt-stats">

                <div class="nt-stat-card">

                    <div class="nt-stat-icon green">

                        <i class="fa-solid fa-bell"></i>

                    </div>

                    <div class="nt-stat-info">

                        <p>Total Notifications</p>

                        <h3><?= $totalCount ?></h3>

                        <small>All received updates</small>

                    </div>

                </div>

                <div class="nt-stat-card">

                    <div class="nt-stat-icon orange">

                        <i class="fa-solid fa-envelope"></i>

                    </div>

                    <div class="nt-stat-info">

                        <p>Unread Notifications</p>

                        <h3><?= $unreadCount ?></h3>

                        <small>Waiting for your attention</small>

                    </div>

                </div>

                <div class="nt-stat-card">

                    <div class="nt-stat-icon blue">

                        <i class="fa-solid fa-envelope-open"></i>

                    </div>

                    <div class="nt-stat-info">

                        <p>Read Notifications</p>

                        <h3><?= $readCount ?></h3>

                        <small>Previously viewed updates</small>

                    </div>

                </div>

            </div>

            <!-- ========================================
                 NOTIFICATION LIST
            ========================================= -->

            <div class="nt-card">

                <div class="nt-card-header">

                    <div>

                        <h3>

                            <i class="fa-regular fa-bell"></i>

                            Notification Center

                        </h3>

                        <p>
                            Manage all your recent notifications.
                        </p>

                    </div>

                    <!-- Filters -->

                    <div class="nt-tabs">

                        <a href="?filter=all"
                           class="<?= $filter === 'all' ? 'active' : '' ?>">

                            All

                            <span><?= $totalCount ?></span>

                        </a>

                        <a href="?filter=unread"
                           class="<?= $filter === 'unread' ? 'active' : '' ?>">

                            Unread

                            <span><?= $unreadCount ?></span>

                        </a>

                        <a href="?filter=read"
                           class="<?= $filter === 'read' ? 'active' : '' ?>">

                            Read

                            <span><?= $readCount ?></span>

                        </a>

                    </div>

                </div>

                <?php if (!empty($notifications)): ?>

                    <div class="nt-list">

                        <?php foreach ($notifications as $notification): ?>

                            <?php

                            $isUnread =
                                (int) $notification['is_read'] === 0;

                            $complaintUrl = ntComplaintUrl(
                                $notification,
                                $role,
                                $userId
                            );

                            ?>

                            <article class="nt-item <?= $isUnread ? 'unread' : '' ?>">

                                <div class="nt-item-icon">

                                    <i class="<?= $isUnread
                                        ? 'fa-solid fa-bell'
                                        : 'fa-regular fa-bell' ?>"></i>

                                </div>

                                <div class="nt-item-content">

                                    <div class="nt-item-title">

                                        <h4>

                                            <?= !empty($notification['complaint_id'])
                                                ? 'Complaint Update'
                                                : 'Notification' ?>

                                        </h4>

                                        <?php if ($isUnread): ?>

                                            <span class="nt-new">

                                                <span></span>

                                                New

                                            </span>

                                        <?php endif; ?>

                                    </div>

                                    <p class="nt-message">

                                        <?= nl2br(
                                            ntEscape(
                                                $notification['message']
                                            )
                                        ) ?>

                                    </p>

                                    <?php if (
                                        $complaintUrl !== '' &&
                                        !empty($notification['tracking_code'])
                                    ): ?>

                                        <div class="nt-complaint-info">

                                            <span class="nt-tracking">

                                                <i class="fa-solid fa-ticket"></i>

                                                <?= ntEscape(
                                                    $notification['tracking_code']
                                                ) ?>

                                            </span>

                                            <span class="nt-complaint-title">

                                                <?= ntEscape(
                                                    $notification['complaint_title']
                                                ) ?>

                                            </span>

                                        </div>

                                    <?php endif; ?>

                                    <div class="nt-item-bottom">

                                        <small class="nt-date">

                                            <i class="fa-regular fa-clock"></i>

                                            <?= ntEscape(
                                                date(
                                                    'd M Y, h:i A',
                                                    strtotime(
                                                        $notification['created_at']
                                                    )
                                                )
                                            ) ?>

                                        </small>

                                        <?php if ($complaintUrl !== ''): ?>

                                            <a href="<?= ntEscape($complaintUrl) ?>"
                                               class="nt-view-link">

                                                View Complaint

                                                <i class="fa-solid fa-arrow-right"></i>

                                            </a>

                                        <?php endif; ?>

                                    </div>

                                </div>

                                <div class="nt-item-actions">

                                    <?php if ($isUnread): ?>

                                        <form method="POST">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= ntEscape($_SESSION['notification_csrf']) ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="mark_read">

                                            <input type="hidden"
                                                   name="notification_id"
                                                   value="<?= (int) $notification['notification_id'] ?>">

                                            <button type="submit"
                                                    class="nt-read-btn"
                                                    title="Mark as read"
                                                    aria-label="Mark notification as read">

                                                <i class="fa-solid fa-check"></i>

                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <span class="nt-read-indicator"
                                              title="Already read"
                                              aria-label="Already read">

                                            <i class="fa-solid fa-check-double"></i>

                                        </span>

                                    <?php endif; ?>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                    <!-- Pagination -->

                    <?php if ($totalPages > 1): ?>

                        <div class="nt-pagination">

                            <span class="nt-page-info">

                                Page <?= $page ?>
                                of <?= $totalPages ?>

                            </span>

                            <div class="nt-page-buttons">

                                <?php if ($page > 1): ?>

                                    <a href="?filter=<?= urlencode($filter) ?>&page=<?= $page - 1 ?>"
                                       class="nt-page-btn"
                                       aria-label="Previous page">

                                        <i class="fa-solid fa-chevron-left"></i>

                                    </a>

                                <?php endif; ?>

                                <?php

                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);

                                ?>

                                <?php for (
                                    $i = $startPage;
                                    $i <= $endPage;
                                    $i++
                                ): ?>

                                    <a href="?filter=<?= urlencode($filter) ?>&page=<?= $i ?>"
                                       class="nt-page-btn <?= $i === $page ? 'active' : '' ?>">

                                        <?= $i ?>

                                    </a>

                                <?php endfor; ?>

                                <?php if ($page < $totalPages): ?>

                                    <a href="?filter=<?= urlencode($filter) ?>&page=<?= $page + 1 ?>"
                                       class="nt-page-btn"
                                       aria-label="Next page">

                                        <i class="fa-solid fa-chevron-right"></i>

                                    </a>

                                <?php endif; ?>

                            </div>

                        </div>

                    <?php endif; ?>

                <?php else: ?>

                    <!-- Empty State -->

                    <div class="nt-empty">

                        <div class="nt-empty-icon">

                            <i class="fa-regular fa-bell-slash"></i>

                        </div>

                        <h3>

                            <?= $error !== ''
                                ? 'Unable to Load Notifications'
                                : 'No Notifications' ?>

                        </h3>

                        <p>

                            <?php if ($error !== ''): ?>

                                Please refresh the page and try again.

                            <?php elseif ($filter === 'unread'): ?>

                                You're all caught up!
                                You have no unread notifications.

                            <?php elseif ($filter === 'read'): ?>

                                You have no read notifications.

                            <?php else: ?>

                                Your latest complaint updates
                                will appear here.

                            <?php endif; ?>

                        </p>

                        <?php if ($filter !== 'all'): ?>

                            <a href="?filter=all"
                               class="nt-primary-btn">

                                View All Notifications

                            </a>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </div>

            <!-- Information Card -->

            <div class="nt-info-card">

                <div class="nt-info-icon">

                    <i class="fa-solid fa-circle-info"></i>

                </div>

                <div>

                    <h4>Stay Connected</h4>

                    <p>
                        Notifications help you stay informed
                        about complaint assignments, status changes,
                        resolutions and other important activities.
                    </p>

                </div>

            </div>

            <footer class="nt-footer">

                &copy; <?= date('Y') ?> SmartCity Connect.
                All rights reserved.

            </footer>

        </section>

    </main>

</div>

<!-- ========================================
     ROLE BASED COMMON JAVASCRIPT
========================================= -->

<?php if ($ntLayout['js'] !== ''): ?>

    <script src="<?= ntEscape(BASE_URL . $ntLayout['js']) ?>"></script>

<?php endif; ?>

</body>

</html>