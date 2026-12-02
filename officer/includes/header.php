<?php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/notification-helper.php';

requireRole('officer');

// ========================================
// OFFICER INFORMATION
// ========================================

$headerOfficerId = (int) $_SESSION['user_id'];

$headerOfficerName = $_SESSION['name'] ?? 'Officer';

$headerOfficerInitial = strtoupper(
    substr($headerOfficerName, 0, 1)
);

// ========================================
// UNREAD NOTIFICATIONS
// ========================================

$headerOfficerUnreadCount = getUnreadNotificationCount(
    $pdo,
    $headerOfficerId
);

// ========================================
// DYNAMIC PAGE TITLE
// ========================================

$headerOfficerCurrentPage = basename(
    $_SERVER['PHP_SELF']
);

$officerPageTitles = [

    'dashboard.php' => [
        'title' => 'Dashboard',
        'subtitle' => 'Welcome to your officer portal'
    ],

    'complaints.php' => [
        'title' => 'My Complaints',
        'subtitle' => 'Manage your assigned complaints'
    ],

    'view-complaint.php' => [
        'title' => 'Complaint Details',
        'subtitle' => 'View complaint information and update status'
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

$headerOfficerPageTitle =
    $officerPageTitles[$headerOfficerCurrentPage]['title']
    ?? 'Officer Portal';

$headerOfficerPageSubtitle =
    $officerPageTitles[$headerOfficerCurrentPage]['subtitle']
    ?? 'SmartCity Connect';

?>

<!-- ========================================
     OFFICER HEADER
======================================== -->

<header class="officer-topbar">

    <!-- LEFT SECTION -->

    <div class="officer-topbar-left">

        <!-- Mobile Menu Toggle -->

        <button type="button"
                class="officer-menu-toggle"
                id="officerMenuToggle"
                aria-label="Open sidebar"
                aria-controls="officerSidebar"
                aria-expanded="false">

            <i class="fa-solid fa-bars"></i>

        </button>

        <!-- Dynamic Page Heading -->

        <div class="officer-page-heading">

            <h1>

                <?= htmlspecialchars(
                    $headerOfficerPageTitle,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>

            </h1>

            <p>

                <?= htmlspecialchars(
                    $headerOfficerPageSubtitle,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>

            </p>

        </div>

    </div>

    <!-- RIGHT SECTION -->

    <div class="officer-topbar-right">

        <!-- Assigned Complaints Button -->

        <a href="<?= BASE_URL ?>officer/complaints.php"
           class="officer-header-task-btn">

            <i class="fa-solid fa-clipboard-list"></i>

            <span>Assigned Complaints</span>

        </a>

        <!-- Notification Bell -->

        <a href="<?= BASE_URL ?>notifications.php"
           class="officer-notification-btn"
           title="Notifications"
           aria-label="Notifications">

            <i class="fa-regular fa-bell"></i>

            <?php if ($headerOfficerUnreadCount > 0): ?>

                <span class="officer-notification-count">

                    <?= $headerOfficerUnreadCount > 99
                        ? '99+'
                        : $headerOfficerUnreadCount ?>

                </span>

            <?php endif; ?>

        </a>

        <!-- Header Divider -->

        <div class="officer-header-divider"></div>

        <!-- ========================================
             OFFICER PROFILE
        ========================================= -->

        <div class="officer-header-profile">

            <button type="button"
                    class="officer-profile-toggle"
                    id="officerProfileToggle"
                    aria-label="Account menu"
                    aria-controls="officerProfileDropdown"
                    aria-expanded="false">

                <!-- Officer Avatar -->

                <div class="officer-header-avatar">

                    <?= htmlspecialchars(
                        $headerOfficerInitial,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                </div>

                <!-- Officer Name -->

                <div class="officer-header-user-info">

                    <h4>

                        <?= htmlspecialchars(
                            $headerOfficerName,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>

                    </h4>

                    <span>Officer</span>

                </div>

                <i class="fa-solid fa-chevron-down officer-profile-arrow"></i>

            </button>

            <!-- ========================================
                 PROFILE DROPDOWN
            ========================================= -->

            <div class="officer-profile-dropdown"
                 id="officerProfileDropdown"
                 hidden>

                <div class="officer-dropdown-heading">

                    <strong>

                        <?= htmlspecialchars(
                            $headerOfficerName,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>

                    </strong>

                    <span>Officer Account</span>

                </div>

                <div class="officer-dropdown-divider"></div>

                <!-- My Profile -->

                <a href="<?= BASE_URL ?>officer/profile.php">

                    <i class="fa-regular fa-user"></i>

                    <span>My Profile</span>

                </a>

                <!-- Assigned Complaints -->

                <a href="<?= BASE_URL ?>officer/complaints.php">

                    <i class="fa-solid fa-clipboard-list"></i>

                    <span>My Complaints</span>

                </a>

                <!-- Notifications -->

                <a href="<?= BASE_URL ?>notifications.php">

                    <i class="fa-regular fa-bell"></i>

                    <span>Notifications</span>

                </a>

                <!-- Visit Website -->

                <a href="<?= BASE_URL ?>index.php">

                    <i class="fa-solid fa-globe"></i>

                    <span>Visit Website</span>

                </a>

                <div class="officer-dropdown-divider"></div>

                <!-- Logout -->

                <a href="<?= BASE_URL ?>logout.php"
                   class="officer-dropdown-logout">

                    <i class="fa-solid fa-right-from-bracket"></i>

                    <span>Logout</span>

                </a>

            </div>

        </div>

    </div>

</header>