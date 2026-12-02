
<?php

require_once __DIR__ . '/config/config.php';

// ========================================
// HELPER FUNCTION
// ========================================

function aboutE($value)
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

$aboutRole = $_SESSION['role'] ?? '';

$aboutDashboards = [
    'citizen' => 'citizen/dashboard.php',
    'officer' => 'officer/dashboard.php',
    'admin'   => 'admin/dashboard.php'
];

$aboutLoggedIn =
    !empty($_SESSION['user_id']) &&
    isset($aboutDashboards[$aboutRole]);

$aboutActionUrl = $aboutLoggedIn
    ? BASE_URL . $aboutDashboards[$aboutRole]
    : BASE_URL . 'register.php';

$aboutActionText = $aboutLoggedIn
    ? 'Go to Dashboard'
    : 'Get Started Today';

// ========================================
// PROJECT OBJECTIVES
// ========================================

$aboutObjectives = [

    [
        'icon' => 'fa-file-circle-plus',
        'title' => 'Simplify Complaint Reporting',
        'description' =>
            'Provide an easy-to-use digital platform where citizens can report civic problems without unnecessary paperwork.'
    ],

    [
        'icon' => 'fa-magnifying-glass',
        'title' => 'Transparent Tracking',
        'description' =>
            'Allow citizens to monitor complaint progress using unique tracking IDs and detailed status history.'
    ],

    [
        'icon' => 'fa-users-gear',
        'title' => 'Efficient Complaint Management',
        'description' =>
            'Help administrators organize complaints and assign them to appropriate departments and officers.'
    ],

    [
        'icon' => 'fa-comments',
        'title' => 'Improve Communication',
        'description' =>
            'Strengthen communication between citizens and authorities through notifications and complaint updates.'
    ],

    [
        'icon' => 'fa-chart-line',
        'title' => 'Monitor Performance',
        'description' =>
            'Support administrative decision-making through complaint statistics, reports and officer performance monitoring.'
    ],

    [
        'icon' => 'fa-leaf',
        'title' => 'Build Better Communities',
        'description' =>
            'Encourage active citizen participation in creating cleaner, safer and more sustainable urban environments.'
    ]

];

// ========================================
// CORE VALUES
// ========================================

$aboutValues = [

    [
        'icon' => 'fa-shield-halved',
        'title' => 'Transparency',
        'description' =>
            'Clear communication and accessible complaint progress.'
    ],

    [
        'icon' => 'fa-people-group',
        'title' => 'Community',
        'description' =>
            'Putting citizens and community needs at the center.'
    ],

    [
        'icon' => 'fa-lightbulb',
        'title' => 'Innovation',
        'description' =>
            'Using technology to simplify civic problem management.'
    ],

    [
        'icon' => 'fa-handshake',
        'title' => 'Accountability',
        'description' =>
            'Encouraging responsible and organized complaint resolution.'
    ]

];

// ========================================
// PLATFORM ROLES
// ========================================

