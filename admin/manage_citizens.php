<?php

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit-helper.php';

requireRole('admin');


// ========================================
// HELPER FUNCTIONS
// ========================================

function citizenE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function citizenInput($key)
{
    $value = $_GET[$key] ?? '';

    return is_string($value) ? trim($value) : '';
}


// ========================================
// CSRF TOKEN
// ========================================

if (empty($_SESSION['citizen_csrf'])) {

    $_SESSION['citizen_csrf'] =
        bin2hex(random_bytes(32));

}


// ========================================
// SEARCH AND FILTERS
// ========================================

$search = citizenInput('search');

$status = citizenInput('status');

$page = max(1, (int) citizenInput('page'));

$limit = 10;

if (!in_array($status, ['', 'active', 'blocked'], true)) {

    $status = '';

}

function citizenPageUrl($pageNumber)
{
    global $search, $status;

    return BASE_URL . 'admin/manage_citizens.php?' .
        http_build_query([
            'search' => $search,
            'status' => $status,
            'page' => $pageNumber
        ]);
}


// ========================================
// BLOCK / UNBLOCK CITIZEN
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    $citizenId = filter_input(
        INPUT_POST,
        'citizen_id',
        FILTER_VALIDATE_INT
    );

    $action = $_POST['action'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['citizen_csrf'], $token)
    ) {

        $_SESSION['citizen_error'] =
            'Invalid security token.';

    } elseif (
        !$citizenId ||
        $citizenId < 1 ||
        !in_array($action, ['activate', 'deactivate'], true)
    ) {

        $_SESSION['citizen_error'] =
            'Invalid request.';

    } else {

        try {

            $newStatus = $action === 'activate'
                ? 'active'
                : 'blocked';

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE users
                SET status = :status
                WHERE user_id = :id
                AND role = 'citizen'
            ");

            $stmt->execute([
                ':status' => $newStatus,
                ':id' => $citizenId
            ]);

            if ($stmt->rowCount() > 0) {

                $auditAction = $newStatus === 'active'
                    ? 'Unblock Citizen'
                    : 'Block Citizen';

                $auditSaved = createAuditLog(
                    $pdo,
                    $auditAction,
                    'Citizen ID: ' . $citizenId .
                    ' | New Status: ' . $newStatus
                );

                if (!$auditSaved) {

                    throw new RuntimeException(
                        'Unable to record citizen activity.'
                    );

                }

                $pdo->commit();

                $_SESSION['citizen_success'] =
                    $newStatus === 'active'
                    ? 'Citizen account unblocked successfully.'
                    : 'Citizen account blocked successfully.';

            } else {

                $pdo->commit();

                $_SESSION['citizen_success'] =
                    'No changes were made.';

            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {

                $pdo->rollBack();

            }

            error_log($e->getMessage());

            $_SESSION['citizen_error'] =
                'Unable to update citizen account.';

        }

    }

    header('Location: ' . citizenPageUrl($page));

    exit;

}


// ========================================
// DEFAULT VALUES
// ========================================

$citizens = [];

$totalCitizens = 0;

$activeCitizens = 0;

$blockedCitizens = 0;

$totalRecords = 0;

$totalPages = 1;

$offset = 0;

$pageError = '';


// ========================================
// DATABASE QUERIES
// ========================================

try {

    // Citizen statistics

    $stats = $pdo->query("
        SELECT

            COUNT(*) AS total,

            COALESCE(SUM(
                status = 'active'
            ), 0) AS active_count,

            COALESCE(SUM(
                status = 'blocked'
            ), 0) AS blocked_count

        FROM users

        WHERE role = 'citizen'

    ")->fetch(PDO::FETCH_ASSOC);

    $totalCitizens = (int) $stats['total'];

    $activeCitizens = (int) $stats['active_count'];

    $blockedCitizens = (int) $stats['blocked_count'];


    // Build search query

    $where = ["u.role = 'citizen'"];

    $params = [];

    if ($search !== '') {

        $where[] = "(
            u.name LIKE :search_name
            OR u.email LIKE :search_email
            OR u.mobile LIKE :search_mobile
        )";

        $params[':search_name'] = '%' . $search . '%';

        $params[':search_email'] = '%' . $search . '%';

        $params[':search_mobile'] = '%' . $search . '%';

    }

    if ($status !== '') {

        $where[] = "u.status = :status";

        $params[':status'] = $status;

    }

    $whereSql = implode(' AND ', $where);


    // Count matching citizens

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM users u
        WHERE $whereSql
    ");

    $stmt->execute($params);

    $totalRecords = (int) $stmt->fetchColumn();


    // Pagination

    $totalPages = max(
        1,
        (int) ceil($totalRecords / $limit)
    );

    $page = min($page, $totalPages);

    $offset = ($page - 1) * $limit;


    // Fetch citizens with complaint counts

    $sql = "
        SELECT

            u.user_id,
            u.name,
            u.email,
            u.mobile,
            u.status,
            u.created_at,

            (
                SELECT COUNT(*)
                FROM complaints c
                WHERE c.user_id = u.user_id
            ) AS total_complaints,

            (
                SELECT COUNT(*)
                FROM complaints c
                WHERE c.user_id = u.user_id
                AND c.status IN ('resolved', 'closed')
            ) AS resolved_complaints

        FROM users u

        WHERE $whereSql

        ORDER BY u.user_id DESC

        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {

        $stmt->bindValue(
            $key,
            $value,
            PDO::PARAM_STR
        );

    }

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

    $citizens = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log($e->getMessage());

    $pageError = 'Unable to load citizen records.';

}


