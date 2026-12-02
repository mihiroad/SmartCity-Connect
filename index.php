<?php

require_once __DIR__ . '/config/config.php';

// ========================================
// HELPER FUNCTION
// ========================================

function homeE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// ========================================
// ROLE BASED NAVIGATION
// ========================================

$homeRole = $_SESSION['role'] ?? '';

$homeDashboards = [
    'citizen' => 'citizen/dashboard.php',
    'officer' => 'officer/dashboard.php',
    'admin'   => 'admin/dashboard.php'
];

$homeLoggedIn =
    !empty($_SESSION['user_id']) &&
    isset($homeDashboards[$homeRole]);

$homeIsCitizen =
    $homeLoggedIn &&
    $homeRole === 'citizen';

$homeDashboardUrl = $homeLoggedIn
    ? BASE_URL . $homeDashboards[$homeRole]
    : BASE_URL . 'login.php';

$homeReportUrl = $homeIsCitizen
    ? BASE_URL . 'citizen/report-complaint.php'
    : BASE_URL . 'login.php';

$homeTrackUrl = $homeIsCitizen
    ? BASE_URL . 'citizen/track-complaint.php'
    : BASE_URL . 'login.php';

// ========================================
// PLATFORM STATISTICS
// ========================================

$totalComplaints = 0;
$resolvedComplaints = 0;
$totalCitizens = 0;
$totalDepartments = 0;

$statsAvailable = false;

