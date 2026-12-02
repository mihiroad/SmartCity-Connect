<?php

require_once __DIR__ . '/../../includes/auth.php';

requireRole('officer');

$officerCurrentPage = basename($_SERVER['PHP_SELF']);

$sidebarOfficerName = $_SESSION['name'] ?? 'Officer';

$sidebarOfficerInitial = strtoupper(
    substr($sidebarOfficerName, 0, 1)
);

?>

<!-- Mobile Sidebar Overlay -->

<div class="officer-sidebar-overlay"
     id="officerSidebarOverlay">
</div>

<!-- Officer Sidebar -->

<aside class="officer-sidebar" id="officerSidebar">

    <!-- Sidebar Brand -->

    <div class="officer-sidebar-brand">

        <a href="<?= BASE_URL ?>officer/dashboard.php"
           class="officer-brand-link">

            <div class="officer-brand-icon">

                <i class="fa-solid fa-city"></i>

            </div>

            <div class="officer-brand-text">

                <h2>SmartCity<span>Connect</span></h2>

                <p>OFFICER PANEL</p>

            </div>

        </a>

        <button type="button"
                class="officer-sidebar-close"
                id="officerSidebarClose"
                aria-label="Close sidebar">

            <i class="fa-solid fa-xmark"></i>

        </button>

    </div>

    <!-- Officer Account -->

    <div class="officer-sidebar-user">

        <div class="officer-user-avatar">

            <?= htmlspecialchars(
                $sidebarOfficerInitial,
                ENT_QUOTES,
                'UTF-8'
            ) ?>

        </div>

        <div class="officer-user-info">

            <h4>

                <?= htmlspecialchars(
                    $sidebarOfficerName,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>

            </h4>

            <span>

                <i class="fa-solid fa-circle"></i>

                Officer Account

            </span>

        </div>

    </div>

    <!-- Sidebar Navigation -->

    <nav class="officer-sidebar-nav">

        <div class="officer-menu-label">

            MAIN MENU

        </div>

        <!-- Dashboard -->

        <a href="<?= BASE_URL ?>officer/dashboard.php"
           class="officer-menu-link <?= $officerCurrentPage === 'dashboard.php' ? 'active' : '' ?>">

            <i class="fa-solid fa-table-columns"></i>

            <span>Dashboard</span>

        </a>

        <!-- Assigned Complaints -->

        <a href="<?= BASE_URL ?>officer/complaints.php"
           class="officer-menu-link <?= in_array($officerCurrentPage, ['complaints.php', 'view-complaint.php'], true) ? 'active' : '' ?>">

            <i class="fa-solid fa-clipboard-list"></i>

            <span>My Complaints</span>

        </a>

        <!-- Notifications -->

        <a href="<?= BASE_URL ?>notifications.php"
           class="officer-menu-link <?= $officerCurrentPage === 'notifications.php' ? 'active' : '' ?>">

            <i class="fa-solid fa-bell"></i>

            <span>Notifications</span>

        </a>

        <!-- Account Section -->

        <div class="officer-menu-label">

            ACCOUNT

        </div>

        <!-- My Profile -->

        <a href="<?= BASE_URL ?>officer/profile.php"
           class="officer-menu-link <?= $officerCurrentPage === 'profile.php' ? 'active' : '' ?>">

            <i class="fa-solid fa-user-gear"></i>

            <span>My Profile</span>

        </a>

        <!-- Visit Website -->

        <a href="<?= BASE_URL ?>index.php"
           class="officer-menu-link">

            <i class="fa-solid fa-globe"></i>

            <span>Visit Website</span>

        </a>

        <!-- Logout -->

        <a href="<?= BASE_URL ?>logout.php"
           class="officer-menu-link officer-logout-link">

            <i class="fa-solid fa-right-from-bracket"></i>

            <span>Logout</span>

        </a>

    </nav>

    <!-- Sidebar Bottom -->

    <div class="officer-sidebar-bottom">

        <div class="officer-help-card">

            <div class="officer-help-icon">

                <i class="fa-solid fa-shield-halved"></i>

            </div>

            <h4>Build a Better City</h4>

            <p>
                Manage assigned complaints and help
                create a cleaner, safer and smarter city.
            </p>

            <a href="<?= BASE_URL ?>officer/complaints.php">

                View Assigned Tasks

                <i class="fa-solid fa-arrow-right"></i>

            </a>

        </div>

        <!-- Sidebar Footer -->

        <div class="officer-sidebar-footer">

            <p>

                &copy; <?= date('Y') ?> SmartCity Connect

            </p>

            <span>Officer Portal</span>

        </div>

    </div>

</aside>