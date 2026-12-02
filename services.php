
<?php

require_once __DIR__ . '/config/config.php';

// ========================================
// HELPER FUNCTION
// ========================================

function serviceE($value)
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

$serviceRole = $_SESSION['role'] ?? '';

$serviceDashboards = [
    'citizen' => 'citizen/dashboard.php',
    'officer' => 'officer/dashboard.php',
    'admin'   => 'admin/dashboard.php'
];

$serviceLoggedIn =
    !empty($_SESSION['user_id']) &&
    isset($serviceDashboards[$serviceRole]);

$serviceIsCitizen =
    $serviceLoggedIn &&
    $serviceRole === 'citizen';

$serviceReportUrl = $serviceIsCitizen
    ? BASE_URL . 'citizen/report-complaint.php'
    : BASE_URL . 'login.php';

$serviceActionUrl = $serviceLoggedIn
    ? BASE_URL . $serviceDashboards[$serviceRole]
    : BASE_URL . 'register.php';

$serviceActionText = $serviceLoggedIn
    ? 'Go to Dashboard'
    : 'Create Free Account';

// ========================================
// FETCH ACTIVE CATEGORIES
// ========================================

$serviceCategories = [];
$serviceError = '';

try {

    $categoryStmt = $pdo->query("
        SELECT
            category_id,
            category_name,
            description
        FROM categories
        WHERE status = 'active'
        ORDER BY category_name ASC
    ");

    $serviceCategories = $categoryStmt->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    error_log(
        'Services Page: ' . $e->getMessage()
    );

    $serviceError =
        'Unable to load services at the moment.
         Please try again later.';
}

// ========================================
// AUTOMATIC CATEGORY ICONS
// ========================================

function serviceCategoryStyle($categoryName)
{
    $name = strtolower($categoryName);

    $styles = [

        [
            'keywords' => [
                'road', 'pothole', 'footpath',
                'infrastructure'
            ],
            'icon' => 'fa-road',
            'color' => 'green'
        ],

        [
            'keywords' => [
                'garbage', 'waste', 'sanitation',
                'cleanliness'
            ],
            'icon' => 'fa-trash-can',
            'color' => 'orange'
        ],

        [
            'keywords' => [
                'light', 'electric', 'power'
            ],
            'icon' => 'fa-lightbulb',
            'color' => 'purple'
        ],

        [
            'keywords' => [
                'drain', 'sewage', 'sewer',
                'waterlogging'
            ],
            'icon' => 'fa-water',
            'color' => 'cyan'
        ],

        [
            'keywords' => [
                'water', 'leakage', 'pipeline'
            ],
            'icon' => 'fa-droplet',
            'color' => 'blue'
        ],

        [
            'keywords' => [
                'park', 'garden', 'tree',
                'environment'
            ],
            'icon' => 'fa-tree',
            'color' => 'green'
        ],

        [
            'keywords' => [
                'traffic', 'transport', 'parking'
            ],
            'icon' => 'fa-traffic-light',
            'color' => 'orange'
        ],

        [
            'keywords' => [
                'animal', 'dog', 'cattle'
            ],
            'icon' => 'fa-paw',
            'color' => 'purple'
        ],

        [
            'keywords' => [
                'health', 'medical', 'hospital'
            ],
            'icon' => 'fa-heart-pulse',
            'color' => 'red'
        ],

        [
            'keywords' => [
                'pollution', 'noise', 'air'
            ],
            'icon' => 'fa-wind',
            'color' => 'cyan'
        ]

    ];

    foreach ($styles as $style) {

        foreach ($style['keywords'] as $keyword) {

            if (strpos($name, $keyword) !== false) {

                return [
                    'icon' => $style['icon'],
                    'color' => $style['color']
                ];
            }
        }
    }

    return [
        'icon' => 'fa-building-columns',
        'color' => 'green'
    ];
}

// ========================================
// REPORTING GUIDELINES
// ========================================

$serviceGuidelines = [

    [
        'icon' => 'fa-file-lines',
        'title' => 'Provide Clear Details',
        'description' =>
            'Describe the problem clearly and provide relevant information about the issue.'
    ],

    [
        'icon' => 'fa-location-dot',
        'title' => 'Enter Correct Address',
        'description' =>
            'Mention the correct address, area, city and nearby landmarks to help officers locate the problem.'
    ],

    [
        'icon' => 'fa-camera',
        'title' => 'Upload Photo Evidence',
        'description' =>
            'Attach clear photographs of the reported problem whenever possible.'
    ],

    [
        'icon' => 'fa-flag',
        'title' => 'Select Appropriate Priority',
        'description' =>
            'Choose a priority level according to the seriousness and urgency of the problem.'
    ],

    [
        'icon' => 'fa-layer-group',
        'title' => 'Choose Correct Category',
        'description' =>
            'Select the complaint category that best matches the reported civic issue.'
    ],

    [
        'icon' => 'fa-clock-rotate-left',
        'title' => 'Track Existing Complaints',
        'description' =>
            'Use your tracking ID to monitor progress instead of submitting duplicate complaints.'
    ]

];

// ========================================
// PRIORITY LEVELS
// ========================================

$servicePriorities = [

    [
        'title' => 'Low Priority',
        'color' => 'green',
        'icon' => 'fa-flag',
        'description' =>
            'Minor civic issues that do not require immediate attention.',
        'example' => 'Minor park maintenance'
    ],

    [
        'title' => 'Medium Priority',
        'color' => 'blue',
        'icon' => 'fa-flag',
        'description' =>
            'Problems affecting normal public services or convenience.',
        'example' => 'Damaged street lighting'
    ],

    [
        'title' => 'High Priority',
        'color' => 'orange',
        'icon' => 'fa-triangle-exclamation',
        'description' =>
            'Serious civic problems requiring urgent attention.',
        'example' => 'Major water leakage'
    ],

    [
        'title' => 'Emergency',
        'color' => 'red',
        'icon' => 'fa-circle-exclamation',
        'description' =>
            'Critical civic hazards that may threaten public safety.',
        'example' => 'Dangerous open manhole'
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
          content="Explore civic complaint categories and reporting services available on SmartCity Connect.">

    <title>Our Services | SmartCity Connect</title>

    <!-- Common CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-layout.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-navbar.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-footer.css">

    <!-- Services CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/services.css">

    <!-- Font Awesome -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body class="sc-public">

<?php include __DIR__ . '/config/navbar.php'; ?>

<main class="services-page">

    <!-- ========================================
         PAGE HERO
    ========================================= -->

    <section class="sv-hero">

        <div class="sv-hero-decoration sv-circle-one"></div>

        <div class="sv-hero-decoration sv-circle-two"></div>

        <div class="sc-container sv-hero-content">

            <div class="sv-breadcrumb">

                <a href="<?= BASE_URL ?>index.php">

                    <i class="fa-solid fa-house"></i>

                    Home

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>Services</span>

            </div>

            <span class="sv-hero-label">

                <i class="fa-solid fa-layer-group"></i>

                CIVIC REPORTING SERVICES

            </span>

            <h1>

                Our Civic <span>Services.</span>

            </h1>

            <p>

                Explore available complaint categories,
                report everyday civic problems and help
                build a cleaner, safer and smarter city.

            </p>

        </div>

    </section>

    <!-- ========================================
         SERVICE CATEGORIES
    ========================================= -->

    <section class="sc-section sv-categories"
             id="categories">

        <div class="sc-container">

            <div class="sc-section-heading">

                <span class="sc-section-label">

                    <i class="fa-solid fa-list"></i>

                    AVAILABLE SERVICES

                </span>

                <h2>

                    What Can You <span>Report?</span>

                </h2>

                <p>

                    Choose from the available complaint
                    categories and report issues affecting
                    your community.

                </p>

            </div>

            <?php if ($serviceError !== ''): ?>

                <div class="sv-error">

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?= serviceE($serviceError) ?>

                </div>

            <?php else: ?>

                <!-- Search and Category Count -->

                <div class="sv-toolbar">

                    <div class="sv-category-count">

                        <div class="sv-count-icon">

                            <i class="fa-solid fa-layer-group"></i>

                        </div>

                        <div>

                            <h3 id="svCategoryCount">

                                <?= count($serviceCategories) ?>

                                Available Categories

                            </h3>

                            <p>Explore civic reporting services</p>

                        </div>

                    </div>

                    <div class="sv-search">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        <input
                            type="search"
                            id="svCategorySearch"
                            placeholder="Search categories..."
                            aria-label="Search complaint categories"
                            autocomplete="off">

                        <button
                            type="button"
                            id="svClearSearch"
                            aria-label="Clear search"
                            hidden>

                            <i class="fa-solid fa-xmark"></i>

                        </button>

                    </div>

                </div>

                <?php if (!empty($serviceCategories)): ?>

                    <div class="sv-category-grid"
                         id="svCategoryGrid">

                        <?php foreach ($serviceCategories as $category): ?>

                            <?php

                            $categoryStyle =
                                serviceCategoryStyle(
                                    $category['category_name']
                                );

                            $categoryDescription = trim(
                                (string) (
                                    $category['description'] ?? ''
                                )
                            );

                            if ($categoryDescription === '') {

                                $categoryDescription =
                                    'Report civic problems related to ' .
                                    $category['category_name'] .
                                    ' through SmartCity Connect.';
                            }

                            ?>

                            <article
                                class="sv-category-card"
                                data-sv-category
                                data-name="<?= serviceE($category['category_name']) ?>"
                                data-description="<?= serviceE($categoryDescription) ?>">

                                <div class="sv-category-top">

                                    <div class="sv-category-icon <?= serviceE($categoryStyle['color']) ?>">

                                        <i class="fa-solid <?= serviceE($categoryStyle['icon']) ?>"></i>

                                    </div>

                                    <span class="sv-available">

                                        <span></span>

                                        Available

                                    </span>

                                </div>

                                <h3>

                                    <?= serviceE($category['category_name']) ?>

                                </h3>

                                <p>

                                    <?= serviceE($categoryDescription) ?>

                                </p>

                                <div class="sv-category-footer">

                                    <?php if ($serviceLoggedIn && !$serviceIsCitizen): ?>

                                        <a href="<?= serviceE($serviceActionUrl) ?>">

                                            Open Dashboard

                                            <i class="fa-solid fa-arrow-right"></i>

                                        </a>

                                    <?php else: ?>

                                        <a href="<?= serviceE($serviceReportUrl) ?>">

                                            Report Problem

                                            <i class="fa-solid fa-arrow-right"></i>

                                        </a>

                                    <?php endif; ?>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                    <!-- Search Empty State -->

                    <div class="sv-empty-state"
                         id="svNoResults"
                         role="status"
                         hidden>

                        <div class="sv-empty-icon">

                            <i class="fa-solid fa-magnifying-glass"></i>

                        </div>

                        <h3>No Categories Found</h3>

                        <p>

                            Try searching with another keyword.

                        </p>

                        <button type="button"
                                class="sc-btn sc-btn-outline"
                                id="svResetSearch">

                            Clear Search

                        </button>

                    </div>

                <?php else: ?>

                    <div class="sv-empty-state">

                        <div class="sv-empty-icon">

                            <i class="fa-solid fa-layer-group"></i>

                        </div>

                        <h3>No Categories Available</h3>

                        <p>

                            Complaint categories will appear
                            here when they are made available.

                        </p>

                    </div>

                <?php endif; ?>

            <?php endif; ?>

        </div>

    </section>

    <!-- ========================================
         REPORTING GUIDELINES
    ========================================= -->

    <section class="sc-section sv-guidelines">

        <div class="sc-container">

            <div class="sc-section-heading"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-clipboard-check"></i>

                    BEFORE YOU REPORT

                </span>

                <h2>

                    Complaint Reporting <span>Guidelines.</span>

                </h2>

                <p>

                    Follow these simple guidelines to help
                    officers understand and manage your
                    complaint effectively.

                </p>

            </div>

            <div class="sv-guideline-grid">

                <?php foreach ($serviceGuidelines as $index => $guideline): ?>

                    <article class="sv-guideline-card"
                             data-sc-reveal>

                        <div class="sv-guideline-icon">

                            <i class="fa-solid <?= serviceE($guideline['icon']) ?>"></i>

                        </div>

                        <div class="sv-guideline-content">

                            <span class="sv-guideline-number">

                                GUIDELINE

                                <?= str_pad(
                                    (string) ($index + 1),
                                    2,
                                    '0',
                                    STR_PAD_LEFT
                                ) ?>

                            </span>

                            <h3>

                                <?= serviceE($guideline['title']) ?>

                            </h3>

                            <p>

                                <?= serviceE($guideline['description']) ?>

                            </p>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        </div>

    </section>

    <!-- ========================================
         PRIORITY LEVELS
    ========================================= -->

    <section class="sc-section sv-priorities">

        <div class="sc-container">

            <div class="sc-section-heading"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-flag"></i>

                    UNDERSTANDING URGENCY

                </span>

                <h2>

                    Complaint <span>Priority Levels.</span>

                </h2>

                <p>

                    Select the appropriate priority according
                    to the severity of your reported problem.

                </p>

            </div>

            <div class="sv-priority-grid">

                <?php foreach ($servicePriorities as $priority): ?>

                    <article class="sv-priority-card <?= serviceE($priority['color']) ?>"
                             data-sc-reveal>

                        <div class="sv-priority-icon <?= serviceE($priority['color']) ?>">

                            <i class="fa-solid <?= serviceE($priority['icon']) ?>"></i>

                        </div>

                        <h3>

                            <?= serviceE($priority['title']) ?>

                        </h3>

                        <p>

                            <?= serviceE($priority['description']) ?>

                        </p>

                        <div class="sv-priority-example">

                            <span>EXAMPLE</span>

                            <strong>

                                <?= serviceE($priority['example']) ?>

                            </strong>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

            <div class="sv-priority-note">

                <i class="fa-solid fa-circle-info"></i>

                <div>

                    <strong>Important Information</strong>

                    <p>

                        SmartCity Connect is a civic complaint
                        reporting platform, not an emergency
                        response service. In case of an immediate
                        threat to life or safety, contact the
                        appropriate emergency services.

                    </p>

                </div>

            </div>

        </div>

    </section>

    <!-- ========================================
         SERVICE BENEFITS
    ========================================= -->

    <section class="sc-section sv-benefits">

        <div class="sc-container sv-benefits-grid">

            <div class="sv-benefits-content"
                 data-sc-reveal>

                <span class="sc-section-label">

                    <i class="fa-solid fa-circle-check"></i>

                    BEYOND REPORTING

                </span>

                <h2>

                    More Than Just

                    <span>Complaint Reporting.</span>

                </h2>

                <p>

                    SmartCity Connect provides an organized
                    complaint management experience from
                    initial submission to final resolution.

                </p>

                <div class="sv-benefit-list">

                    <div>

                        <i class="fa-solid fa-circle-check"></i>

                        Unique complaint tracking ID

                    </div>

                    <div>

                        <i class="fa-solid fa-circle-check"></i>

                        Department and officer assignment

                    </div>

                    <div>

                        <i class="fa-solid fa-circle-check"></i>

                        Complaint status notifications

                    </div>

                    <div>

                        <i class="fa-solid fa-circle-check"></i>

                        Detailed complaint history

                    </div>

                    <div>

                        <i class="fa-solid fa-circle-check"></i>

                        Feedback and complaint reopening

                    </div>

                </div>

                <a href="<?= BASE_URL ?>how-it-works.php"
   class="sc-btn sc-btn-primary">

    Learn How It Works

    <i class="fa-solid fa-arrow-right"></i>

</a>
            </div>

            <div class="sv-workflow"
                 data-sc-reveal>

                <div class="sv-workflow-heading">

                    <div class="sv-workflow-logo">

                        <i class="fa-solid fa-city"></i>

                    </div>

                    <div>

                        <h3>Complaint Lifecycle</h3>

                        <p>Typical complaint workflow</p>

                    </div>

                </div>

                <div class="sv-workflow-steps">

                    <div class="sv-workflow-step">

                        <div class="sv-step-icon orange">

                            <i class="fa-solid fa-file-circle-plus"></i>

                        </div>

                        <div>

                            <h4>Complaint Submitted</h4>

                            <p>Citizen reports a civic problem.</p>

                        </div>

                    </div>

                    <div class="sv-workflow-step">

                        <div class="sv-step-icon blue">

                            <i class="fa-solid fa-shield-halved"></i>

                        </div>

                        <div>

                            <h4>Complaint Verified</h4>

                            <p>Administrator reviews the complaint.</p>

                        </div>

                    </div>

                    <div class="sv-workflow-step">

                        <div class="sv-step-icon purple">

                            <i class="fa-solid fa-user-gear"></i>

                        </div>

                        <div>

                            <h4>Officer Assigned</h4>

                            <p>Complaint is assigned to an officer.</p>

                        </div>

                    </div>

                    <div class="sv-workflow-step">

                        <div class="sv-step-icon cyan">

                            <i class="fa-solid fa-screwdriver-wrench"></i>

                        </div>

                        <div>

                            <h4>Work In Progress</h4>

                            <p>Officer works on the reported issue.</p>

                        </div>

                    </div>

                    <div class="sv-workflow-step">

                        <div class="sv-step-icon green">

                            <i class="fa-solid fa-circle-check"></i>

                        </div>

                        <div>

                            <h4>Complaint Resolved</h4>

                            <p>Resolution details are provided.</p>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </section>

    <!-- ========================================
         CALL TO ACTION
    ========================================= -->

    <section class="sv-cta-section">

        <div class="sc-container">

            <div class="sv-cta">

                <div class="sv-cta-decoration"></div>

                <div class="sv-cta-content">

                    <span class="sv-cta-label">

                        <i class="fa-solid fa-hand-holding-heart"></i>

                        MAKE A DIFFERENCE

                    </span>

                    <h2>See a Problem? Report It.</h2>

                    <p>

                        Every complaint can contribute to
                        a better community. Take the first
                        step towards improving your city.

                    </p>

                    <div class="sv-cta-buttons">

                        <?php if (!$serviceLoggedIn || $serviceIsCitizen): ?>

                            <a href="<?= serviceE($serviceReportUrl) ?>"
                               class="sv-btn-white">

                                <i class="fa-solid fa-file-circle-plus"></i>

                                Report a Problem

                            </a>

                        <?php endif; ?>

                        <a href="<?= serviceE($serviceActionUrl) ?>"
                           class="sv-btn-transparent">

                            <?= serviceE($serviceActionText) ?>

                            <i class="fa-solid fa-arrow-right"></i>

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

<!-- Services JavaScript -->

<script src="<?= BASE_URL ?>assets/js/services.js"></script>

</body>

</html>