try {

    $statsStmt = $pdo->query("
        SELECT
            COUNT(*) AS total_count,

            COALESCE(
                SUM(
                    CASE
                        WHEN status IN ('resolved', 'closed')
                        THEN 1
                        ELSE 0
                    END
                ),
                0
            ) AS resolved_count

        FROM complaints
    ");

    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

    $totalComplaints = (int) $stats['total_count'];

    $resolvedComplaints = (int) $stats['resolved_count'];

    $totalCitizens = (int) $pdo->query("
        SELECT COUNT(*)
        FROM users
        WHERE role = 'citizen'
          AND status = 'active'
    ")->fetchColumn();

    $totalDepartments = (int) $pdo->query("
        SELECT COUNT(*)
        FROM departments
        WHERE status = 'active'
    ")->fetchColumn();

    $statsAvailable = true;

} catch (PDOException $e) {

    error_log(
        'Homepage Statistics: ' . $e->getMessage()
    );
}

// ========================================
// STATISTICS CARDS
// ========================================

$homeStats = [

    [
        'icon' => 'fa-clipboard-list',
        'value' => $totalComplaints,
        'label' => 'Complaints Reported',
        'color' => 'green'
    ],

    [
        'icon' => 'fa-circle-check',
        'value' => $resolvedComplaints,
        'label' => 'Complaints Resolved',
        'color' => 'blue'
    ],

    [
        'icon' => 'fa-users',
        'value' => $totalCitizens,
        'label' => 'Active Citizens',
        'color' => 'orange'
    ],

    [
        'icon' => 'fa-building-columns',
        'value' => $totalDepartments,
        'label' => 'Active Departments',
        'color' => 'purple'
    ]

];

// ========================================
// SERVICE INFORMATION
// ========================================

$homeServices = [

    [
        'icon' => 'fa-road',
        'title' => 'Road & Infrastructure',
        'description' =>
            'Report potholes, damaged roads, broken footpaths and infrastructure problems.',
        'color' => 'green'
    ],

    [
        'icon' => 'fa-trash-can',
        'title' => 'Waste Management',
        'description' =>
            'Report uncollected garbage, illegal dumping and public sanitation issues.',
        'color' => 'orange'
    ],

    [
        'icon' => 'fa-lightbulb',
        'title' => 'Street Lighting',
        'description' =>
            'Report damaged street lights and lighting problems in public areas.',
        'color' => 'purple'
    ],

    [
        'icon' => 'fa-droplet',
        'title' => 'Water Supply',
        'description' =>
            'Report water leakage, supply interruptions and water-related problems.',
        'color' => 'blue'
    ],

    [
        'icon' => 'fa-water',
        'title' => 'Drainage & Sewage',
        'description' =>
            'Report blocked drains, overflowing sewage and waterlogging issues.',
        'color' => 'green'
    ],

    [
        'icon' => 'fa-tree',
        'title' => 'Public Spaces',
        'description' =>
            'Report maintenance problems in public parks, gardens and community spaces.',
        'color' => 'orange'
    ]

];

// ========================================
// HOW IT WORKS
// ========================================

$homeSteps = [

    [
        'icon' => 'fa-user-plus',
        'title' => 'Create Account',
        'description' =>
            'Register as a citizen and access your personal dashboard.'
    ],

    [
        'icon' => 'fa-file-circle-plus',
        'title' => 'Report a Problem',
        'description' =>
            'Submit complaint details, location address and photo evidence.'
    ],

    [
        'icon' => 'fa-magnifying-glass',
        'title' => 'Track Progress',
        'description' =>
            'Use your tracking ID to follow complaint status and updates.'
    ],

    [
        'icon' => 'fa-circle-check',
        'title' => 'Get Resolution',
        'description' =>
            'Receive updates when the assigned officer takes action.'
    ]

];

// ========================================
// FREQUENTLY ASKED QUESTIONS
// ========================================

$homeFaqs = [

    [
        'question' => 'What is SmartCity Connect?',
        'answer' =>
            'SmartCity Connect is a digital platform that allows citizens to report civic problems and communicate with city authorities through a complaint management system.'
    ],

    [
        'question' => 'How can I report a problem?',
        'answer' =>
            'Create a citizen account, log in to your dashboard, select Report Problem and submit the required complaint details.'
    ],

    [
        'question' => 'Can I track my complaint status?',
        'answer' =>
            'Yes. Every submitted complaint receives a unique tracking ID. You can use the Track Complaint page in your citizen dashboard to view its progress.'
    ],

    [
        'question' => 'Can I upload photographs of the problem?',
        'answer' =>
            'Yes. Citizens can upload supported image files as evidence while submitting a complaint.'
    ],

    [
        'question' => 'How will I know when my complaint is resolved?',
        'answer' =>
            'You will receive notifications when your complaint status is updated. You can also check the complaint history from your dashboard.'
    ],

    [
        'question' => 'Can I provide feedback after resolution?',
        'answer' =>
            'Yes. Citizens can submit feedback and ratings for resolved complaints. They can also request reopening when the reported problem has not been properly resolved.'
    ]

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="description"
          content="SmartCity Connect is a citizen problem reporting platform for reporting civic issues, tracking complaints and building better communities.">

    <title>
        SmartCity Connect | Smarter Cities, Better Living
    </title>

    <!-- Common CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-layout.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-navbar.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-footer.css">

    <!-- Homepage CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/index.css">

    <!-- Font Awesome -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body class="sc-public">

<?php include __DIR__ . '/config/navbar.php'; ?>

<main class="home-page">

    <!-- ========================================
         HERO SECTION
    ========================================= -->

    <section class="home-hero">

        <div class="sc-container home-hero-grid">

            <div class="home-hero-content">

                <span class="home-hero-label">

                    <span class="home-live-dot"></span>

                    YOUR CITY. YOUR VOICE.

                </span>

                <h1>

                    Together, Let's Build a

                    <span>Better City.</span>

                </h1>

                <p class="home-hero-description">

                    Empowering citizens to report civic problems,
                    track complaints and work together with city
                    authorities for a cleaner, safer and smarter
                    community.

                </p>

                <div class="sc-button-group home-hero-buttons">

                    <?php if ($homeLoggedIn && !$homeIsCitizen): ?>

                        <a href="<?= homeE($homeDashboardUrl) ?>"
                           class="sc-btn sc-btn-primary sc-btn-lg">

                            <i class="fa-solid fa-table-columns"></i>

                            Go to Dashboard

                        </a>

                        <a href="<?= BASE_URL ?>services.php"
                           class="sc-btn sc-btn-outline sc-btn-lg">

                            Explore Services

                        </a>

                    <?php else: ?>

                        <a href="<?= homeE($homeReportUrl) ?>"
                           class="sc-btn sc-btn-primary sc-btn-lg">

                            <i class="fa-solid fa-file-circle-plus"></i>

                            Report a Problem

                            <i class="fa-solid fa-arrow-right"></i>

                        </a>

                        <a href="<?= homeE($homeTrackUrl) ?>"
                           class="sc-btn sc-btn-outline sc-btn-lg">

                            <i class="fa-solid fa-magnifying-glass"></i>

                            Track Complaint

                        </a>

                    <?php endif; ?>

                </div>

                <div class="home-hero-benefits">

                    <span>

                        <i class="fa-solid fa-circle-check"></i>

                        Easy Reporting

                    </span>

                    <span>

                        <i class="fa-solid fa-circle-check"></i>

                        Transparent Tracking

                    </span>

                    <span>

                        <i class="fa-solid fa-circle-check"></i>

                        Citizen First

                    </span>

                </div>

            </div>

            <!-- Hero Illustration -->

            <div class="home-hero-visual">

                <div class="home-image-wrapper">

                    <img
                        src="<?= BASE_URL ?>assets/images/smart-city.svg"
                        alt="Illustration of a sustainable modern city"
                        width="640"
                        height="480">

                </div>

                <div class="home-floating-card home-floating-top">

                    <div class="home-floating-icon blue">

                        <i class="fa-solid fa-clipboard-check"></i>

                    </div>

                    <div>

                        <strong>Smart Reporting</strong>

                        <small>Simple & Transparent</small>

                    </div>

                </div>

                <div class="home-floating-card home-floating-bottom">

                    <div class="home-floating-icon green">

                        <i class="fa-solid fa-leaf"></i>

                    </div>

                    <div>

                        <strong>Better Communities</strong>

                        <small>Working Together for Change</small>

                    </div>

                </div>

            </div>

        </div>

    </section>

    <!-- ========================================
         PLATFORM STATISTICS
    ========================================= -->

    <section class="home-statistics">

        <div class="sc-container">

            <div class="home-stats-grid">

                <?php foreach ($homeStats as $stat): ?>

                    <div class="home-stat-card">

                        <div class="home-stat-icon <?= homeE($stat['color']) ?>">

                            <i class="fa-solid <?= homeE($stat['icon']) ?>"></i>

                        </div>

                        <div>

                            <?php if ($statsAvailable): ?>

                                <h2 data-sc-counter="<?= $stat['value'] ?>">

                                    <?= number_format($stat['value']) ?>

                                </h2>

                            <?php else: ?>

                                <h2>—</h2>

                            <?php endif; ?>

                            <p><?= homeE($stat['label']) ?></p>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

            <?php if (!$statsAvailable): ?>

                <p class="home-stats-unavailable">

                    Platform statistics are temporarily unavailable.

                </p>

            <?php endif; ?>

        </div>

    </section>

    <!-- ========================================
         OUR SERVICES
    ========================================= -->

    <section class="sc-section home-services">

        <div class="sc-container">

            <div class="sc-section-heading"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-layer-group"></i>

                    OUR SERVICES

                </span>

                <h2>

                    Making Our City <span>Better</span>

                </h2>

                <p>

                    Report everyday civic problems and help
                    city authorities improve public services
                    and infrastructure.

                </p>

            </div>

            <div class="sc-grid sc-grid-3">

                <?php foreach ($homeServices as $service): ?>

                    <article class="sc-card sc-card-hover home-service-card"
                             data-sc-reveal>

                        <div class="home-service-icon <?= homeE($service['color']) ?>">

                            <i class="fa-solid <?= homeE($service['icon']) ?>"></i>

                        </div>

                        <h3><?= homeE($service['title']) ?></h3>

                        <p><?= homeE($service['description']) ?></p>

                        <a href="<?= BASE_URL ?>services.php"
                           class="sc-card-link">

                            Learn More

                            <i class="fa-solid fa-arrow-right"></i>

                        </a>

                    </article>

                <?php endforeach; ?>

            </div>

            <div class="home-section-action">

                <a href="<?= BASE_URL ?>services.php"
                   class="sc-btn sc-btn-outline">

                    Explore All Services

                    <i class="fa-solid fa-arrow-right"></i>

                </a>

            </div>

        </div>

    </section>

    <!-- ========================================
         HOW IT WORKS
    ========================================= -->

    <section class="sc-section home-process"
             id="how-it-works">

        <div class="sc-container">

            <div class="sc-section-heading"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-list-check"></i>

                    SIMPLE PROCESS

                </span>

                <h2>

                    How It <span>Works</span>

                </h2>

                <p>

                    From reporting a problem to receiving
                    a resolution, everything is organized
                    in four simple steps.

                </p>

            </div>

            <div class="sc-grid sc-grid-4 home-process-grid">

                <?php foreach ($homeSteps as $index => $step): ?>

                    <article class="home-process-card"
                             data-sc-reveal>

                        <div class="home-process-icon">

                            <i class="fa-solid <?= homeE($step['icon']) ?>"></i>

                            <span>

                                <?= str_pad(
                                    (string) ($index + 1),
                                    2,
                                    '0',
                                    STR_PAD_LEFT
                                ) ?>

                            </span>

                        </div>

                        <h3><?= homeE($step['title']) ?></h3>

                        <p><?= homeE($step['description']) ?></p>

                    </article>

                <?php endforeach; ?>

            </div>

            <div class="home-section-action">

                <a href="<?= $homeLoggedIn
                    ? homeE($homeDashboardUrl)
                    : BASE_URL . 'register.php' ?>"
                   class="sc-btn sc-btn-primary">

                    <?= $homeLoggedIn
                        ? 'Open Dashboard'
                        : 'Get Started Today' ?>

                    <i class="fa-solid fa-arrow-right"></i>

                </a>

            </div>

        </div>

    </section>

    <!-- ========================================
         WHY SMARTCITY CONNECT
    ========================================= -->

    <section class="sc-section home-features">

        <div class="sc-container home-feature-grid">

            <div class="home-feature-visual"
                 data-sc-reveal>

                <div class="home-feature-panel">

                    <div class="home-feature-panel-header">

                        <div class="home-panel-logo">

                            <i class="fa-solid fa-city"></i>

                        </div>

                        <div>

                            <h3>SmartCity Connect</h3>

                            <p>Complaint Management</p>

                        </div>

                    </div>

                    <div class="home-demo-label">

                        ILLUSTRATIVE COMPLAINT WORKFLOW

                    </div>

                    <div class="home-demo-item">

                        <div class="home-demo-icon orange">

                            <i class="fa-solid fa-road"></i>

                        </div>

                        <div>

                            <strong>Road Maintenance</strong>

                            <small>Infrastructure</small>

                        </div>

                        <span class="home-demo-status pending">

                            Pending

                        </span>

                    </div>

                    <div class="home-demo-item">

                        <div class="home-demo-icon blue">

                            <i class="fa-solid fa-lightbulb"></i>

                        </div>

                        <div>

                            <strong>Street Light Repair</strong>

                            <small>Public Lighting</small>

                        </div>

                        <span class="home-demo-status progress">

                            In Progress

                        </span>

                    </div>

                    <div class="home-demo-item">

                        <div class="home-demo-icon green">

                            <i class="fa-solid fa-trash-can"></i>

                        </div>

                        <div>

                            <strong>Garbage Collection</strong>

                            <small>Waste Management</small>

                        </div>

                        <span class="home-demo-status resolved">

                            Resolved

                        </span>

                    </div>

                    <div class="home-panel-footer">

                        <i class="fa-solid fa-circle-check"></i>

                        Stay informed at every step.

                    </div>

                </div>

            </div>

            <div class="home-feature-content"
                 data-sc-reveal>

                <span class="sc-section-label">

                    WHY CHOOSE US

                </span>

                <h2>

                    A Smarter Way to

                    <span>Improve Your City.</span>

                </h2>

                <p>

                    SmartCity Connect bridges the gap between
                    citizens and city authorities through an
                    organized digital complaint management platform.

                </p>

                <div class="home-feature-list">

                    <div class="home-feature-item">

                        <div class="home-feature-icon">

                            <i class="fa-solid fa-clock-rotate-left"></i>

                        </div>

                        <div>

                            <h3>Transparent Complaint Tracking</h3>

                            <p>

                                View complaint progress and
                                status history in one place.

                            </p>

                        </div>

                    </div>

                    <div class="home-feature-item">

                        <div class="home-feature-icon">

                            <i class="fa-solid fa-bell"></i>

                        </div>

                        <div>

                            <h3>Instant Status Notifications</h3>

                            <p>

                                Receive in-platform updates
                                when complaint status changes.

                            </p>

                        </div>

                    </div>

                    <div class="home-feature-item">

                        <div class="home-feature-icon">

                            <i class="fa-solid fa-users-gear"></i>

                        </div>

                        <div>

                            <h3>Organized Complaint Assignment</h3>

                            <p>

                                Complaints are managed by
                                departments and assigned officers.

                            </p>

                        </div>

                    </div>

                    <div class="home-feature-item">

                        <div class="home-feature-icon">

                            <i class="fa-solid fa-star"></i>

                        </div>

                        <div>

                            <h3>Citizen Feedback</h3>

                            <p>

                                Share your experience after
                                complaint resolution.

                            </p>

                        </div>

                    </div>

                </div>

                <a href="<?= BASE_URL ?>about.php"
                   class="sc-btn sc-btn-primary">

                    Learn More About Us

                    <i class="fa-solid fa-arrow-right"></i>

                </a>

            </div>

        </div>

    </section>

    <!-- ========================================
         PLATFORM USERS
    ========================================= -->

    <section class="sc-section home-roles">

        <div class="sc-container">

            <div class="sc-section-heading"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-users"></i>

                    CONNECTED COMMUNITY

                </span>

                <h2>

                    One Platform, <span>Three Roles.</span>

                </h2>

                <p>

                    Citizens, officers and administrators
                    work together to manage civic issues.

                </p>

            </div>

            <div class="sc-grid sc-grid-3">

                <!-- Citizen -->

                <article class="sc-card home-role-card"
                         data-sc-reveal>

                    <div class="home-role-icon green">

                        <i class="fa-solid fa-users"></i>

                    </div>

                    <h3>Citizens</h3>

                    <p>

                        Participate in improving your city
                        by reporting local problems.

                    </p>

                    <ul class="sc-feature-list">

                        <li>

                            <i class="fa-solid fa-circle-check"></i>

                            Submit complaints

                        </li>

                        <li>

                            <i class="fa-solid fa-circle-check"></i>

                            Upload photo evidence

                        </li>

                        <li>

                            <i class="fa-solid fa-circle-check"></i>

                            Track complaint progress

                        </li>

                        <li>

                            <i class="fa-solid fa-circle-check"></i>

                            Submit feedback

                        </li>

                    </ul>

                </article>

                <!-- Officer -->

                <article class="sc-card home-role-card"
                         data-sc-reveal>

                    <div class="home-role-icon blue">

                        <i class="fa-solid fa-user-gear"></i>

                    </div>

                    <h3>City Officers</h3>

                    <p>

                        Manage assigned complaints and
                        work towards resolving civic issues.

                    </p>

                    <ul class="sc-feature-list">

                        <li>

                            <i class="fa-solid fa-circle-check"></i>

                            View assigned complaints

                        </li>

                        <li>

                            <i class="fa-solid fa-circle-check"></i>

                            Review complaint evidence

                        </li>

                        <li>

                            <i class="fa-solid fa-circle-check"></i>

                            Update complaint status

                        </li>

                        <li>

                            <i class="fa-solid fa-circle-check"></i>

                            Provide resolution remarks

                        </li>

                    </ul>

                </article>

                <!-- Admin -->

                <article class="sc-card home-role-card"
                         data-sc-reveal>

                    <div class="home-role-icon purple">

                        <i class="fa-solid fa-user-shield"></i>

                    </div>

                    <h3>Administrators</h3>

                    <p>

                        Monitor the platform and manage
                        overall complaint operations.

                    </p>

                    <ul class="sc-feature-list">

                        <li>

                            <i class="fa-solid fa-circle-check"></i>

                            Manage users and departments

                        </li>

                        <li>

                            <i class="fa-solid fa-circle-check"></i>

                            Verify and assign complaints

                        </li>

                        <li>

                            <i class="fa-solid fa-circle-check"></i>

                            Monitor officer performance

                        </li>

                        <li>

                            <i class="fa-solid fa-circle-check"></i>

                            Generate reports

                        </li>

                    </ul>

                </article>

            </div>

        </div>

    </section>

    <!-- ========================================
         FAQ SECTION
    ========================================= -->

    <section class="sc-section home-faq">

        <div class="sc-container home-faq-grid">

            <div class="home-faq-intro"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-circle-question"></i>

                    NEED HELP?

                </span>

                <h2>

                    Frequently Asked

                    <span>Questions.</span>

                </h2>

                <p>

                    Find answers to common questions about
                    SmartCity Connect and complaint reporting.

                </p>

                <div class="home-help-card">

                    <div class="home-help-icon">

                        <i class="fa-solid fa-headset"></i>

                    </div>

                    <h3>Still Have Questions?</h3>

                    <p>

                        Contact our support team for
                        additional information.

                    </p>

                    <a href="<?= BASE_URL ?>contact.php"
                       class="sc-btn sc-btn-outline">

                        Contact Us

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </div>

            </div>

            <div class="sc-faq-list"
                 data-sc-reveal>

                <?php foreach ($homeFaqs as $index => $faq): ?>

                    <div class="sc-faq-item <?= $index === 0 ? 'active' : '' ?>">

                        <button type="button"
                                class="sc-faq-question"
                                aria-expanded="<?= $index === 0 ? 'true' : 'false' ?>"
                                aria-controls="homeFaq<?= $index ?>">

                            <?= homeE($faq['question']) ?>

                            <i class="fa-solid fa-chevron-down"></i>

                        </button>

                        <div class="sc-faq-answer"
                             id="homeFaq<?= $index ?>"
                             <?= $index !== 0 ? 'hidden' : '' ?>>

                            <?= homeE($faq['answer']) ?>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

    </section>

</main>

<!-- Common Footer -->

<?php include __DIR__ . '/config/footer.php'; ?>

<!-- Common JavaScript -->

<script src="<?= BASE_URL ?>assets/js/public-navbar.js"></script>

<script src="<?= BASE_URL ?>assets/js/public-footer.js"></script>

<script src="<?= BASE_URL ?>assets/js/public-layout.js"></script>

</body>

</html>