// ========================================
// FLASH MESSAGES
// ========================================

$successMessage = $_SESSION['citizen_success'] ?? '';

$errorMessage = $_SESSION['citizen_error'] ?? '';

unset(
    $_SESSION['citizen_success'],
    $_SESSION['citizen_error']
);


// ========================================
// STATISTIC CARDS
// ========================================

$statCards = [

    [
        'title' => 'Total Citizens',
        'value' => $totalCitizens,
        'icon' => 'fa-users',
        'color' => 'blue',
        'description' => 'All registered citizens'
    ],

    [
        'title' => 'Active Citizens',
        'value' => $activeCitizens,
        'icon' => 'fa-user-check',
        'color' => 'green',
        'description' => 'Active citizen accounts'
    ],

    [
        'title' => 'Blocked Citizens',
        'value' => $blockedCitizens,
        'icon' => 'fa-user-lock',
        'color' => 'red',
        'description' => 'Restricted citizen accounts'
    ]

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Citizens | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/manage-citizens.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content ac-page">


            <!-- PAGE HEADER -->

            <div class="admin-page-header">

                <div>

                    <div class="ac-breadcrumb">

                        <a href="<?= BASE_URL ?>admin/dashboard.php">
                            Dashboard
                        </a>

                        <i class="fa-solid fa-chevron-right"></i>

                        <span>Manage Citizens</span>

                    </div>

                    <h1>Manage Citizens</h1>

                    <p>
                        Monitor registered citizens and manage
                        their account access.
                    </p>

                </div>

            </div>


            <!-- SUCCESS MESSAGE -->

            <?php if ($successMessage): ?>

                <div class="admin-alert admin-alert-success">

                    <i class="fa-solid fa-circle-check"></i>

                    <div class="admin-alert-content">

                        <?= citizenE($successMessage) ?>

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

            <?php if ($errorMessage || $pageError): ?>

                <div class="admin-alert admin-alert-error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <div class="admin-alert-content">

                        <?= citizenE($errorMessage) ?>

                        <?= citizenE($pageError) ?>

                    </div>

                </div>

            <?php endif; ?>


            <!-- STATISTIC CARDS -->

            <div class="ac-stats">

                <?php foreach ($statCards as $card): ?>

                    <div class="ac-stat-card">

                        <div class="ac-stat-icon <?= citizenE($card['color']) ?>">

                            <i class="fa-solid <?= citizenE($card['icon']) ?>"></i>

                        </div>

                        <div class="ac-stat-info">

                            <p><?= citizenE($card['title']) ?></p>

                            <h2>

                                <?= $pageError
                                    ? '—'
                                    : number_format($card['value']) ?>

                            </h2>

                            <small>

                                <?= citizenE($card['description']) ?>

                            </small>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>


            <!-- SEARCH AND FILTERS -->

            <div class="admin-card ac-filter-card">

                <div class="ac-card-heading">

                    <div class="ac-heading-icon">

                        <i class="fa-solid fa-sliders"></i>

                    </div>

                    <div>

                        <h2>Search & Filters</h2>

                        <p>Find registered citizens easily.</p>

                    </div>

                </div>

                <form method="GET"
                      action="<?= BASE_URL ?>admin/manage_citizens.php">

                    <div class="ac-filter-grid">


                        <!-- SEARCH -->

                        <div class="admin-form-group">

                            <label for="search">

                                Search Citizens

                            </label>

                            <div class="ac-search-input">

                                <i class="fa-solid fa-magnifying-glass"></i>

                                <input
                                    type="search"
                                    name="search"
                                    id="search"
                                    class="admin-form-control"
                                    placeholder="Search name, email or mobile..."
                                    value="<?= citizenE($search) ?>"
                                >

                            </div>

                        </div>


                        <!-- STATUS FILTER -->

                        <div class="admin-form-group">

                            <label for="status">

                                Account Status

                            </label>

                            <select name="status"
                                    id="status"
                                    class="admin-form-control">

                                <option value="">

                                    All Statuses

                                </option>

                                <option value="active"
                                    <?= $status === 'active'
                                        ? 'selected' : '' ?>>

                                    Active

                                </option>

                                <option value="blocked"
                                    <?= $status === 'blocked'
                                        ? 'selected' : '' ?>>

                                    Blocked

                                </option>

                            </select>

                        </div>


                        <!-- FILTER BUTTONS -->

                        <div class="ac-filter-actions">

                            <button type="submit"
                                    class="admin-btn admin-btn-primary">

                                <i class="fa-solid fa-filter"></i>

                                Apply Filters

                            </button>

                            <a href="<?= BASE_URL ?>admin/manage_citizens.php"
                               class="admin-btn admin-btn-outline">

                                <i class="fa-solid fa-rotate-left"></i>

                                Reset

                            </a>

                        </div>

                    </div>

                </form>

            </div>


            <!-- CITIZEN TABLE -->

            <div class="admin-table-card ac-table-card">

                <div class="ac-table-heading">

                    <div>

                        <h2>Registered Citizens</h2>

                        <p>

                            <?= $pageError
                                ? 'Citizen records unavailable.'
                                : number_format($totalRecords)
                                    . ' matching citizen records' ?>

                        </p>

                    </div>

                    <span class="ac-record-count">

                        <i class="fa-solid fa-users"></i>

                        <?= $pageError
                            ? '—'
                            : number_format($totalRecords) ?>

                        Citizens

                    </span>

                </div>


                <?php if ($pageError): ?>

                    <div class="admin-empty-state">

                        <div class="admin-empty-icon">

                            <i class="fa-solid fa-circle-exclamation"></i>

                        </div>

                        <h3>Unable to Load Citizens</h3>

                        <p>Please try refreshing this page.</p>

                    </div>

                <?php elseif (empty($citizens)): ?>

                    <div class="admin-empty-state">

                        <div class="admin-empty-icon">

                            <i class="fa-solid fa-users-slash"></i>

                        </div>

                        <h3>No Citizens Found</h3>

                        <p>

                            Try changing your search or filters.

                        </p>

                        <a href="<?= BASE_URL ?>admin/manage_citizens.php"
                           class="admin-btn admin-btn-primary">

                            Clear Filters

                        </a>

                    </div>

                <?php else: ?>

                    <div class="admin-table-wrapper">

                        <table class="admin-table ac-table">

                            <thead>

                                <tr>

                                    <th>Citizen</th>

                                    <th>Contact Details</th>

                                    <th>Complaints</th>

                                    <th>Joined On</th>

                                    <th>Account Status</th>

                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($citizens as $citizen): ?>

                                    <tr>


                                        <!-- CITIZEN PROFILE -->

                                        <td data-label="Citizen">

                                            <div class="ac-citizen-info">

                                                <div class="ac-avatar">

                                                    <i class="fa-solid fa-user"></i>

                                                </div>

                                                <div>

                                                    <strong>

                                                        <?= citizenE($citizen['name']) ?>

                                                    </strong>

                                                    <small>

                                                        ID: CT-<?= str_pad(
                                                            (string) $citizen['user_id'],
                                                            4,
                                                            '0',
                                                            STR_PAD_LEFT
                                                        ) ?>

                                                    </small>

                                                </div>

                                            </div>

                                        </td>


                                        <!-- CONTACT DETAILS -->

                                        <td data-label="Contact">

                                            <div class="ac-contact">

                                                <span>

                                                    <i class="fa-regular fa-envelope"></i>

                                                    <?= citizenE($citizen['email']) ?>

                                                </span>

                                                <small>

                                                    <i class="fa-solid fa-phone"></i>

                                                    <?= citizenE(
                                                        $citizen['mobile']
                                                        ?: 'Not available'
                                                    ) ?>

                                                </small>

                                            </div>

                                        </td>


                                        <!-- COMPLAINT COUNTS -->

                                        <td data-label="Complaints">

                                            <div class="ac-complaint-count">

                                                <strong>

                                                    <?= number_format(
                                                        (int) $citizen['total_complaints']
                                                    ) ?>

                                                    Total

                                                </strong>

                                                <small>

                                                    <i class="fa-solid fa-circle-check"></i>

                                                    <?= number_format(
                                                        (int) $citizen['resolved_complaints']
                                                    ) ?>

                                                    Resolved

                                                </small>

                                            </div>

                                        </td>


                                        <!-- JOINING DATE -->

                                        <td data-label="Joined On">

                                            <div class="ac-joined-date">

                                                <i class="fa-regular fa-calendar"></i>

                                                <?php

                                                $joined = strtotime(
                                                    $citizen['created_at'] ?? ''
                                                );

                                                echo $joined !== false
                                                    ? date('d M Y', $joined)
                                                    : 'Not available';

                                                ?>

                                            </div>

                                        </td>


                                        <!-- ACCOUNT STATUS -->

                                        <td data-label="Status">

                                            <?php if ($citizen['status'] === 'active'): ?>

                                                <span class="ac-status active">

                                                    <span class="ac-status-dot"></span>

                                                    Active

                                                </span>

                                            <?php else: ?>

                                                <span class="ac-status blocked">

                                                    <span class="ac-status-dot"></span>

                                                    Blocked

                                                </span>

                                            <?php endif; ?>

                                        </td>


                                        <!-- BLOCK / UNBLOCK -->

                                        <td data-label="Action">

                                            <form method="POST"
                                                  action="<?= citizenE(citizenPageUrl($page)) ?>"
                                                  class="ac-action-form"
                                                  data-admin-confirm="<?= $citizen['status'] === 'active'
                                                      ? 'Are you sure you want to block this citizen?'
                                                      : 'Are you sure you want to unblock this citizen?' ?>">

                                                <input type="hidden"
                                                       name="csrf_token"
                                                       value="<?= citizenE($_SESSION['citizen_csrf']) ?>">

                                                <input type="hidden"
                                                       name="citizen_id"
                                                       value="<?= (int) $citizen['user_id'] ?>">

                                                <?php if ($citizen['status'] === 'active'): ?>

                                                    <button type="submit"
                                                            name="action"
                                                            value="deactivate"
                                                            class="ac-action-btn block-btn">

                                                        <i class="fa-solid fa-ban"></i>

                                                        Block

                                                    </button>

                                                <?php else: ?>

                                                    <button type="submit"
                                                            name="action"
                                                            value="activate"
                                                            class="ac-action-btn unblock-btn">

                                                        <i class="fa-solid fa-unlock"></i>

                                                        Unblock

                                                    </button>

                                                <?php endif; ?>

                                            </form>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>


                    <!-- PAGINATION -->

                    <div class="ac-pagination-wrapper">

                        <p>

                            Showing

                            <strong><?= $offset + 1 ?></strong>

                            to

                            <strong>

                                <?= min(
                                    $offset + $limit,
                                    $totalRecords
                                ) ?>

                            </strong>

                            of

                            <strong>

                                <?= number_format($totalRecords) ?>

                            </strong>

                            citizens

                        </p>

                        <?php if ($totalPages > 1): ?>

                            <nav class="admin-pagination"
                                 aria-label="Citizen pages">

                                <?php if ($page > 1): ?>

                                    <a href="<?= citizenE(citizenPageUrl($page - 1)) ?>"
                                       aria-label="Previous page">

                                        <i class="fa-solid fa-chevron-left"></i>

                                    </a>

                                <?php endif; ?>


                                <?php

                                $startPage = max(1, $page - 2);

                                $endPage = min(
                                    $totalPages,
                                    $page + 2
                                );

                                ?>


                                <?php if ($startPage > 1): ?>

                                    <a href="<?= citizenE(citizenPageUrl(1)) ?>">

                                        1

                                    </a>

                                    <?php if ($startPage > 2): ?>

                                        <span>...</span>

                                    <?php endif; ?>

                                <?php endif; ?>


                                <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                    <a href="<?= citizenE(citizenPageUrl($i)) ?>"
                                       class="<?= $page === $i ? 'active' : '' ?>"
                                       <?= $page === $i ? 'aria-current="page"' : '' ?>>

                                        <?= $i ?>

                                    </a>

                                <?php endfor; ?>


                                <?php if ($endPage < $totalPages): ?>

                                    <?php if ($endPage < $totalPages - 1): ?>

                                        <span>...</span>

                                    <?php endif; ?>

                                    <a href="<?= citizenE(citizenPageUrl($totalPages)) ?>">

                                        <?= $totalPages ?>

                                    </a>

                                <?php endif; ?>


                                <?php if ($page < $totalPages): ?>

                                    <a href="<?= citizenE(citizenPageUrl($page + 1)) ?>"
                                       aria-label="Next page">

                                        <i class="fa-solid fa-chevron-right"></i>

                                    </a>

                                <?php endif; ?>

                            </nav>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </div>


            <!-- ACCOUNT MANAGEMENT INFORMATION -->

            <div class="ac-information-card">

                <div class="ac-information-icon">

                    <i class="fa-solid fa-shield-halved"></i>

                </div>

                <div>

                    <h3>Citizen Account Management</h3>

                    <p>

                        Blocking a citizen restricts account access.
                        Existing complaints and complaint history
                        remain stored in the system. Administrators
                        can unblock the account whenever required.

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