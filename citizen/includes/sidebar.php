<?php

require_once __DIR__ . '/../../includes/auth.php';

requireRole('citizen');

$currentPage = basename($_SERVER['PHP_SELF']);

$citizenName = $_SESSION['name'] ?? 'Citizen';

$citizenInitial = strtoupper(
    substr($citizenName, 0, 1)
);

?>

<!-- Sidebar Overlay -->

<div class="citizen-sidebar-overlay"
     id="citizenSidebarOverlay">
</div>

<!-- Citizen Sidebar -->

<aside class="citizen-sidebar" id="citizenSidebar">

    <!-- Brand -->

    <div class="citizen-sidebar-brand">

        <a href="<?= BASE_URL ?>citizen/dashboard.php"
           class="citizen-brand-link">

            <div class="citizen-brand-icon">
                <i class="fa-solid fa-city"></i>
            </div>

            <div class="citizen-brand-text">
                <h2>SmartCity<span>Connect</span></h2>
                <p>CITIZEN PANEL</p>
            </div>

        </a>

        <button type="button"
                class="citizen-sidebar-close"
                id="citizenSidebarClose"
                aria-label="Close sidebar">

            <i class="fa-solid fa-xmark"></i>

        </button>

    </div>

    <!-- Citizen Account -->

    <div class="citizen-sidebar-user">

        <div class="citizen-user-avatar">

            <?= htmlspecialchars(
                $citizenInitial,
                ENT_QUOTES,
                'UTF-8'
            ) ?>

        </div>

        <div class="citizen-user-info">

            <h4>
                <?= htmlspecialchars(
                    $citizenName,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </h4>

            <span>
                <i class="fa-solid fa-circle"></i>
                Citizen Account
            </span>

        </div>

    </div>

    <!-- Sidebar Navigation -->

    <nav class="citizen-sidebar-nav">

        <div class="citizen-menu-label">
            MAIN MENU
        </div>

        <!-- Dashboard -->

        <a href="<?= BASE_URL ?>citizen/dashboard.php"
           class="citizen-menu-link
           <?= $currentPage === 'dashboard.php'
               ? 'active' : '' ?>">

            <i class="fa-solid fa-table-columns"></i>

            <span>Dashboard</span>

        </a>

        <!-- Report Complaint -->

        <a href="<?= BASE_URL ?>citizen/report-complaint.php"
           class="citizen-menu-link
           <?= $currentPage === 'report-complaint.php'
               ? 'active' : '' ?>">

            <i class="fa-solid fa-circle-plus"></i>

            <span>Report Complaint</span>

        </a>

        <!-- My Complaints -->

        <a href="<?= BASE_URL ?>citizen/my-complaints.php"
           class="citizen-menu-link
           <?= in_array($currentPage, [
               'my-complaints.php',
               'view-complaint.php',
               'complaint-feedback.php'
           ], true) ? 'active' : '' ?>">

            <i class="fa-solid fa-clipboard-list"></i>

            <span>My Complaints</span>

        </a>

        <!-- Track Complaint -->

        <a href="<?= BASE_URL ?>citizen/track-complaint.php"
           class="citizen-menu-link
           <?= $currentPage === 'track-complaint.php'
               ? 'active' : '' ?>">

            <i class="fa-solid fa-location-crosshairs"></i>

            <span>Track Complaint</span>

        </a>

        <!-- Notifications -->

        <a href="<?= BASE_URL ?>notifications.php"
           class="citizen-menu-link
           <?= $currentPage === 'notifications.php'
               ? 'active' : '' ?>">

            <i class="fa-solid fa-bell"></i>

            <span>Notifications</span>

        </a>

        <!-- Account Section -->

        <div class="citizen-menu-label">
            ACCOUNT
        </div>

        <!-- My Profile -->

        <a href="<?= BASE_URL ?>citizen/profile.php"
           class="citizen-menu-link
           <?= $currentPage === 'profile.php'
               ? 'active' : '' ?>">

            <i class="fa-solid fa-user-gear"></i>

            <span>My Profile</span>

        </a>

        <!-- Visit Website -->

        <a href="<?= BASE_URL ?>index.php"
           class="citizen-menu-link">

            <i class="fa-solid fa-globe"></i>

            <span>Visit Website</span>

        </a>

        <!-- Logout -->

        <a href="<?= BASE_URL ?>logout.php"
           class="citizen-menu-link citizen-logout-link">

            <i class="fa-solid fa-right-from-bracket"></i>

            <span>Logout</span>

        </a>

    </nav>

    <!-- Sidebar Bottom -->

    <div class="citizen-sidebar-bottom">

        <div class="citizen-help-card">

            <div class="citizen-help-icon">
                <i class="fa-solid fa-headset"></i>
            </div>

            <h4>Need Help?</h4>

            <p>
                We are here to help you build a better city.
            </p>

            <a href="<?= BASE_URL ?>contact.php">
                Contact Support
                <i class="fa-solid fa-arrow-right"></i>
            </a>

        </div>

        <div class="citizen-sidebar-footer">

            <p>
                &copy; <?= date('Y') ?> SmartCity Connect
            </p>

            <span>Citizen Portal</span>

        </div>

    </div>

</aside>