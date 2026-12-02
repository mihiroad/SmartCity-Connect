<?php

require_once __DIR__ . '/../includes/auth.php';

requireRole('admin');

// ========================================
// HELPER FUNCTION
// ========================================

function feedbackE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// ========================================
// SEARCH AND FILTERS
// ========================================

$search = $_GET['search'] ?? '';
$search = is_string($search) ? trim($search) : '';

$ratingFilter = $_GET['rating'] ?? '';

if (!in_array(
    $ratingFilter,
    ['', '1', '2', '3', '4', '5'],
    true
)) {
    $ratingFilter = '';
}

$sort = $_GET['sort'] ?? 'latest';

$sortOptions = [
    'latest' => 'f.created_at DESC, f.feedback_id DESC',
    'oldest' => 'f.created_at ASC, f.feedback_id ASC',
    'highest' => 'f.rating DESC, f.created_at DESC',
    'lowest' => 'f.rating ASC, f.created_at DESC'
];

if (!is_string($sort) || !isset($sortOptions[$sort])) {
    $sort = 'latest';
}

// ========================================
// PAGINATION
// ========================================

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = max(1, (int) $page);

$limit = 10;
$offset = 0;
$totalPages = 1;
$filteredTotal = 0;

// ========================================
// DEFAULT VALUES
// ========================================

$feedbackList = [];

$totalFeedback = 0;
$averageRating = 0;
$positiveFeedback = 0;
$negativeFeedback = 0;
$neutralFeedback = 0;

$ratingDistribution = [
    1 => 0,
    2 => 0,
    3 => 0,
    4 => 0,
    5 => 0
];

$pageError = '';

// ========================================
// FETCH FEEDBACK DATA
// ========================================

