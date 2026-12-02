<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');


// ========================================
// HELPER FUNCTIONS
// ========================================

function messageE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function messageInput($source, $key)
{
    $value = $source[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}


// ========================================
// CSRF TOKEN
// ========================================

if (empty($_SESSION['message_csrf'])) {

    $_SESSION['message_csrf'] =
        bin2hex(random_bytes(32));

}

$csrfToken = $_SESSION['message_csrf'];


// ========================================
// SEARCH AND FILTERS
// ========================================

$search = messageInput($_GET, 'search');

$status = messageInput($_GET, 'status');

$dateFilter = messageInput($_GET, 'date');

if (!in_array(
    $status,
    ['', 'new', 'read', 'replied'],
    true
)) {
    $status = '';
}

if (!in_array(
    $dateFilter,
    ['', 'today', 'week', 'month'],
    true
)) {
    $dateFilter = '';
}

$page = max(
    1,
    (int) messageInput($_GET, 'page')
);

$perPage = 10;


// ========================================
// PAGE URL
// ========================================

function messagePageUrl($page = 1, $view = 0)
{
    global $search, $status, $dateFilter;

    $params = [
        'search' => $search,
        'status' => $status,
        'date' => $dateFilter,
        'page' => $page
    ];

    if ($view > 0) {
        $params['view'] = $view;
    }

    return BASE_URL .
        'admin/manage_messages.php?' .
        http_build_query($params);
}


// ========================================
// HANDLE MESSAGE ACTIONS
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    $messageId = filter_var(
        $_POST['message_id'] ?? 0,
        FILTER_VALIDATE_INT
    );

    $action = messageInput($_POST, 'action');

    try {

        if (
            !is_string($token) ||
            !hash_equals($csrfToken, $token)
        ) {

            throw new RuntimeException(
                'Invalid security token.'
            );

        }

        if (
            !$messageId ||
            $messageId < 1 ||
            !in_array(
                $action,
                ['read', 'replied', 'delete'],
                true
            )
        ) {

            throw new RuntimeException(
                'Invalid message request.'
            );

        }


        // Delete message

        if ($action === 'delete') {

            $stmt = $pdo->prepare("
                DELETE FROM contact_messages
                WHERE contact_id = ?
            ");

            $stmt->execute([$messageId]);

            $_SESSION['message_success'] =
                $stmt->rowCount() > 0
                ? 'Message deleted successfully.'
                : 'Message not found.';

        }


        // Update message status

        else {

            $stmt = $pdo->prepare("
                UPDATE contact_messages
                SET status = ?
                WHERE contact_id = ?
            ");

            $stmt->execute([
                $action,
                $messageId
            ]);

            $_SESSION['message_success'] =
                $stmt->rowCount() > 0
                ? 'Message status updated successfully.'
                : 'No changes were made.';

        }

    } catch (PDOException $e) {

        error_log($e->getMessage());

        $_SESSION['message_error'] =
            'Unable to process this request.';

    } catch (RuntimeException $e) {

        $_SESSION['message_error'] =
            $e->getMessage();

    }

    header('Location: ' . messagePageUrl($page));

    exit;

}


// ========================================
// FLASH MESSAGES
// ========================================

$successMessage =
    $_SESSION['message_success'] ?? '';

$errorMessage =
    $_SESSION['message_error'] ?? '';

unset(
    $_SESSION['message_success'],
    $_SESSION['message_error']
);


// ========================================
// DEFAULT VALUES
// ========================================

$messages = [];

$selectedMessage = null;

$totalMessages = 0;

$newMessages = 0;

$readMessages = 0;

$repliedMessages = 0;

$todayMessages = 0;

$weekMessages = 0;

$filteredTotal = 0;

$totalPages = 1;

$pageError = '';


// ========================================
// LOAD DATABASE RECORDS
// ========================================

try {

    // Message statistics

    $stats = $pdo->query("
        SELECT
            COUNT(*) AS total,

            SUM(status = 'new') AS new_count,

            SUM(status = 'read') AS read_count,

            SUM(status = 'replied') AS replied_count,

            SUM(
                DATE(created_at) = CURDATE()
            ) AS today_count,

            SUM(
                created_at >= CURDATE() - INTERVAL 6 DAY
                AND created_at < CURDATE() + INTERVAL 1 DAY
            ) AS week_count

        FROM contact_messages
    ")->fetch(PDO::FETCH_ASSOC);

    $totalMessages = (int) $stats['total'];

    $newMessages = (int) $stats['new_count'];

    $readMessages = (int) $stats['read_count'];

    $repliedMessages = (int) $stats['replied_count'];

    $todayMessages = (int) $stats['today_count'];

    $weekMessages = (int) $stats['week_count'];


    // ========================================
    // BUILD FILTER QUERY
    // ========================================

    $where = " WHERE 1 = 1 ";

    $params = [];

    if ($search !== '') {

        $where .= "
            AND (
                name LIKE ?
                OR email LIKE ?
                OR subject LIKE ?
                OR message LIKE ?
            )
        ";

        $keyword = '%' . $search . '%';

        $params = [
            $keyword,
            $keyword,
            $keyword,
            $keyword
        ];

    }

    if ($status !== '') {

        $where .= " AND status = ? ";

        $params[] = $status;

    }

    if ($dateFilter === 'today') {

        $where .= "
            AND created_at >= CURDATE()
            AND created_at < CURDATE() + INTERVAL 1 DAY
        ";

    } elseif ($dateFilter === 'week') {

        $where .= "
            AND created_at >= CURDATE() - INTERVAL 6 DAY
            AND created_at < CURDATE() + INTERVAL 1 DAY
        ";

    } elseif ($dateFilter === 'month') {

        $where .= "
            AND created_at >= CURDATE() - INTERVAL 29 DAY
            AND created_at < CURDATE() + INTERVAL 1 DAY
        ";

    }


    // ========================================
    // PAGINATION
    // ========================================

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM contact_messages
        $where
    ");

    $stmt->execute($params);

    $filteredTotal = (int) $stmt->fetchColumn();

    $totalPages = max(
        1,
        (int) ceil($filteredTotal / $perPage)
    );

    $page = min($page, $totalPages);

    $offset = ($page - 1) * $perPage;


    // ========================================
    // LOAD MESSAGES
    // ========================================

    $stmt = $pdo->prepare("
        SELECT
            contact_id,
            name,
            email,
            subject,
            message,
            status,
            created_at

        FROM contact_messages

        $where

        ORDER BY created_at DESC, contact_id DESC

        LIMIT ? OFFSET ?
    ");

    $position = 1;

    foreach ($params as $param) {

        $stmt->bindValue(
            $position++,
            $param,
            PDO::PARAM_STR
        );

    }

    $stmt->bindValue(
        $position++,
        $perPage,
        PDO::PARAM_INT
    );

    $stmt->bindValue(
        $position,
        $offset,
        PDO::PARAM_INT
    );

    $stmt->execute();

    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // ========================================
    // VIEW MESSAGE DETAILS
    // ========================================

    $viewId = filter_var(
        $_GET['view'] ?? 0,
        FILTER_VALIDATE_INT
    );

    if ($viewId && $viewId > 0) {

        $stmt = $pdo->prepare("
            SELECT *
            FROM contact_messages
            WHERE contact_id = ?
            LIMIT 1
        ");

        $stmt->execute([$viewId]);

        $selectedMessage =
            $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$selectedMessage) {

            $errorMessage = 'Message not found.';

        }

    }

} catch (PDOException $e) {

    error_log($e->getMessage());

    $pageError = 'Unable to load contact messages.';

}


// ========================================
// STATISTIC CARDS
// ========================================

$statCards = [

    [
        'title' => 'Total Messages',
        'value' => $totalMessages,
        'icon' => 'fa-envelope',
        'color' => 'blue',
        'description' => 'All contact inquiries'
    ],

    [
        'title' => 'New Messages',
        'value' => $newMessages,
        'icon' => 'fa-envelope-open-text',
        'color' => 'orange',
        'description' => 'Awaiting review'
    ],

    [
        'title' => 'Read Messages',
        'value' => $readMessages,
        'icon' => 'fa-eye',
        'color' => 'purple',
        'description' => 'Reviewed messages'
    ],

    [
        'title' => 'Replied Messages',
        'value' => $repliedMessages,
        'icon' => 'fa-reply',
        'color' => 'green',
        'description' => 'Marked as replied'
    ]

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Messages | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/manage-messages.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content mm-page">


            <!-- PAGE HEADER -->

            <div class="admin-page-header">

                <div>

                    <div class="mm-breadcrumb">

                        <a href="<?= BASE_URL ?>admin/dashboard.php">
                            Dashboard
                        </a>

                        <i class="fa-solid fa-chevron-right"></i>

                        <span>Manage Messages</span>

                    </div>

                    <h1>Manage Messages</h1>

                    <p>
                        View and manage inquiries submitted
                        through the website.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>admin/manage_messages.php"
                   class="admin-btn admin-btn-outline">

                    <i class="fa-solid fa-rotate-right"></i>

                    Refresh Messages

                </a>

            </div>


            <!-- ALERT MESSAGES -->

            <?php if ($successMessage): ?>

                <div class="admin-alert success">

                    <i class="fa-solid fa-circle-check"></i>

                    <?= messageE($successMessage) ?>

                </div>

            <?php endif; ?>

            <?php if ($errorMessage || $pageError): ?>

                <div class="admin-alert error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= messageE($errorMessage ?: $pageError) ?>

                </div>

            <?php endif; ?>


            <!-- STATISTICS -->

            <div class="mm-stats">

                <?php foreach ($statCards as $card): ?>

                    <div class="mm-stat-card">

                        <div class="mm-stat-icon <?= messageE($card['color']) ?>">

                            <i class="fa-solid <?= messageE($card['icon']) ?>"></i>

                        </div>

                        <div class="mm-stat-info">

                            <p><?= messageE($card['title']) ?></p>

                            <h2>

                                <?= $pageError
                                    ? '—'
                                    : number_format($card['value']) ?>

                            </h2>

                            <small>

                                <?= messageE($card['description']) ?>

                            </small>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>


            <!-- MESSAGE ACTIVITY -->

            <div class="mm-activity-grid">

                <div class="mm-activity-card">

                    <div class="mm-activity-icon">

                        <i class="fa-regular fa-calendar"></i>

                    </div>

                    <div>

                        <p>Today's Messages</p>

                        <h3>

                            <?= $pageError
                                ? '—'
                                : number_format($todayMessages) ?>

                        </h3>

                    </div>

                    <a href="<?= BASE_URL ?>admin/manage_messages.php?date=today">

                        View
                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </div>

                <div class="mm-activity-card">

                    <div class="mm-activity-icon">

                        <i class="fa-solid fa-chart-simple"></i>

                    </div>

                    <div>

                        <p>Last 7 Days</p>

                        <h3>

                            <?= $pageError
                                ? '—'
                                : number_format($weekMessages) ?>

                        </h3>

                    </div>

                    <a href="<?= BASE_URL ?>admin/manage_messages.php?date=week">

                        View
                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </div>

            </div>


            <!-- VIEW MESSAGE DETAILS -->

            <?php if ($selectedMessage): ?>

                <div class="mm-panel mm-detail-panel"
                     id="messageDetails">

                    <div class="mm-panel-heading">

                        <div class="mm-heading-icon">

                            <i class="fa-solid fa-envelope-open-text"></i>

                        </div>

                        <div>

                            <h2>Message Details</h2>

                            <p>

                                MSG-<?= str_pad(
                                    (string) $selectedMessage['contact_id'],
                                    4,
                                    '0',
                                    STR_PAD_LEFT
                                ) ?>

                            </p>

                        </div>

                        <a href="<?= messageE(messagePageUrl($page)) ?>"
                           class="mm-close-btn"
                           aria-label="Close message">

                            <i class="fa-solid fa-xmark"></i>

                        </a>

                    </div>


                    <!-- SENDER -->

                    <div class="mm-detail-sender">

                        <div class="mm-avatar large">

                            <?= messageE(
                                mb_strtoupper(
                                    mb_substr(
                                        $selectedMessage['name'],
                                        0,
                                        1
                                    )
                                )
                            ) ?>

                        </div>

                        <div class="mm-sender-info">

                            <h3>

                                <?= messageE($selectedMessage['name']) ?>

                            </h3>

                            <p>

                                <?= messageE($selectedMessage['email']) ?>

                            </p>

                        </div>

                        <span class="mm-status <?= messageE($selectedMessage['status']) ?>">

                            <?= messageE(
                                ucfirst($selectedMessage['status'])
                            ) ?>

                        </span>

                    </div>


                    <!-- MESSAGE INFORMATION -->

                    <div class="mm-detail-grid">

                        <div>

                            <span>Subject</span>

                            <strong>

                                <?= messageE($selectedMessage['subject']) ?>

                            </strong>

                        </div>

                        <div>

                            <span>Received On</span>

                            <strong>

                                <?= messageE(
                                    date(
                                        'd M Y, h:i A',
                                        strtotime($selectedMessage['created_at'])
                                    )
                                ) ?>

                            </strong>

                        </div>

                    </div>


                    <!-- FULL MESSAGE -->

                    <div class="mm-message-content">

                        <h3>

                            <i class="fa-regular fa-message"></i>

                            Message

                        </h3>

                        <div class="mm-message-text"><?= messageE($selectedMessage['message']) ?></div>

                    </div>


                    <!-- MESSAGE ACTIONS -->

                    <div class="mm-detail-actions">

                        <?php if ($selectedMessage['status'] === 'new'): ?>

                            <form method="POST"
                                  action="<?= messageE(messagePageUrl($page)) ?>">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= messageE($csrfToken) ?>">

                                <input type="hidden"
                                       name="message_id"
                                       value="<?= (int) $selectedMessage['contact_id'] ?>">

                                <input type="hidden"
                                       name="action"
                                       value="read">

                                <button type="submit"
                                        class="admin-btn admin-btn-outline">

                                    <i class="fa-solid fa-check"></i>

                                    Mark as Read

                                </button>

                            </form>

                        <?php endif; ?>


                        <?php if (
                            filter_var(
                                $selectedMessage['email'],
                                FILTER_VALIDATE_EMAIL
                            )
                        ): ?>

                            <a href="<?= messageE(
                                'mailto:' .
                                $selectedMessage['email'] .
                                '?subject=' .
                                rawurlencode(
                                    'Re: ' . $selectedMessage['subject']
                                )
                            ) ?>"
                               class="admin-btn admin-btn-outline">

                                <i class="fa-solid fa-envelope"></i>

                                Reply via Email

                            </a>

                        <?php endif; ?>


                        <?php if ($selectedMessage['status'] !== 'replied'): ?>

                            <form method="POST"
                                  action="<?= messageE(messagePageUrl($page)) ?>">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= messageE($csrfToken) ?>">

                                <input type="hidden"
                                       name="message_id"
                                       value="<?= (int) $selectedMessage['contact_id'] ?>">

                                <input type="hidden"
                                       name="action"
                                       value="replied">

                                <button type="submit"
                                        class="admin-btn admin-btn-primary">

                                    <i class="fa-solid fa-reply"></i>

                                    Mark as Replied

                                </button>

                            </form>

                        <?php endif; ?>

                    </div>

                    <p class="mm-reply-note">

                        Reply via Email opens your email application.
                        Mark as Replied only after sending your response.

                    </p>

                </div>

            <?php endif; ?>


            <!-- MESSAGES LIST -->

            <div class="mm-panel">

                <div class="mm-panel-heading">

                    <div class="mm-heading-icon">

                        <i class="fa-solid fa-inbox"></i>

                    </div>

                    <div>

                        <h2>Contact Messages</h2>

                        <p>Manage all incoming website inquiries.</p>

                    </div>

                    <span class="mm-record-count">

                        <?= $pageError ? '—' : $filteredTotal ?>

                        Messages

                    </span>

                </div>


                <!-- SEARCH AND FILTERS -->

                <form method="GET"
                      action="<?= BASE_URL ?>admin/manage_messages.php"
                      class="mm-filter-grid">

                    <div class="mm-search">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        <input type="search"
                               name="search"
                               aria-label="Search messages"
                               placeholder="Search name, email, subject..."
                               value="<?= messageE($search) ?>">

                    </div>

                    <select name="status"
                            aria-label="Message status">

                        <option value="">All Statuses</option>

                        <?php foreach (
                            ['new', 'read', 'replied'] as $option
                        ): ?>

                            <option value="<?= $option ?>"
                                <?= $status === $option
                                    ? 'selected'
                                    : '' ?>>

                                <?= ucfirst($option) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                    <select name="date"
                            aria-label="Message date">

                        <option value="">All Dates</option>

                        <option value="today"
                            <?= $dateFilter === 'today'
                                ? 'selected' : '' ?>>

                            Today

                        </option>

                        <option value="week"
                            <?= $dateFilter === 'week'
                                ? 'selected' : '' ?>>

                            Last 7 Days

                        </option>

                        <option value="month"
                            <?= $dateFilter === 'month'
                                ? 'selected' : '' ?>>

                            Last 30 Days

                        </option>

                    </select>

                    <div class="mm-filter-actions">

                        <button type="submit"
                                class="admin-btn admin-btn-primary">

                            <i class="fa-solid fa-filter"></i>

                            Filter

                        </button>

                        <a href="<?= BASE_URL ?>admin/manage_messages.php"
                           class="admin-btn admin-btn-outline">

                            <i class="fa-solid fa-rotate-left"></i>

                            Reset

                        </a>

                    </div>

                </form>


                <!-- EMPTY STATE -->

                <?php if ($pageError || empty($messages)): ?>

                    <div class="mm-empty-state">

                        <div class="mm-empty-icon">

                            <i class="fa-solid fa-inbox"></i>

                        </div>

                        <h3>

                            <?= $pageError
                                ? 'Unable to Load Messages'
                                : 'No Messages Found' ?>

                        </h3>

                        <p>

                            <?= $pageError
                                ? 'Please refresh the page and try again.'
                                : 'There are no messages matching your filters.' ?>

                        </p>

                        <a href="<?= BASE_URL ?>admin/manage_messages.php"
                           class="admin-btn admin-btn-outline">

                            Refresh Messages

                        </a>

                    </div>

                <?php else: ?>


                    <!-- MESSAGE CARDS -->

                    <div class="mm-message-list">

                        <?php foreach ($messages as $message): ?>

                            <?php

                            $id = (int) $message['contact_id'];

                            $initial = mb_strtoupper(
                                mb_substr(
                                    $message['name'],
                                    0,
                                    1
                                )
                            );

                            $preview = mb_strimwidth(
                                $message['message'],
                                0,
                                150,
                                '...'
                            );

                            ?>

                            <article class="mm-message-card <?= $message['status'] === 'new'
                                ? 'unread'
                                : '' ?>">

                                <div class="mm-message-top">

                                    <div class="mm-avatar">

                                        <?= messageE($initial) ?>

                                    </div>

                                    <div class="mm-sender-info">

                                        <h3>

                                            <?= messageE($message['name']) ?>

                                        </h3>

                                        <p>

                                            <?= messageE($message['email']) ?>

                                        </p>

                                    </div>

                                    <span class="mm-status <?= messageE($message['status']) ?>">

                                        <span></span>

                                        <?= messageE(
                                            ucfirst($message['status'])
                                        ) ?>

                                    </span>

                                </div>


                                <div class="mm-message-body">

                                    <h4>

                                        <?= messageE($message['subject']) ?>

                                    </h4>

                                    <p>

                                        <?= messageE($preview) ?>

                                    </p>

                                </div>


                                <div class="mm-message-footer">

                                    <div class="mm-message-date">

                                        <i class="fa-regular fa-clock"></i>

                                        <?= messageE(
                                            date(
                                                'd M Y, h:i A',
                                                strtotime($message['created_at'])
                                            )
                                        ) ?>

                                    </div>

                                    <div class="mm-message-actions">

                                        <a href="<?= messageE(
                                            messagePageUrl($page, $id)
                                        ) ?>#messageDetails"
                                           class="mm-action-btn view-btn">

                                            <i class="fa-solid fa-eye"></i>

                                            View

                                        </a>


                                        <?php if ($message['status'] === 'new'): ?>

                                            <form method="POST"
                                                  action="<?= messageE(messagePageUrl($page)) ?>">

                                                <input type="hidden"
                                                       name="csrf_token"
                                                       value="<?= messageE($csrfToken) ?>">

                                                <input type="hidden"
                                                       name="message_id"
                                                       value="<?= $id ?>">

                                                <input type="hidden"
                                                       name="action"
                                                       value="read">

                                                <button type="submit"
                                                        class="mm-action-btn read-btn">

                                                    <i class="fa-solid fa-check"></i>

                                                    Read

                                                </button>

                                            </form>

                                        <?php endif; ?>


                                        <form method="POST"
                                              action="<?= messageE(messagePageUrl($page)) ?>"
                                              data-admin-confirm="Are you sure you want to permanently delete this message?">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= messageE($csrfToken) ?>">

                                            <input type="hidden"
                                                   name="message_id"
                                                   value="<?= $id ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="delete">

                                            <button type="submit"
                                                    class="mm-action-btn delete-btn">

                                                <i class="fa-solid fa-trash"></i>

                                                Delete

                                            </button>

                                        </form>

                                    </div>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>


                    <!-- PAGINATION -->

                    <div class="mm-pagination">

                        <p>

                            Showing <?= $offset + 1 ?> -

                            <?= min(
                                $offset + $perPage,
                                $filteredTotal
                            ) ?>

                            of <?= $filteredTotal ?> messages

                        </p>

                        <?php if ($totalPages > 1): ?>

                            <nav class="mm-pagination-links"
                                 aria-label="Message pagination">

                                <?php if ($page > 1): ?>

                                    <a href="<?= messageE(messagePageUrl($page - 1)) ?>"
                                       aria-label="Previous page">

                                        <i class="fa-solid fa-chevron-left"></i>

                                    </a>

                                <?php endif; ?>

                                <?php

                                $start = max(1, $page - 2);

                                $end = min(
                                    $totalPages,
                                    $page + 2
                                );

                                for ($i = $start; $i <= $end; $i++):

                                ?>

                                    <a href="<?= messageE(messagePageUrl($i)) ?>"
                                       class="<?= $i === $page ? 'active' : '' ?>"
                                       <?= $i === $page
                                           ? 'aria-current="page"'
                                           : '' ?>>

                                        <?= $i ?>

                                    </a>

                                <?php endfor; ?>

                                <?php if ($page < $totalPages): ?>

                                    <a href="<?= messageE(messagePageUrl($page + 1)) ?>"
                                       aria-label="Next page">

                                        <i class="fa-solid fa-chevron-right"></i>

                                    </a>

                                <?php endif; ?>

                            </nav>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </div>


            <!-- INFORMATION CARD -->

            <div class="mm-information-card">

                <div class="mm-information-icon">

                    <i class="fa-solid fa-circle-info"></i>

                </div>

                <div>

                    <h3>Message Management Guidelines</h3>

                    <p>
                        Review new inquiries regularly and respond
                        to visitors using their provided email address.
                        Mark messages as replied after responding.
                        Deleted messages cannot be recovered.
                    </p>

                </div>

            </div>

        </section>


        <footer class="admin-footer">

            &copy; <?= date('Y') ?> SmartCity Connect.
            All Rights Reserved.

        </footer>

    </main>

</div>

</body>
</html>