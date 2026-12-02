<?php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/notification-helper.php';

requireRole('admin');

$adminHeaderPage = basename($_SERVER['PHP_SELF']);

$adminHeaderName = $_SESSION['name'] ?? 'Admin';

$adminHeaderUnread = getUnreadNotificationCount(
    $pdo,
    (int) $_SESSION['user_id']
);


// ========================================
// PAGE TITLES
// ========================================

$adminHeaderPages = [

    'dashboard.php' => [
        'Dashboard',
        'Overview of city management'
    ],

    'manage_complaints.php' => [
        'Manage Complaints',
        'Monitor and manage citizen complaints'
    ],

    'view_complaint.php' => [
        'Complaint Details',
        'Review complaint information and assignment'
    ],

    'manage_citizens.php' => [
        'Manage Citizens',
        'Manage registered citizen accounts'
    ],

    'manage_officers.php' => [
        'Manage Officers',
        'Manage city officers and their assignments'
    ],

    'add_officer.php' => [
        'Add Officer',
        'Create a new officer account'
    ],

    'edit_officer.php' => [
        'Edit Officer',
        'Update officer account information'
    ],

    'manage_categories.php' => [
        'Manage Categories',
        'Manage complaint categories'
    ],

    'manage_departments.php' => [
        'Manage Departments',
        'Manage city departments'
    ],

    'manage_messages.php' => [
        'Contact Messages',
        'View and manage citizen messages'
    ],

    'reports.php' => [
        'Reports & Analytics',
        'Monitor complaint statistics and performance'
    ],

    'officer_performance.php' => [
        'Officer Performance',
        'Track officer workload and resolution performance'
    ],

    'manage_feedback.php' => [
        'Manage Feedback',
        'Review citizen ratings and feedback'
    ],

    'activity_logs.php' => [
        'Activity Logs',
        'Monitor administrative activities'
    ],

    'notifications.php' => [
        'Notifications',
        'Stay updated with system notifications'
    ],

    'profile.php' => [
        'My Profile',
        'Manage your administrator account'
    ]

];

$adminHeaderInfo = $adminHeaderPages[$adminHeaderPage]
    ?? ['Admin Panel', 'SmartCity Connect Administration'];

$adminHeaderTitle = $adminHeaderInfo[0];

$adminHeaderDescription = $adminHeaderInfo[1];

$adminHeaderInitial = strtoupper(
    substr(trim($adminHeaderName), 0, 1)
);

?>

<header class="topbar">

    <!-- LEFT SECTION -->

    <div class="topbar-left">

        <button
            type="button"
            class="menu-toggle"
            id="adminMenuToggle"
            aria-label="Toggle sidebar"
            aria-controls="adminSidebar">

            <i class="fa-solid fa-bars"></i>

        </button>

        <div class="admin-page-heading">

            <h3>
                <?= htmlspecialchars(
                    $adminHeaderTitle,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </h3>

            <p>
                <?= htmlspecialchars(
                    $adminHeaderDescription,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </p>

        </div>

    </div>


    <!-- RIGHT SECTION -->

    <div class="admin-header-actions">


        <!-- Visit Website -->

        <a href="<?= BASE_URL ?>index.php"
           class="admin-website-btn"
           title="Visit Website">

            <i class="fa-solid fa-globe"></i>

            <span>Website</span>

        </a>


        <!-- Notifications -->

        <a href="<?= BASE_URL ?>notifications.php"
           class="notification-bell"
           aria-label="Notifications: <?= (int) $adminHeaderUnread ?> unread"
           title="Notifications">

            <i class="fa-regular fa-bell"></i>

            <?php if ($adminHeaderUnread > 0): ?>

                <span class="notification-count">

                    <?= $adminHeaderUnread > 99
                        ? '99+'
                        : (int) $adminHeaderUnread ?>

                </span>

            <?php endif; ?>

        </a>


        <div class="admin-header-divider"></div>


        <!-- Admin Profile Dropdown -->

        <details class="admin-profile-menu"
                 id="adminProfileMenu">

            <summary class="admin-profile-trigger"
                     id="adminProfileToggle">

                <div class="admin-avatar">

                    <?= htmlspecialchars(
                        $adminHeaderInitial ?: 'A',
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                </div>

                <div class="admin-info">

                    <strong>
                        <?= htmlspecialchars(
                            $adminHeaderName,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </strong>

                    <small>Administrator</small>

                </div>

                <i class="fa-solid fa-chevron-down admin-profile-arrow"></i>

            </summary>


            <!-- Dropdown Content -->

            <div class="admin-profile-dropdown"
                 id="adminProfileDropdown">

                <div class="admin-dropdown-heading">

                    <strong>
                        <?= htmlspecialchars(
                            $adminHeaderName,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </strong>

                    <span>Administrator Account</span>

                </div>

                <div class="admin-dropdown-links">

                    <a href="<?= BASE_URL ?>admin/profile.php">

                        <i class="fa-regular fa-user"></i>

                        My Profile

                    </a>

                    <a href="<?= BASE_URL ?>notifications.php">

                        <i class="fa-regular fa-bell"></i>

                        Notifications

                    </a>

                    <a href="<?= BASE_URL ?>index.php">

                        <i class="fa-solid fa-globe"></i>

                        Visit Website

                    </a>

                </div>

                <div class="admin-dropdown-footer">

                    <a href="<?= BASE_URL ?>logout.php"
                       class="admin-dropdown-logout">

                        <i class="fa-solid fa-right-from-bracket"></i>

                        Logout

                    </a>

                </div>

            </div>

        </details>

    </div>

</header>

<script defer src="<?= BASE_URL ?>admin/assets/js/admin-layout.js"></script>