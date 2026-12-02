
<?php

require_once __DIR__ . '/config/config.php';

function hwE($value)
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

$hwRole = $_SESSION['role'] ?? '';

$hwDashboards = [
    'citizen' => 'citizen/dashboard.php',
    'officer' => 'officer/dashboard.php',
    'admin'   => 'admin/dashboard.php'
];

$hwLoggedIn =
    !empty($_SESSION['user_id']) &&
    isset($hwDashboards[$hwRole]);

$hwIsCitizen =
    $hwLoggedIn && $hwRole === 'citizen';

$hwActionUrl = $hwLoggedIn
    ? BASE_URL . $hwDashboards[$hwRole]
    : BASE_URL . 'register.php';

$hwActionText = $hwLoggedIn
    ? 'Go to Dashboard'
    : 'Create an Account';

$hwReportUrl = $hwIsCitizen
    ? BASE_URL . 'citizen/report-complaint.php'
    : BASE_URL . 'login.php';

$hwTrackUrl = $hwIsCitizen
    ? BASE_URL . 'citizen/track-complaint.php'
    : BASE_URL . 'login.php';

// ========================================
// COMPLAINT REPORTING STEPS
// ========================================

$hwSteps = [

    [
        'icon' => 'fa-user-plus',
        'title' => 'Create Your Account',
        'role' => 'Citizen',
        'description' =>
            'Register on SmartCity Connect using your personal information and access your citizen dashboard.',
        'features' => [
            'Enter your name and contact details',
            'Create your login credentials',
            'Access your citizen dashboard'
        ]
    ],

    [
        'icon' => 'fa-file-circle-plus',
        'title' => 'Report a Civic Problem',
        'role' => 'Citizen',
        'description' =>
            'Submit a complaint about a civic problem affecting your neighborhood or public infrastructure.',
        'features' => [
            'Select the complaint category',
            'Enter problem details and address',
            'Select the appropriate priority',
            'Upload photographic evidence',
            'Receive a unique tracking ID'
        ]
    ],

    [
        'icon' => 'fa-shield-halved',
        'title' => 'Complaint Verification',
        'role' => 'Administrator',
        'description' =>
            'The administrator reviews the submitted complaint and verifies its details before further processing.',
        'features' => [
            'Review complaint information',
            'Check category and priority',
            'Verify or reject the complaint',
            'Update the complaint status'
        ]
    ],

    [
        'icon' => 'fa-user-gear',
        'title' => 'Department & Officer Assignment',
        'role' => 'Administrator',
        'description' =>
            'Verified complaints can be assigned to the appropriate department and responsible officer.',
        'features' => [
            'Select the relevant department',
            'Assign a responsible officer',
            'Notify the assigned officer',
            'Update complaint assignment status'
        ]
    ],

    [
        'icon' => 'fa-screwdriver-wrench',
        'title' => 'Work & Problem Resolution',
        'role' => 'Officer',
        'description' =>
            'The assigned officer reviews the complaint, works on the reported issue and updates its progress.',
        'features' => [
            'Review assigned complaint details',
            'Update status to In Progress',
            'Provide progress remarks',
            'Submit resolution details',
            'Mark the complaint as Resolved'
        ]
    ],

    [
        'icon' => 'fa-star',
        'title' => 'Feedback & Review',
        'role' => 'Citizen',
        'description' =>
            'After resolution, citizens can review the work completed and share their feedback.',
        'features' => [
            'Review resolution information',
            'Submit a satisfaction rating',
            'Provide feedback comments',
            'Reopen the complaint if necessary'
        ]
    ]

];

// ========================================
// COMPLAINT STATUS INFORMATION
// ========================================