try {

    // Overall statistics

    $stats = $pdo->query("
        SELECT
            COUNT(*) AS total_feedback,
            AVG(rating) AS average_rating,

            SUM(
                CASE WHEN rating >= 4
                THEN 1 ELSE 0 END
            ) AS positive_feedback,

            SUM(
                CASE WHEN rating <= 2
                THEN 1 ELSE 0 END
            ) AS negative_feedback,

            SUM(
                CASE WHEN rating = 3
                THEN 1 ELSE 0 END
            ) AS neutral_feedback

        FROM feedback
    ")->fetch(PDO::FETCH_ASSOC);

    $totalFeedback = (int) ($stats['total_feedback'] ?? 0);

    $averageRating = round(
        (float) ($stats['average_rating'] ?? 0),
        1
    );

    $positiveFeedback = (int) ($stats['positive_feedback'] ?? 0);
    $negativeFeedback = (int) ($stats['negative_feedback'] ?? 0);
    $neutralFeedback = (int) ($stats['neutral_feedback'] ?? 0);

    // ========================================
    // RATING DISTRIBUTION
    // ========================================

    $stmt = $pdo->query("
        SELECT rating, COUNT(*) AS total
        FROM feedback
        GROUP BY rating
        ORDER BY rating DESC
    ");

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

        $rating = (int) $row['rating'];

        if ($rating >= 1 && $rating <= 5) {
            $ratingDistribution[$rating] = (int) $row['total'];
        }
    }

    // ========================================
    // BUILD SEARCH CONDITIONS
    // ========================================

    $where = " WHERE 1 = 1 ";
    $params = [];

    if ($search !== '') {

        $where .= "
            AND (
                citizen.name LIKE ?
                OR citizen.email LIKE ?
                OR c.title LIKE ?
                OR c.tracking_code LIKE ?
                OR officer.name LIKE ?
                OR f.comment LIKE ?
            )
        ";

        $keyword = '%' . $search . '%';

        $params = array_fill(0, 6, $keyword);
    }

    if ($ratingFilter !== '') {

        $where .= " AND f.rating = ? ";

        $params[] = (int) $ratingFilter;
    }

    // Common table joins

    $joins = "
        FROM feedback f

        LEFT JOIN users citizen
            ON f.user_id = citizen.user_id

        LEFT JOIN complaints c
            ON f.complaint_id = c.complaint_id

        LEFT JOIN users officer
            ON c.assigned_officer_id = officer.user_id

        LEFT JOIN departments d
            ON c.department_id = d.department_id
    ";

    // ========================================
    // COUNT FILTERED RECORDS
    // ========================================

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        $joins
        $where
    ");

    $stmt->execute($params);

    $filteredTotal = (int) $stmt->fetchColumn();

    $totalPages = max(
        1,
        (int) ceil($filteredTotal / $limit)
    );

    $page = min($page, $totalPages);

    $offset = ($page - 1) * $limit;

    $orderBy = $sortOptions[$sort];

    // ========================================
    // FETCH FEEDBACK RECORDS
    // ========================================

    $stmt = $pdo->prepare("
        SELECT
            f.feedback_id,
            f.complaint_id,
            f.rating,
            f.comment,
            f.created_at,

            citizen.name AS citizen_name,
            citizen.email AS citizen_email,

            c.title AS complaint_title,
            c.tracking_code,
            c.status AS complaint_status,

            officer.name AS officer_name,

            d.department_name

        $joins

        $where

        ORDER BY $orderBy

        LIMIT $limit OFFSET $offset
    ");

    $stmt->execute($params);

    $feedbackList = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log(
        'Manage feedback error: ' . $e->getMessage()
    );

    $pageError = 'Unable to load feedback records.';
}

// ========================================
// PAGINATION URL
// ========================================

function feedbackPageUrl($pageNumber)
{
    global $search, $ratingFilter, $sort;

    return BASE_URL . 'admin/manage_feedback.php?' .
        http_build_query([
            'search' => $search,
            'rating' => $ratingFilter,
            'sort' => $sort,
            'page' => $pageNumber
        ]);
}

$positivePercentage = $totalFeedback > 0
    ? round(($positiveFeedback / $totalFeedback) * 100, 1)
    : 0;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Feedback | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/admin.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>admin/assets/css/manage-feedback.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body>

<?php

// ========================================
// SATISFACTION RATE
// ========================================

$mfSatisfaction = $totalFeedback > 0
    ? round(($positiveFeedback / $totalFeedback) * 100, 1)
    : 0;


// ========================================
// STATISTIC CARDS
// ========================================

$mfCards = [

    [
        'title' => 'Total Feedback',
        'value' => $totalFeedback,
        'icon' => 'fa-comments',
        'color' => 'blue',
        'description' => 'All citizen reviews'
    ],

    [
        'title' => 'Average Rating',
        'value' => $totalFeedback > 0
            ? number_format($averageRating, 1) . ' / 5'
            : 'N/A',
        'icon' => 'fa-star',
        'color' => 'yellow',
        'description' => 'Overall service rating'
    ],

    [
        'title' => 'Positive Feedback',
        'value' => $positiveFeedback,
        'icon' => 'fa-thumbs-up',
        'color' => 'green',
        'description' => '4 and 5 star ratings'
    ],

    [
        'title' => 'Satisfaction Rate',
        'value' => $totalFeedback > 0
            ? $mfSatisfaction . '%'
            : 'N/A',
        'icon' => 'fa-face-smile',
        'color' => 'purple',
        'description' => 'Positive feedback percentage'
    ]

];


// ========================================
// PAGINATION URL
// ========================================

$mfPageUrl = function ($pageNumber) use (
    $search,
    $ratingFilter,
    $sort
) {

    return BASE_URL . 'admin/manage_feedback.php?' .
        http_build_query([

            'search' => $search,
            'rating' => $ratingFilter,
            'sort' => $sort,
            'page' => $pageNumber

        ]);

};

?>

<div class="admin-layout">

    <?php include __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include __DIR__ . '/includes/header.php'; ?>

        <section class="dashboard-content mf-page">


            <!-- PAGE HEADER -->

            <div class="admin-page-header">

                <div>

                    <div class="mf-breadcrumb">

                        <a href="<?= BASE_URL ?>admin/dashboard.php">
                            Dashboard
                        </a>

                        <i class="fa-solid fa-chevron-right"></i>

                        <span>Manage Feedback</span>

                    </div>

                    <h1>Manage Feedback</h1>

                    <p>
                        Monitor citizen satisfaction, service ratings
                        and complaint resolution feedback.
                    </p>

                </div>

                <a href="<?= BASE_URL ?>admin/reports.php"
                   class="admin-btn admin-btn-outline">

                    <i class="fa-solid fa-chart-column"></i>

                    View Reports

                </a>

            </div>


            <!-- ERROR MESSAGE -->

            <?php if ($pageError): ?>

                <div class="admin-alert error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= feedbackE($pageError) ?>

                </div>

            <?php else: ?>


                <!-- STATISTIC CARDS -->

                <div class="mf-stats">

                    <?php foreach ($mfCards as $card): ?>

                        <div class="mf-stat-card">

                            <div class="mf-stat-icon <?= feedbackE($card['color']) ?>">

                                <i class="fa-solid <?= feedbackE($card['icon']) ?>"></i>

                            </div>

                            <div class="mf-stat-info">

                                <p><?= feedbackE($card['title']) ?></p>

                                <h2>

                                    <?= is_numeric($card['value'])
                                        ? number_format($card['value'])
                                        : feedbackE($card['value']) ?>

                                </h2>

                                <small>

                                    <?= feedbackE($card['description']) ?>

                                </small>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>


                <!-- FEEDBACK ANALYTICS -->

                <div class="mf-analytics-grid">


                    <!-- RATING DISTRIBUTION -->

                    <div class="mf-panel">

                        <div class="mf-panel-heading">

                            <div class="mf-heading-icon">

                                <i class="fa-solid fa-star-half-stroke"></i>

                            </div>

                            <div>

                                <h2>Rating Distribution</h2>

                                <p>Overall citizen service ratings.</p>

                            </div>

                        </div>

                        <div class="mf-rating-overview">

                            <div class="mf-average-rating">

                                <h2>

                                    <?= $totalFeedback > 0
                                        ? number_format($averageRating, 1)
                                        : 'N/A' ?>

                                </h2>

                                <div class="mf-stars"
                                     aria-label="Average rating <?= feedbackE($averageRating) ?> out of 5">

                                    <?php for ($star = 1; $star <= 5; $star++): ?>

                                        <?php

                                        if ($averageRating >= $star) {

                                            $starClass = 'fa-solid fa-star';

                                        } elseif ($averageRating >= $star - 0.5) {

                                            $starClass = 'fa-solid fa-star-half-stroke';

                                        } else {

                                            $starClass = 'fa-regular fa-star';

                                        }

                                        ?>

                                        <i class="<?= $starClass ?>"
                                           aria-hidden="true"></i>

                                    <?php endfor; ?>

                                </div>

                                <p>

                                    Based on <?= number_format($totalFeedback) ?>
                                    reviews

                                </p>

                            </div>


                            <!-- RATING PROGRESS BARS -->

                            <div class="mf-rating-bars">

                                <?php for ($rating = 5; $rating >= 1; $rating--): ?>

                                    <?php

                                    $ratingCount =
                                        (int) ($ratingDistribution[$rating] ?? 0);

                                    $ratingPercent = $totalFeedback > 0
                                        ? round(
                                            ($ratingCount / $totalFeedback) * 100,
                                            1
                                        )
                                        : 0;

                                    ?>

                                    <div class="mf-rating-row">

                                        <div class="mf-rating-label">

                                            <?= $rating ?>

                                            <i class="fa-solid fa-star"></i>

                                        </div>

                                        <div class="mf-progress-track"
                                             role="progressbar"
                                             aria-label="<?= $rating ?> star ratings"
                                             aria-valuemin="0"
                                             aria-valuemax="100"
                                             aria-valuenow="<?= $ratingPercent ?>">

                                            <div class="mf-progress-fill rating-<?= $rating ?>"
                                                 style="width: <?= $ratingPercent ?>%">

                                            </div>

                                        </div>

                                        <span class="mf-rating-count">

                                            <?= $ratingCount ?>

                                        </span>

                                        <span class="mf-rating-percent">

                                            <?= $ratingPercent ?>%

                                        </span>

                                    </div>

                                <?php endfor; ?>

                            </div>

                        </div>

                    </div>


                    <!-- SATISFACTION CHART -->

                    <div class="mf-panel">

                        <div class="mf-panel-heading">

                            <div class="mf-heading-icon">

                                <i class="fa-solid fa-chart-pie"></i>

                            </div>

                            <div>

                                <h2>Citizen Satisfaction</h2>

                                <p>Feedback sentiment distribution.</p>

                            </div>

                        </div>

                        <div class="mf-chart-container">

                            <canvas id="feedbackChart"
                                    role="img"
                                    aria-label="Positive, neutral and negative feedback">
                            </canvas>

                        </div>

                        <div class="mf-sentiment-summary">

                            <div>

                                <span class="mf-sentiment-dot positive"></span>

                                <p>Positive</p>

                                <strong><?= $positiveFeedback ?></strong>

                            </div>

                            <div>

                                <span class="mf-sentiment-dot neutral"></span>

                                <p>Neutral</p>

                                <strong><?= $neutralFeedback ?></strong>

                            </div>

                            <div>

                                <span class="mf-sentiment-dot negative"></span>

                                <p>Negative</p>

                                <strong><?= $negativeFeedback ?></strong>

                            </div>

                        </div>

                    </div>

                </div>


                <!-- SEARCH AND FILTERS -->

                <div class="mf-panel mf-filter-panel">

                    <div class="mf-panel-heading">

                        <div class="mf-heading-icon">

                            <i class="fa-solid fa-filter"></i>

                        </div>

                        <div>

                            <h2>Search & Filter Feedback</h2>

                            <p>Find specific reviews and complaint ratings.</p>

                        </div>

                    </div>

                    <form method="GET"
                          action="<?= BASE_URL ?>admin/manage_feedback.php"
                          class="mf-filter-grid">

                        <div class="mf-form-group">

                            <label for="feedbackSearch">Search</label>

                            <div class="mf-search">

                                <i class="fa-solid fa-magnifying-glass"></i>

                                <input type="search"
                                       name="search"
                                       id="feedbackSearch"
                                       placeholder="Citizen, complaint or tracking code..."
                                       value="<?= feedbackE($search) ?>">

                            </div>

                        </div>

                        <div class="mf-form-group">

                            <label for="ratingFilter">Rating</label>

                            <select name="rating" id="ratingFilter">

                                <option value="">All Ratings</option>

                                <?php for ($rating = 5; $rating >= 1; $rating--): ?>

                                    <option value="<?= $rating ?>"

                                        <?= (string) $ratingFilter === (string) $rating
                                            ? 'selected'
                                            : '' ?>>

                                        <?= $rating ?> Star<?= $rating > 1 ? 's' : '' ?>

                                    </option>

                                <?php endfor; ?>

                            </select>

                        </div>

                        <div class="mf-form-group">

                            <label for="feedbackSort">Sort By</label>

                            <select name="sort" id="feedbackSort">

                                <option value="latest"
                                    <?= $sort === 'latest' ? 'selected' : '' ?>>

                                    Latest First

                                </option>

                                <option value="oldest"
                                    <?= $sort === 'oldest' ? 'selected' : '' ?>>

                                    Oldest First

                                </option>

                                <option value="highest"
                                    <?= $sort === 'highest' ? 'selected' : '' ?>>

                                    Highest Rating

                                </option>

                                <option value="lowest"
                                    <?= $sort === 'lowest' ? 'selected' : '' ?>>

                                    Lowest Rating

                                </option>

                            </select>

                        </div>

                        <div class="mf-filter-actions">

                            <button type="submit"
                                    class="admin-btn admin-btn-primary">

                                <i class="fa-solid fa-filter"></i>

                                Filter

                            </button>

                            <a href="<?= BASE_URL ?>admin/manage_feedback.php"
                               class="admin-btn admin-btn-outline">

                                <i class="fa-solid fa-rotate-left"></i>

                                Reset

                            </a>

                        </div>

                    </form>

                </div>


                <!-- FEEDBACK LIST -->

                <div class="mf-panel">

                    <div class="mf-panel-heading">

                        <div class="mf-heading-icon">

                            <i class="fa-solid fa-comments"></i>

                        </div>

                        <div>

                            <h2>Citizen Feedback</h2>

                            <p>Reviews submitted after complaint resolution.</p>

                        </div>

                        <span class="mf-record-count">

                            <?= number_format($filteredTotal) ?> Reviews

                        </span>

                    </div>


                    <?php if (empty($feedbackList)): ?>

                        <div class="mf-empty-state">

                            <div class="mf-empty-icon">

                                <i class="fa-regular fa-comment-dots"></i>

                            </div>

                            <h3>No Feedback Found</h3>

                            <p>

                                No feedback matches the selected filters.

                            </p>

                            <a href="<?= BASE_URL ?>admin/manage_feedback.php"
                               class="admin-btn admin-btn-outline">

                                Reset Filters

                            </a>

                        </div>

                    <?php else: ?>

                        <div class="mf-feedback-list">

                            <?php foreach ($feedbackList as $feedback): ?>

                                <?php

                                $rating = (int) $feedback['rating'];

                                $citizenName =
                                    $feedback['citizen_name'] ?? 'Unknown Citizen';

                                if ($rating >= 4) {

                                    $sentiment = 'Positive';
                                    $sentimentClass = 'positive';

                                } elseif ($rating === 3) {

                                    $sentiment = 'Neutral';
                                    $sentimentClass = 'neutral';

                                } else {

                                    $sentiment = 'Negative';
                                    $sentimentClass = 'negative';

                                }

                                ?>

                                <article class="mf-feedback-card">


                                    <!-- CITIZEN INFORMATION -->

                                    <div class="mf-feedback-header">

                                        <div class="mf-citizen-info">

                                            <div class="mf-avatar">

                                                <i class="fa-solid fa-user"></i>

                                            </div>

                                            <div>

                                                <h3>

                                                    <?= feedbackE($citizenName) ?>

                                                </h3>

                                                <p>

                                                    <?= feedbackE(
                                                        $feedback['citizen_email']
                                                        ?? 'Email unavailable'
                                                    ) ?>

                                                </p>

                                                <small>

                                                    Feedback #<?= (int) $feedback['feedback_id'] ?>

                                                </small>

                                            </div>

                                        </div>

                                        <div class="mf-feedback-rating">

                                            <div class="mf-stars"
                                                 aria-label="<?= $rating ?> out of 5 stars">

                                                <?php for ($star = 1; $star <= 5; $star++): ?>

                                                    <i class="<?= $star <= $rating
                                                        ? 'fa-solid'
                                                        : 'fa-regular' ?> fa-star"
                                                       aria-hidden="true"></i>

                                                <?php endfor; ?>

                                                <strong><?= $rating ?>/5</strong>

                                            </div>

                                            <span class="mf-sentiment <?= $sentimentClass ?>">

                                                <?= $sentiment ?>

                                            </span>

                                        </div>

                                    </div>


                                    <!-- COMPLAINT INFORMATION -->

                                    <div class="mf-complaint-box">

                                        <div class="mf-complaint-title">

                                            <span>Complaint</span>

                                            <h4>

                                                <?= feedbackE(
                                                    $feedback['complaint_title']
                                                    ?? 'Complaint unavailable'
                                                ) ?>

                                            </h4>

                                            <strong>

                                                <?= feedbackE(
                                                    $feedback['tracking_code']
                                                    ?? 'N/A'
                                                ) ?>

                                            </strong>

                                        </div>

                                        <?php if (!empty($feedback['complaint_status'])): ?>

                                            <span class="admin-status <?= feedbackE($feedback['complaint_status']) ?>">

                                                <?= feedbackE(
                                                    ucwords(
                                                        str_replace(
                                                            '_',
                                                            ' ',
                                                            $feedback['complaint_status']
                                                        )
                                                    )
                                                ) ?>

                                            </span>

                                        <?php endif; ?>

                                    </div>


                                    <!-- COMMENT -->

                                    <div class="mf-comment">

                                        <i class="fa-solid fa-quote-left"></i>

                                        <p>

                                            <?php if (trim((string) ($feedback['comment'] ?? '')) !== ''): ?>

                                                <?= nl2br(
                                                    feedbackE($feedback['comment'])
                                                ) ?>

                                            <?php else: ?>

                                                <em>No written comment provided.</em>

                                            <?php endif; ?>

                                        </p>

                                    </div>


                                    <!-- OFFICER AND DEPARTMENT -->

                                    <div class="mf-feedback-details">

                                        <div>

                                            <i class="fa-solid fa-user-tie"></i>

                                            <div>

                                                <span>Current Assigned Officer</span>

                                                <strong>

                                                    <?= feedbackE(
                                                        $feedback['officer_name']
                                                        ?? 'Unassigned'
                                                    ) ?>

                                                </strong>

                                            </div>

                                        </div>

                                        <div>

                                            <i class="fa-solid fa-building"></i>

                                            <div>

                                                <span>Current Department</span>

                                                <strong>

                                                    <?= feedbackE(
                                                        $feedback['department_name']
                                                        ?? 'Unassigned'
                                                    ) ?>

                                                </strong>

                                            </div>

                                        </div>

                                    </div>


                                    <!-- CARD FOOTER -->

                                    <div class="mf-feedback-footer">

                                        <span class="mf-feedback-date">

                                            <i class="fa-regular fa-calendar"></i>

                                            <?= feedbackE(
                                                date(
                                                    'd M Y, h:i A',
                                                    strtotime($feedback['created_at'])
                                                )
                                            ) ?>

                                        </span>

                                        <?php if (!empty($feedback['tracking_code'])): ?>

                                            <a href="<?= BASE_URL ?>admin/view_complaint.php?id=<?= (int) $feedback['complaint_id'] ?>"
                                               class="mf-view-btn">

                                                <i class="fa-solid fa-eye"></i>

                                                View Complaint

                                            </a>

                                        <?php endif; ?>

                                    </div>

                                </article>

                            <?php endforeach; ?>

                        </div>


                        <!-- PAGINATION -->

                        <div class="mf-pagination-wrapper">

                            <p>

                                Showing <?= $offset + 1 ?>

                                to

                                <?= min($offset + $limit, $filteredTotal) ?>

                                of

                                <?= $filteredTotal ?> reviews

                            </p>

                            <?php if ($totalPages > 1): ?>

                                <nav class="mf-pagination"
                                     aria-label="Feedback pages">

                                    <?php if ($page > 1): ?>

                                        <a href="<?= feedbackE($mfPageUrl($page - 1)) ?>"
                                           aria-label="Previous page">

                                            <i class="fa-solid fa-chevron-left"></i>

                                        </a>

                                    <?php endif; ?>

                                    <?php

                                    $mfVisiblePages = array_unique(
                                        array_merge(
                                            [1],
                                            range(
                                                max(1, $page - 2),
                                                min($totalPages, $page + 2)
                                            ),
                                            [$totalPages]
                                        )
                                    );

                                    sort($mfVisiblePages);

                                    $mfPreviousPage = 0;

                                    ?>

                                    <?php foreach ($mfVisiblePages as $pageNumber): ?>

                                        <?php if ($pageNumber - $mfPreviousPage > 1): ?>

                                            <span class="mf-page-gap">...</span>

                                        <?php endif; ?>

                                        <a href="<?= feedbackE($mfPageUrl($pageNumber)) ?>"
                                           class="<?= $pageNumber === $page ? 'active' : '' ?>"
                                           <?= $pageNumber === $page
                                               ? 'aria-current="page"'
                                               : '' ?>>

                                            <?= $pageNumber ?>

                                        </a>

                                        <?php $mfPreviousPage = $pageNumber; ?>

                                    <?php endforeach; ?>

                                    <?php if ($page < $totalPages): ?>

                                        <a href="<?= feedbackE($mfPageUrl($page + 1)) ?>"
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

                <div class="mf-information-card">

                    <div class="mf-information-icon">

                        <i class="fa-solid fa-circle-info"></i>

                    </div>

                    <div>

                        <h3>About Citizen Feedback</h3>

                        <p>
                            Feedback helps administrators evaluate municipal
                            service quality. Ratings of 4–5 stars are positive,
                            3 stars are neutral, and 1–2 stars are negative.
                            Overall statistics include all submitted reviews,
                            regardless of the selected search filters.
                            Feedback is available for monitoring purposes
                            and cannot be modified from this page.
                        </p>

                    </div>

                </div>

            <?php endif; ?>

        </section>

        <footer class="admin-footer">

            &copy; <?= date('Y') ?> SmartCity Connect.
            All Rights Reserved.

        </footer>

    </main>

</div>


<!-- CHART DATA -->

<script type="application/json" id="feedbackChartData">

<?= json_encode([
    (int) $positiveFeedback,
    (int) $neutralFeedback,
    (int) $negativeFeedback
]) ?>

</script>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.min.js"></script>

<script src="<?= BASE_URL ?>admin/assets/js/manage-feedback.js"></script>

</body>
</html>