<?php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/notification-helper.php';

requireRole('citizen');

// ========================================
// CITIZEN INFORMATION
// ========================================

$headerCitizenId = (int) $_SESSION['user_id'];

$headerCitizenName = $_SESSION['name'] ?? 'Citizen';

$headerCitizenInitial = strtoupper(
    substr($headerCitizenName, 0, 1)
);

// ========================================
// UNREAD NOTIFICATIONS
// ========================================

$headerUnreadCount = getUnreadNotificationCount(
    $pdo,
    $headerCitizenId
);

// ========================================
// CURRENT PAGE
// ========================================

$headerCurrentPage = basename($_SERVER['PHP_SELF']);

// ========================================
// PAGE TITLES
// ========================================

$citizenPageTitles = [

    'dashboard.php' => [
        'title' => 'Dashboard',
        'subtitle' => 'Welcome to your citizen portal'
    ],

    'report-complaint.php' => [
        'title' => 'Report Complaint',
        'subtitle' => 'Report a problem in your city'
    ],

    'my-complaints.php' => [
        'title' => 'My Complaints',
        'subtitle' => 'View and manage your reported problems'
    ],

    'track-complaint.php' => [
        'title' => 'Track Complaint',
        'subtitle' => 'Track the progress of your complaint'
    ],

    'view-complaint.php' => [
        'title' => 'Complaint Details',
        'subtitle' => 'View complete complaint information'
    ],

    'complaint-feedback.php' => [
        'title' => 'Complaint Feedback',
        'subtitle' => 'Share your experience with our services'
    ],

    'notifications.php' => [
        'title' => 'Notifications',
        'subtitle' => 'Stay updated with your complaint activities'
    ],

    'profile.php' => [
        'title' => 'My Profile',
        'subtitle' => 'Manage your personal information'
    ]

];

$headerPageTitle = $citizenPageTitles[$headerCurrentPage]['title']
    ?? 'Citizen Portal';

$headerPageSubtitle = $citizenPageTitles[$headerCurrentPage]['subtitle']
    ?? 'SmartCity Connect';

?>

<!-- Citizen Header -->

<header class="citizen-topbar">

    <!-- Header Left -->

    <div class="citizen-topbar-left">

        <!-- Mobile Menu Button -->

        <button type="button"
                class="citizen-menu-toggle"
                id="citizenMenuToggle"
                aria-label="Open sidebar"
                aria-controls="citizenSidebar"
                aria-expanded="false">

            <i class="fa-solid fa-bars"></i>

        </button>

        <!-- Page Title -->

        <div class="citizen-page-heading">

            <h1>
                <?= htmlspecialchars(
                    $headerPageTitle,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </h1>

            <p>
                <?= htmlspecialchars(
                    $headerPageSubtitle,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </p>

        </div>

    </div>

    <!-- Header Right -->

    <div class="citizen-topbar-right">

        <!-- Report Complaint Button -->

        <a href="<?= BASE_URL ?>citizen/report-complaint.php"
           class="citizen-header-report-btn">

            <i class="fa-solid fa-plus"></i>

            <span>Report Problem</span>

        </a>

        <!-- Notification Bell -->

        <a href="<?= BASE_URL ?>notifications.php"
           class="citizen-notification-btn"
           title="Notifications"
           aria-label="Notifications">

            <i class="fa-regular fa-bell"></i>

            <?php if ($headerUnreadCount > 0): ?>

                <span class="citizen-notification-count">

                    <?= $headerUnreadCount > 99
                        ? '99+'
                        : (int) $headerUnreadCount ?>

                </span>

            <?php endif; ?>

        </a>

        <!-- Header Divider -->

        <div class="citizen-header-divider"></div>

        <!-- Citizen Profile -->

        <div class="citizen-header-profile">

            <button type="button"
                    class="citizen-profile-toggle"
                    id="citizenProfileToggle"
                    aria-label="Account menu"
                    aria-controls="citizenProfileDropdown"
                    aria-expanded="false">

                <!-- Avatar -->

                <div class="citizen-header-avatar">

                    <?= htmlspecialchars(
                        $headerCitizenInitial,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                </div>

                <!-- Citizen Name -->

                <div class="citizen-header-user-info">

                    <h4>

                        <?= htmlspecialchars(
                            $headerCitizenName,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>

                    </h4>

                    <span>Citizen</span>

                </div>

                <i class="fa-solid fa-chevron-down
                          citizen-profile-arrow"></i>

            </button>

            <!-- Profile Dropdown -->

            <div class="citizen-profile-dropdown"
                 id="citizenProfileDropdown"
                 hidden>

                <div class="citizen-dropdown-heading">

                    <strong>

                        <?= htmlspecialchars(
                            $headerCitizenName,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>

                    </strong>

                    <span>Citizen Account</span>

                </div>

                <div class="citizen-dropdown-divider"></div>

                <a href="<?= BASE_URL ?>citizen/profile.php">

                    <i class="fa-regular fa-user"></i>

                    <span>My Profile</span>

                </a>

                <a href="<?= BASE_URL ?>notifications.php">

                    <i class="fa-regular fa-bell"></i>

                    <span>Notifications</span>

                </a>

                <a href="<?= BASE_URL ?>index.php">

                    <i class="fa-solid fa-globe"></i>

                    <span>Visit Website</span>

                </a>

                <div class="citizen-dropdown-divider"></div>

                <a href="<?= BASE_URL ?>logout.php"
                   class="citizen-dropdown-logout">

                    <i class="fa-solid fa-right-from-bracket"></i>

                    <span>Logout</span>

                </a>

            </div>

        </div>

    </div>

</header>