$hwStatuses = [

    [
        'title' => 'Pending',
        'icon' => 'fa-clock',
        'color' => 'orange',
        'description' =>
            'Your complaint has been submitted and is awaiting review.'
    ],

    [
        'title' => 'Verified',
        'icon' => 'fa-shield-halved',
        'color' => 'blue',
        'description' =>
            'The administrator has verified the complaint.'
    ],

    [
        'title' => 'Assigned',
        'icon' => 'fa-user-check',
        'color' => 'purple',
        'description' =>
            'The complaint has been assigned for further action.'
    ],

    [
        'title' => 'In Progress',
        'icon' => 'fa-screwdriver-wrench',
        'color' => 'cyan',
        'description' =>
            'The assigned officer is working on the problem.'
    ],

    [
        'title' => 'Resolved',
        'icon' => 'fa-circle-check',
        'color' => 'green',
        'description' =>
            'The officer has marked the complaint as resolved.'
    ],

    [
        'title' => 'Rejected',
        'icon' => 'fa-circle-xmark',
        'color' => 'red',
        'description' =>
            'The complaint has been rejected with an appropriate reason.'
    ],

    [
        'title' => 'Reopened',
        'icon' => 'fa-rotate-left',
        'color' => 'orange',
        'description' =>
            'A previously resolved complaint requires further attention.'
    ],

    [
        'title' => 'Closed',
        'icon' => 'fa-lock',
        'color' => 'gray',
        'description' =>
            'The complaint has been formally closed.'
    ]

];

// ========================================
// PLATFORM BENEFITS
// ========================================

$hwBenefits = [

    [
        'icon' => 'fa-fingerprint',
        'title' => 'Unique Tracking ID',
        'description' =>
            'Every submitted complaint receives its own tracking ID.'
    ],

    [
        'icon' => 'fa-bell',
        'title' => 'Status Notifications',
        'description' =>
            'Receive notifications about important complaint updates.'
    ],

    [
        'icon' => 'fa-clock-rotate-left',
        'title' => 'Complaint History',
        'description' =>
            'View complaint progress, status changes and remarks.'
    ],

    [
        'icon' => 'fa-comments',
        'title' => 'Citizen Feedback',
        'description' =>
            'Share your experience after a complaint is resolved.'
    ]

];

// ========================================
// FREQUENTLY ASKED QUESTIONS
// ========================================