$aboutRoles = [

    [
        'number' => '01',
        'icon' => 'fa-users',
        'title' => 'Citizens',
        'color' => 'green',
        'description' =>
            'Citizens are the foundation of SmartCity Connect. They identify local problems and actively participate in improving their communities.',
        'features' => [
            'Report civic problems',
            'Upload photographic evidence',
            'Track complaint status',
            'Receive notifications',
            'Provide feedback'
        ]
    ],

    [
        'number' => '02',
        'icon' => 'fa-user-gear',
        'title' => 'City Officers',
        'color' => 'blue',
        'description' =>
            'Officers manage assigned complaints, review reported problems and update their resolution progress.',
        'features' => [
            'View assigned complaints',
            'Review complaint information',
            'Manage assigned tasks',
            'Update complaint status',
            'Submit resolution remarks'
        ]
    ],

    [
        'number' => '03',
        'icon' => 'fa-user-shield',
        'title' => 'Administrators',
        'color' => 'purple',
        'description' =>
            'Administrators oversee platform operations and coordinate complaint management across departments.',
        'features' => [
            'Manage citizens and officers',
            'Verify and assign complaints',
            'Manage categories and departments',
            'Monitor officer performance',
            'Generate reports'
        ]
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
          content="Learn about SmartCity Connect, our mission, vision and objectives for improving civic complaint management.">

    <title>About Us | SmartCity Connect</title>

    <!-- Common CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-layout.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-navbar.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-footer.css">

    <!-- About Page CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/about.css">

    <!-- Font Awesome -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body class="sc-public">

<?php include __DIR__ . '/config/navbar.php'; ?>

<main class="about-page">

    <!-- ========================================
         PAGE HERO
    ========================================= -->

    <section class="ab-hero">

        <div class="ab-hero-decoration ab-circle-one"></div>

        <div class="ab-hero-decoration ab-circle-two"></div>

        <div class="sc-container ab-hero-content">

            <div class="ab-breadcrumb">

                <a href="<?= BASE_URL ?>index.php">

                    <i class="fa-solid fa-house"></i>

                    Home

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>About Us</span>

            </div>

            <span class="ab-hero-label">

                <i class="fa-solid fa-city"></i>

                KNOW MORE ABOUT US

            </span>

            <h1>

                About SmartCity <span>Connect</span>

            </h1>

            <p>

                Connecting citizens, empowering communities
                and building a better future through technology.

            </p>

        </div>

    </section>

    <!-- ========================================
         WHO WE ARE
    ========================================= -->

    <section class="sc-section ab-introduction">

        <div class="sc-container ab-intro-grid">

            <div class="ab-intro-visual"
                 data-sc-reveal>

                <div class="ab-image-wrapper">

                    <img
                        src="<?= BASE_URL ?>assets/images/smart-city.svg"
                        alt="Illustration of a modern sustainable city"
                        width="640"
                        height="480">

                </div>

                <div class="ab-image-card">

                    <div class="ab-image-card-icon">

                        <i class="fa-solid fa-handshake"></i>

                    </div>

                    <div>

                        <h4>One Connected Community</h4>

                        <p>Working together for a better city.</p>

                    </div>

                </div>

            </div>

            <div class="ab-intro-content"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-circle-info"></i>

                    WHO WE ARE

                </span>

                <h2>

                    Building a Better City

                    <span>Together.</span>

                </h2>

                <p>

                    SmartCity Connect is a digital civic problem
                    reporting and complaint management platform
                    designed to connect citizens with city authorities.

                </p>

                <p>

                    Our platform provides an organized solution
                    for reporting everyday civic problems such as
                    damaged roads, garbage collection issues,
                    street lighting problems, water leakage and
                    other public infrastructure concerns.

                </p>

                <p>

                    By bringing citizens, officers and administrators
                    together on a single platform, SmartCity Connect
                    aims to improve communication, transparency
                    and complaint management.

                </p>

                <div class="ab-intro-benefits">

                    <div>

                        <i class="fa-solid fa-circle-check"></i>

                        Citizen-focused digital platform

                    </div>

                    <div>

                        <i class="fa-solid fa-circle-check"></i>

                        Transparent complaint tracking

                    </div>

                    <div>

                        <i class="fa-solid fa-circle-check"></i>

                        Organized complaint management

                    </div>

                    <div>

                        <i class="fa-solid fa-circle-check"></i>

                        Community-driven development

                    </div>

                </div>

                <a href="<?= BASE_URL ?>services.php"
                   class="sc-btn sc-btn-primary">

                    Explore Our Services

                    <i class="fa-solid fa-arrow-right"></i>

                </a>

            </div>

        </div>

    </section>

    <!-- ========================================
         MISSION AND VISION
    ========================================= -->

    <section class="sc-section ab-purpose">

        <div class="sc-container">

            <div class="sc-section-heading"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-compass"></i>

                    OUR PURPOSE

                </span>

                <h2>

                    Driven by a <span>Common Goal.</span>

                </h2>

                <p>

                    Creating meaningful improvements through
                    technology and citizen participation.

                </p>

            </div>

            <div class="ab-purpose-grid">

                <!-- Mission -->

                <article class="ab-purpose-card ab-mission"
                         data-sc-reveal>

                    <div class="ab-purpose-top">

                        <div class="ab-purpose-icon">

                            <i class="fa-solid fa-bullseye"></i>

                        </div>

                        <span>01 / MISSION</span>

                    </div>

                    <h3>Our Mission</h3>

                    <p>

                        To simplify civic problem reporting
                        through an accessible digital platform
                        that enables citizens and city authorities
                        to communicate effectively and manage
                        complaints in an organized manner.

                    </p>

                    <div class="ab-purpose-footer">

                        <i class="fa-solid fa-circle-check"></i>

                        Making citizen participation easier.

                    </div>

                </article>

                <!-- Vision -->

                <article class="ab-purpose-card ab-vision"
                         data-sc-reveal>

                    <div class="ab-purpose-top">

                        <div class="ab-purpose-icon">

                            <i class="fa-solid fa-eye"></i>

                        </div>

                        <span>02 / VISION</span>

                    </div>

                    <h3>Our Vision</h3>

                    <p>

                        To contribute towards smarter, cleaner
                        and more sustainable cities where
                        citizens actively participate in community
                        development and civic problems are managed
                        with greater transparency and accountability.

                    </p>

                    <div class="ab-purpose-footer">

                        <i class="fa-solid fa-circle-check"></i>

                        Building smarter communities together.

                    </div>

                </article>

            </div>

        </div>

    </section>

    <!-- ========================================
         PROJECT OBJECTIVES
    ========================================= -->

    <section class="sc-section ab-objectives">

        <div class="sc-container">

            <div class="sc-section-heading"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-list-check"></i>

                    WHAT WE AIM TO ACHIEVE

                </span>

                <h2>

                    Our Project <span>Objectives.</span>

                </h2>

                <p>

                    SmartCity Connect is designed to address
                    important challenges in civic complaint
                    reporting and management.

                </p>

            </div>

            <div class="sc-grid sc-grid-3 ab-objectives-grid">

                <?php foreach ($aboutObjectives as $index => $objective): ?>

                    <article class="ab-objective-card"
                             data-sc-reveal>

                        <div class="ab-objective-top">

                            <div class="ab-objective-icon">

                                <i class="fa-solid <?= aboutE($objective['icon']) ?>"></i>

                            </div>

                            <span class="ab-objective-number">

                                <?= str_pad(
                                    (string) ($index + 1),
                                    2,
                                    '0',
                                    STR_PAD_LEFT
                                ) ?>

                            </span>

                        </div>

                        <h3>

                            <?= aboutE($objective['title']) ?>

                        </h3>

                        <p>

                            <?= aboutE($objective['description']) ?>

                        </p>

                    </article>

                <?php endforeach; ?>

            </div>

        </div>

    </section>

    <!-- ========================================
         CORE VALUES
    ========================================= -->

    <section class="sc-section ab-values">

        <div class="sc-container">

            <div class="sc-section-heading"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-heart"></i>

                    WHAT WE BELIEVE IN

                </span>

                <h2>

                    Our Core <span>Values.</span>

                </h2>

                <p>

                    The principles that guide the design
                    and purpose of SmartCity Connect.

                </p>

            </div>

            <div class="sc-grid sc-grid-4 ab-values-grid">

                <?php foreach ($aboutValues as $value): ?>

                    <article class="ab-value-card"
                             data-sc-reveal>

                        <div class="ab-value-icon">

                            <i class="fa-solid <?= aboutE($value['icon']) ?>"></i>

                        </div>

                        <h3><?= aboutE($value['title']) ?></h3>

                        <p>

                            <?= aboutE($value['description']) ?>

                        </p>

                    </article>

                <?php endforeach; ?>

            </div>

        </div>

    </section>

    <!-- ========================================
         PLATFORM ROLES
    ========================================= -->

    <section class="sc-section ab-roles">

        <div class="sc-container">

            <div class="sc-section-heading"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-users"></i>

                    OUR CONNECTED PLATFORM

                </span>

                <h2>

                    Together We Make a <span>Difference.</span>

                </h2>

                <p>

                    Three different roles working together
                    towards effective civic problem management.

                </p>

            </div>

            <div class="sc-grid sc-grid-3">

                <?php foreach ($aboutRoles as $roleItem): ?>

                    <article class="ab-role-card"
                             data-sc-reveal>

                        <div class="ab-role-top">

                            <div class="ab-role-icon <?= aboutE($roleItem['color']) ?>">

                                <i class="fa-solid <?= aboutE($roleItem['icon']) ?>"></i>

                            </div>

                            <span>

                                ROLE <?= aboutE($roleItem['number']) ?>

                            </span>

                        </div>

                        <h3>

                            <?= aboutE($roleItem['title']) ?>

                        </h3>

                        <p>

                            <?= aboutE($roleItem['description']) ?>

                        </p>

                        <div class="ab-role-divider"></div>

                        <h4>Key Responsibilities</h4>

                        <ul class="ab-role-features">

                            <?php foreach ($roleItem['features'] as $feature): ?>

                                <li>

                                    <i class="fa-solid fa-circle-check"></i>

                                    <?= aboutE($feature) ?>

                                </li>

                            <?php endforeach; ?>

                        </ul>

                    </article>

                <?php endforeach; ?>

            </div>

        </div>

    </section>

    <!-- ========================================
         WHY THIS PLATFORM MATTERS
    ========================================= -->

    <section class="sc-section ab-impact">

        <div class="sc-container ab-impact-grid">

            <div class="ab-impact-content"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-chart-line"></i>

                    OUR IMPACT

                </span>

                <h2>

                    Small Actions.

                    <span>Meaningful Change.</span>

                </h2>

                <p>

                    Every reported civic problem is an opportunity
                    to improve the community. SmartCity Connect
                    encourages citizens to participate in identifying
                    local issues and helps authorities manage them
                    through a structured digital workflow.

                </p>

                <p>

                    Our goal is to reduce communication gaps
                    and make complaint management more accessible,
                    organized and transparent.

                </p>

                <a href="<?= BASE_URL ?>services.php"
                   class="sc-btn sc-btn-outline">

                    Discover Our Services

                    <i class="fa-solid fa-arrow-right"></i>

                </a>

            </div>

            <div class="ab-impact-cards">

                <article class="ab-impact-card"
                         data-sc-reveal>

                    <div class="ab-impact-icon">

                        <i class="fa-solid fa-mobile-screen-button"></i>

                    </div>

                    <h3>Digital Accessibility</h3>

                    <p>

                        Access the platform from desktop,
                        tablet or mobile devices.

                    </p>

                </article>

                <article class="ab-impact-card"
                         data-sc-reveal>

                    <div class="ab-impact-icon">

                        <i class="fa-solid fa-clock-rotate-left"></i>

                    </div>

                    <h3>Progress Visibility</h3>

                    <p>

                        Follow complaint updates and
                        resolution history.

                    </p>

                </article>

                <article class="ab-impact-card"
                         data-sc-reveal>

                    <div class="ab-impact-icon">

                        <i class="fa-solid fa-sitemap"></i>

                    </div>

                    <h3>Structured Workflow</h3>

                    <p>

                        Organize complaints through
                        departments and assigned officers.

                    </p>

                </article>

                <article class="ab-impact-card"
                         data-sc-reveal>

                    <div class="ab-impact-icon">

                        <i class="fa-solid fa-star"></i>

                    </div>

                    <h3>Citizen Feedback</h3>

                    <p>

                        Encourage improvement through
                        feedback on resolved complaints.

                    </p>

                </article>

            </div>

        </div>

    </section>

    <!-- ========================================
         CALL TO ACTION
    ========================================= -->

    <section class="ab-cta-section">

        <div class="sc-container">

            <div class="ab-cta">

                <div class="ab-cta-decoration"></div>

                <div class="ab-cta-content">

                    <span class="ab-cta-label">

                        <i class="fa-solid fa-leaf"></i>

                        YOUR CITY NEEDS YOU

                    </span>

                    <h2>Be Part of the Change.</h2>

                    <p>

                        Your voice matters. Join SmartCity Connect
                        and take a step towards building a cleaner,
                        safer and smarter community.

                    </p>

                    <div class="ab-cta-buttons">

                        <a href="<?= aboutE($aboutActionUrl) ?>"
                           class="ab-btn-white">

                            <?= aboutE($aboutActionText) ?>

                            <i class="fa-solid fa-arrow-right"></i>

                        </a>

                        <a href="<?= BASE_URL ?>contact.php"
                           class="ab-btn-transparent">

                            <i class="fa-regular fa-envelope"></i>

                            Contact Us

                        </a>

                    </div>

                </div>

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
