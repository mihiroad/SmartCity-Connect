<?php

require_once __DIR__ . '/config.php';

// ========================================
// NAVIGATION CONFIGURATION
// ========================================

$publicNavRole = $_SESSION['role'] ?? '';

$publicNavDashboards = [
    'citizen' => 'citizen/dashboard.php',
    'officer' => 'officer/dashboard.php',
    'admin'   => 'admin/dashboard.php'
];

$publicNavLoggedIn =
    !empty($_SESSION['user_id']) &&
    isset($publicNavDashboards[$publicNavRole]);

$publicNavCurrentPage = basename(
    $_SERVER['SCRIPT_NAME']
);

$publicNavLinks = [
    'index.php'        => 'Home',
    'about.php'        => 'About Us',
    'services.php'     => 'Services',
    'how-it-works.php' => 'How It Works',
    'contact.php'      => 'Contact'
];

?>

<header class="sc-header">

    <!-- Top Information Bar -->

    <div class="sc-topbar">

        <div class="sc-topbar-container">

            <div class="sc-topbar-left">

                <i class="fa-solid fa-city"></i>

                <span>
                    Citizen Problem Reporting Portal
                </span>

            </div>

            <div class="sc-topbar-right">

                <i class="fa-solid fa-leaf"></i>

                <span>
                    Building Better Communities
                </span>

            </div>

        </div>

    </div>

    <!-- Main Navigation -->

    <nav class="sc-navbar"
         aria-label="Main navigation">

        <!-- Brand Logo -->

        <a href="<?= BASE_URL ?>index.php"
           class="sc-brand">

            <div class="sc-brand-icon">

                <i class="fa-solid fa-city"></i>

            </div>

            <div class="sc-brand-text">

                <h2>
                    SmartCity<span>Connect</span>
                </h2>

                <small>
                    Smarter Cities. Better Living.
                </small>

            </div>

        </a>

        <!-- Mobile Menu Toggle -->

        <button type="button"
                class="sc-menu-toggle"
                id="scMenuToggle"
                aria-label="Open navigation"
                aria-controls="scNavMenu"
                aria-expanded="false">

            <i class="fa-solid fa-bars"></i>

        </button>

        <!-- Navigation Menu -->

        <div class="sc-nav-menu" id="scNavMenu">

            <div class="sc-nav-links">

                <?php foreach (
                    $publicNavLinks as $navPage => $navLabel
                ): ?>

                    <a href="<?= BASE_URL . $navPage ?>"
                       class="sc-nav-link <?= $publicNavCurrentPage === $navPage
                           ? 'active'
                           : '' ?>"
                       <?= $publicNavCurrentPage === $navPage
                           ? 'aria-current="page"'
                           : '' ?>>

                        <?= htmlspecialchars(
                            $navLabel,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>

                    </a>

                <?php endforeach; ?>

            </div>

            <!-- Authentication Buttons -->

            <div class="sc-nav-actions">

                <?php if ($publicNavLoggedIn): ?>

                    <a href="<?= BASE_URL . $publicNavDashboards[$publicNavRole] ?>"
                       class="sc-nav-primary">

                        <i class="fa-solid fa-table-columns"></i>

                        Dashboard

                    </a>

                    <a href="<?= BASE_URL ?>logout.php"
                       class="sc-nav-logout">

                        <i class="fa-solid fa-right-from-bracket"></i>

                        Logout

                    </a>

                <?php else: ?>

                    <a href="<?= BASE_URL ?>login.php"
                       class="sc-nav-login">

                        <i class="fa-regular fa-user"></i>

                        Login

                    </a>

                    <a href="<?= BASE_URL ?>register.php"
                       class="sc-nav-primary">

                        Get Started

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                <?php endif; ?>

            </div>

        </div>

    </nav>

</header>