$hwFaqs = [

    [
        'question' =>
            'How do I report a civic problem?',
        'answer' =>
            'Create a citizen account and log in. Open the Report Problem page, select a category, enter the problem details and address, and submit your complaint.'
    ],

    [
        'question' =>
            'How can I track my complaint?',
        'answer' =>
            'Log in to your citizen account and open the Track Complaint page. Enter the unique tracking ID received after submitting your complaint.'
    ],

    [
        'question' =>
            'What types of problems can I report?',
        'answer' =>
            'You can report civic problems according to the available complaint categories, such as road damage, garbage collection, street lighting, water supply and drainage issues.'
    ],

    [
        'question' =>
            'Do I need to upload photographs?',
        'answer' =>
            'Photographs are recommended whenever possible because they help officers understand the reported problem more clearly.'
    ],

    [
        'question' =>
            'How long does complaint resolution take?',
        'answer' =>
            'Resolution time depends on the nature of the complaint, its priority, available resources and the responsible department. A fixed resolution time is not guaranteed.'
    ],

    [
        'question' =>
            'Will I receive complaint updates?',
        'answer' =>
            'Yes. Important complaint updates are available through the Notifications section of your citizen account.'
    ],

    [
        'question' =>
            'Can I reopen a resolved complaint?',
        'answer' =>
            'Yes. If the reported problem has not been satisfactorily resolved, you can use the available reopen option for an eligible resolved complaint.'
    ],

    [
        'question' =>
            'Can I report an emergency through this platform?',
        'answer' =>
            'The platform supports emergency-priority civic complaints, but it is not an emergency response service. For an immediate threat to life or safety, contact the appropriate emergency services.'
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
          content="Learn how SmartCity Connect manages civic complaints from reporting to resolution.">

    <title>How It Works | SmartCity Connect</title>

    <!-- Common CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-layout.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-navbar.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-footer.css">

    <!-- Page CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/how-it-works.css">

    <!-- Font Awesome -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body class="sc-public">

<?php include __DIR__ . '/config/navbar.php'; ?>

<main class="how-page">

    <!-- ========================================
         PAGE HERO
    ========================================= -->

    <section class="hw-hero">

        <div class="hw-decoration hw-circle-one"></div>

        <div class="hw-decoration hw-circle-two"></div>

        <div class="sc-container hw-hero-content">

            <div class="hw-breadcrumb">

                <a href="<?= BASE_URL ?>index.php">

                    <i class="fa-solid fa-house"></i>

                    Home

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>How It Works</span>

            </div>

            <span class="hw-hero-label">

                <i class="fa-solid fa-route"></i>

                YOUR COMPLAINT JOURNEY

            </span>

            <h1>

                From Problems to <span>Solutions.</span>

            </h1>

            <p>

                Discover how SmartCity Connect brings
                citizens, administrators and officers
                together to manage civic problems.

            </p>

            <a href="#complaint-process"
               class="sc-btn sc-btn-primary">

                Explore the Process

                <i class="fa-solid fa-arrow-down"></i>

            </a>

        </div>

    </section>

    <!-- ========================================
         QUICK PROCESS OVERVIEW
    ========================================= -->

    <section class="hw-overview-section">

        <div class="sc-container">

            <div class="hw-overview">

                <div class="hw-overview-item">

                    <div class="hw-overview-icon">

                        <i class="fa-solid fa-file-circle-plus"></i>

                    </div>

                    <h3>Report</h3>

                    <p>Submit your civic problem.</p>

                </div>

                <div class="hw-overview-arrow">

                    <i class="fa-solid fa-arrow-right"></i>

                </div>

                <div class="hw-overview-item">

                    <div class="hw-overview-icon">

                        <i class="fa-solid fa-magnifying-glass"></i>

                    </div>

                    <h3>Track</h3>

                    <p>Follow complaint progress.</p>

                </div>

                <div class="hw-overview-arrow">

                    <i class="fa-solid fa-arrow-right"></i>

                </div>

                <div class="hw-overview-item">

                    <div class="hw-overview-icon">

                        <i class="fa-solid fa-circle-check"></i>

                    </div>

                    <h3>Resolve</h3>

                    <p>Review the completed work.</p>

                </div>

            </div>

        </div>

    </section>

    <!-- ========================================
         DETAILED PROCESS
    ========================================= -->

    <section class="sc-section hw-process"
             id="complaint-process">

        <div class="sc-container">

            <div class="sc-section-heading">

                <span class="sc-section-label">

                    <i class="fa-solid fa-list-ol"></i>

                    STEP BY STEP

                </span>

                <h2>

                    Your Complaint <span>Journey.</span>

                </h2>

                <p>

                    Understand the complete complaint
                    management process in six simple steps.

                </p>

            </div>

            <div class="hw-timeline">

                <?php foreach ($hwSteps as $index => $step): ?>

                    <article class="hw-timeline-item"
                             data-sc-reveal>

                        <div class="hw-timeline-number">

                            <?= str_pad(
                                (string) ($index + 1),
                                2,
                                '0',
                                STR_PAD_LEFT
                            ) ?>

                        </div>

                        <div class="hw-step-card">

                            <div class="hw-step-header">

                                <div class="hw-step-icon">

                                    <i class="fa-solid <?= hwE($step['icon']) ?>"></i>

                                </div>

                                <div class="hw-step-heading">

                                    <span class="hw-step-label">

                                        STEP <?= $index + 1 ?>

                                    </span>

                                    <h3>

                                        <?= hwE($step['title']) ?>

                                    </h3>

                                </div>

                                <span class="hw-role <?= strtolower(hwE($step['role'])) ?>">

                                    <i class="fa-solid fa-user"></i>

                                    <?= hwE($step['role']) ?>

                                </span>

                            </div>

                            <p class="hw-step-description">

                                <?= hwE($step['description']) ?>

                            </p>

                            <ul class="hw-step-features">

                                <?php foreach ($step['features'] as $feature): ?>

                                    <li>

                                        <i class="fa-solid fa-circle-check"></i>

                                        <?= hwE($feature) ?>

                                    </li>

                                <?php endforeach; ?>

                            </ul>

                            <?php if ($index === 0 && !$hwLoggedIn): ?>

                                <a href="<?= BASE_URL ?>register.php"
                                   class="hw-step-link">

                                    Create an Account

                                    <i class="fa-solid fa-arrow-right"></i>

                                </a>

                            <?php elseif ($index === 1 && (!$hwLoggedIn || $hwIsCitizen)): ?>

                                <a href="<?= hwE($hwReportUrl) ?>"
                                   class="hw-step-link">

                                    Report a Problem

                                    <i class="fa-solid fa-arrow-right"></i>

                                </a>

                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        </div>

    </section>

    <!-- ========================================
         COMPLAINT STATUS GUIDE
    ========================================= -->

    <section class="sc-section hw-status-section">

        <div class="sc-container">

            <div class="sc-section-heading">

                <span class="sc-section-label">

                    <i class="fa-solid fa-chart-simple"></i>

                    UNDERSTAND YOUR STATUS

                </span>

                <h2>

                    Complaint <span>Status Guide.</span>

                </h2>

                <p>

                    Learn what each complaint status means
                    and stay informed about its progress.

                </p>

            </div>

            <!-- Typical Workflow -->

            <div class="hw-status-flow">

                <?php foreach (array_slice($hwStatuses, 0, 5) as $index => $status): ?>

                    <div class="hw-flow-item">

                        <div class="hw-flow-icon <?= hwE($status['color']) ?>">

                            <i class="fa-solid <?= hwE($status['icon']) ?>"></i>

                        </div>

                        <h4><?= hwE($status['title']) ?></h4>

                    </div>

                    <?php if ($index < 4): ?>

                        <div class="hw-flow-arrow">

                            <i class="fa-solid fa-chevron-right"></i>

                        </div>

                    <?php endif; ?>

                <?php endforeach; ?>

            </div>

            <div class="hw-status-grid">

                <?php foreach ($hwStatuses as $status): ?>

                    <article class="hw-status-card"
                             data-sc-reveal>

                        <div class="hw-status-icon <?= hwE($status['color']) ?>">

                            <i class="fa-solid <?= hwE($status['icon']) ?>"></i>

                        </div>

                        <h3><?= hwE($status['title']) ?></h3>

                        <p><?= hwE($status['description']) ?></p>

                    </article>

                <?php endforeach; ?>

            </div>

            <div class="hw-info-note">

                <i class="fa-solid fa-circle-info"></i>

                <p>

                    The workflow shown above represents a
                    typical complaint journey. Actual status
                    changes may vary depending on verification,
                    assignment and resolution decisions.

                </p>

            </div>

        </div>

    </section>

    <!-- ========================================
         PLATFORM BENEFITS
    ========================================= -->

    <section class="sc-section hw-benefits">

        <div class="sc-container">

            <div class="sc-section-heading">

                <span class="sc-section-label">

                    <i class="fa-solid fa-circle-check"></i>

                    STAY INFORMED

                </span>

                <h2>

                    Every Step. <span>More Clarity.</span>

                </h2>

                <p>

                    Useful features to keep citizens informed
                    throughout the complaint journey.

                </p>

            </div>

            <div class="hw-benefit-grid">

                <?php foreach ($hwBenefits as $benefit): ?>

                    <article class="hw-benefit-card"
                             data-sc-reveal>

                        <div class="hw-benefit-icon">

                            <i class="fa-solid <?= hwE($benefit['icon']) ?>"></i>

                        </div>

                        <h3><?= hwE($benefit['title']) ?></h3>

                        <p><?= hwE($benefit['description']) ?></p>

                    </article>

                <?php endforeach; ?>

            </div>

        </div>

    </section>

    <!-- ========================================
         TRACK COMPLAINT SECTION
    ========================================= -->

    <section class="hw-track-section">

        <div class="sc-container">

            <div class="hw-track-card">

                <div class="hw-track-content">

                    <span class="sc-section-label">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        COMPLAINT TRACKING

                    </span>

                    <h2>

                        Already Reported a Problem?

                    </h2>

                    <p>

                        Use your unique tracking ID to check
                        complaint status, officer assignment
                        and available resolution updates.

                    </p>

                    <?php if (!$hwLoggedIn || $hwIsCitizen): ?>

                        <a href="<?= hwE($hwTrackUrl) ?>"
                           class="sc-btn sc-btn-primary">

                            <i class="fa-solid fa-magnifying-glass"></i>

                            Track Your Complaint

                        </a>

                    <?php else: ?>

                        <a href="<?= hwE($hwActionUrl) ?>"
                           class="sc-btn sc-btn-primary">

                            Go to Dashboard

                        </a>

                    <?php endif; ?>

                </div>

                <!-- Illustrative Tracking Card -->

                <div class="hw-track-preview">

                    <div class="hw-preview-header">

                        <div class="hw-preview-logo">

                            <i class="fa-solid fa-city"></i>

                        </div>

                        <div>

                            <h4>Complaint Tracker</h4>

                            <p>Illustrative example</p>

                        </div>

                    </div>

                    <div class="hw-preview-details">

                        <span>TRACKING ID</span>

                        <strong>SC-DEMO-001</strong>

                        <p>Damaged Street Light</p>

                    </div>

                    <div class="hw-preview-status">

                        <span>Current Status</span>

                        <strong>

                            <i class="fa-solid fa-circle"></i>

                            In Progress

                        </strong>

                    </div>

                    <div class="hw-preview-progress">

                        <span class="complete"></span>
                        <span class="complete"></span>
                        <span class="complete"></span>
                        <span class="current"></span>
                        <span></span>

                    </div>

                    <div class="hw-preview-footer">

                        <i class="fa-solid fa-circle-info"></i>

                        Example complaint progress

                    </div>

                </div>

            </div>

        </div>

    </section>

    <!-- ========================================
         FREQUENTLY ASKED QUESTIONS
    ========================================= -->

    <section class="sc-section hw-faq-section"
             id="faq">

        <div class="sc-container">

            <div class="sc-section-heading">

                <span class="sc-section-label">

                    <i class="fa-solid fa-circle-question"></i>

                    NEED SOME HELP?

                </span>

                <h2>

                    Frequently Asked <span>Questions.</span>

                </h2>

                <p>

                    Find answers to common questions about
                    SmartCity Connect and complaint reporting.

                </p>

            </div>

            <div class="hw-faq-grid">

                <div class="hw-faq-list">

                    <?php foreach ($hwFaqs as $faq): ?>

                        <details class="hw-faq-item">

                            <summary>

                                <span>

                                    <?= hwE($faq['question']) ?>

                                </span>

                                <i class="fa-solid fa-plus hw-faq-icon"></i>

                            </summary>

                            <div class="hw-faq-answer">

                                <p>

                                    <?= hwE($faq['answer']) ?>

                                </p>

                            </div>

                        </details>

                    <?php endforeach; ?>

                </div>

                <aside class="hw-help-card">

                    <div class="hw-help-icon">

                        <i class="fa-solid fa-headset"></i>

                    </div>

                    <h3>Still Have Questions?</h3>

                    <p>

                        If you need additional information
                        about the platform, you can send
                        us a message through the contact page.

                    </p>

                    <a href="<?= BASE_URL ?>contact.php"
                       class="sc-btn sc-btn-primary">

                        <i class="fa-regular fa-envelope"></i>

                        Contact Us

                    </a>

                </aside>

            </div>

        </div>

    </section>

    <!-- ========================================
         CALL TO ACTION
    ========================================= -->

    <section class="hw-cta-section">

        <div class="sc-container">

            <div class="hw-cta">

                <div class="hw-cta-decoration"></div>

                <div class="hw-cta-content">

                    <span class="hw-cta-label">

                        <i class="fa-solid fa-leaf"></i>

                        TOGETHER FOR A BETTER CITY

                    </span>

                    <h2>

                        Your City. Your Responsibility.

                    </h2>

                    <p>

                        Take the first step towards a cleaner,
                        safer and smarter community with
                        SmartCity Connect.

                    </p>

                    <div class="hw-cta-buttons">

                        <?php if (!$hwLoggedIn || $hwIsCitizen): ?>

                            <a href="<?= hwE($hwReportUrl) ?>"
                               class="hw-btn-white">

                                <i class="fa-solid fa-file-circle-plus"></i>

                                Report a Problem

                            </a>

                        <?php endif; ?>

                        <a href="<?= hwE($hwActionUrl) ?>"
                           class="hw-btn-outline">

                            <?= hwE($hwActionText) ?>

                            <i class="fa-solid fa-arrow-right"></i>

                        </a>

                    </div>

                </div>

            </div>

        </div>

    </section>

</main>

<?php include __DIR__ . '/config/footer.php'; ?>

<!-- Common JavaScript -->

<script src="<?= BASE_URL ?>assets/js/public-navbar.js"></script>

<script src="<?= BASE_URL ?>assets/js/public-footer.js"></script>

<script src="<?= BASE_URL ?>assets/js/public-layout.js"></script>

</body>

</html>
