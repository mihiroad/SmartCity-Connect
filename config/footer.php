<?php

require_once __DIR__ . '/config.php';

// ========================================
// FOOTER CONFIGURATION
// ========================================

$footerRole = $_SESSION['role'] ?? '';

$footerDashboards = [
    'citizen' => 'citizen/dashboard.php',
    'officer' => 'officer/dashboard.php',
    'admin'   => 'admin/dashboard.php'
];

$footerLoggedIn =
    !empty($_SESSION['user_id']) &&
    isset($footerDashboards[$footerRole]);

$footerIsCitizen =
    $footerLoggedIn &&
    $footerRole === 'citizen';

// ========================================
// CITIZEN SERVICE LINKS
// ========================================

$footerReportUrl = $footerIsCitizen
    ? BASE_URL . 'citizen/report-complaint.php'
    : BASE_URL . 'login.php';

$footerTrackUrl = $footerIsCitizen
    ? BASE_URL . 'citizen/track-complaint.php'
    : BASE_URL . 'login.php';

$footerComplaintsUrl = $footerIsCitizen
    ? BASE_URL . 'citizen/my-complaints.php'
    : BASE_URL . 'login.php';

$footerAccountUrl = $footerLoggedIn
    ? BASE_URL . $footerDashboards[$footerRole]
    : BASE_URL . 'register.php';

?>

<!-- ========================================
     CALL TO ACTION SECTION
======================================== -->

<section class="sc-footer-cta">

    <div class="sc-footer-cta-container">

        <div class="sc-footer-cta-content">

            <div class="sc-footer-cta-icon">

                <i class="fa-solid fa-hand-holding-heart"></i>

            </div>

            <div>

                <span class="sc-footer-cta-label">

                    MAKE A DIFFERENCE

                </span>

                <h2>
                    Together, We Can Build a Better City.
                </h2>

                <p>
                    Your voice matters. Take the first step
                    towards a cleaner, safer and smarter community.
                </p>

            </div>

        </div>

        <?php if ($footerLoggedIn && !$footerIsCitizen): ?>

            <a href="<?= $footerAccountUrl ?>"
               class="sc-footer-cta-btn">

                Go to Dashboard

                <i class="fa-solid fa-arrow-right"></i>

            </a>

        <?php else: ?>

            <a href="<?= $footerReportUrl ?>"
               class="sc-footer-cta-btn">

                Report a Problem

                <i class="fa-solid fa-arrow-right"></i>

            </a>

        <?php endif; ?>

    </div>

</section>

<!-- ========================================
     MAIN FOOTER
======================================== -->

<footer class="sc-footer">

    <div class="sc-footer-container">

        <div class="sc-footer-grid">

            <!-- ========================================
                 COLUMN 1 - ABOUT WEBSITE
            ========================================= -->

            <div class="sc-footer-column sc-footer-about">

                <a href="<?= BASE_URL ?>index.php"
                   class="sc-footer-brand">

                    <div class="sc-footer-brand-icon">

                        <i class="fa-solid fa-city"></i>

                    </div>

                    <div class="sc-footer-brand-text">

                        <h2>
                            SmartCity<span>Connect</span>
                        </h2>

                        <small>
                            Smarter Cities. Better Living.
                        </small>

                    </div>

                </a>

                <p class="sc-footer-description">

                    SmartCity Connect is a digital citizen
                    problem reporting platform that connects
                    citizens with city authorities to resolve
                    civic issues efficiently and transparently.

                </p>

                <div class="sc-footer-tagline">

                    <i class="fa-solid fa-leaf"></i>

                    <span>
                        Building sustainable communities.
                    </span>

                </div>

                <div class="sc-footer-features">

                    <span>

                        <i class="fa-solid fa-shield-halved"></i>

                        Secure Access

                    </span>

                    <span>

                        <i class="fa-solid fa-users"></i>

                        Citizen First

                    </span>

                </div>

            </div>

            <!-- ========================================
                 COLUMN 2 - QUICK LINKS
            ========================================= -->

            <div class="sc-footer-column">

                <h3 class="sc-footer-title">

                    Quick Links

                </h3>

                <ul class="sc-footer-links">

                    <li>

                        <a href="<?= BASE_URL ?>index.php">

                            <i class="fa-solid fa-chevron-right"></i>

                            Home

                        </a>

                    </li>

                    <li>

                        <a href="<?= BASE_URL ?>about.php">

                            <i class="fa-solid fa-chevron-right"></i>

                            About Us

                        </a>

                    </li>

                    <li>

                        <a href="<?= BASE_URL ?>services.php">

                            <i class="fa-solid fa-chevron-right"></i>

                            Our Services

                        </a>

                    </li>

                    <li>

                        <a href="<?= BASE_URL ?>contact.php">

                            <i class="fa-solid fa-chevron-right"></i>

                            Contact Us

                        </a>

                    </li>

                    <li>
                        <a href="<?= BASE_URL ?>how-it-works.php">
                             <i class="fa-solid fa-chevron-right"></i>
    How It Works
</a>

        </li>

                    <li>

                        <a href="<?= $footerLoggedIn
                            ? $footerAccountUrl
                            : BASE_URL . 'login.php' ?>">

                            <i class="fa-solid fa-chevron-right"></i>

                            <?= $footerLoggedIn
                                ? 'My Dashboard'
                                : 'Account Login' ?>

                        </a>

                    </li>

                </ul>

            </div>

            <!-- ========================================
                 COLUMN 3 - CITIZEN SERVICES
            ========================================= -->

            <div class="sc-footer-column">

                <h3 class="sc-footer-title">

                    Citizen Services

                </h3>

                <ul class="sc-footer-links">

                    <?php if (!$footerLoggedIn || $footerIsCitizen): ?>

                        <li>

                            <a href="<?= $footerReportUrl ?>">

                                <i class="fa-solid fa-chevron-right"></i>

                                Report a Problem

                            </a>

                        </li>

                        <li>

                            <a href="<?= $footerTrackUrl ?>">

                                <i class="fa-solid fa-chevron-right"></i>

                                Track Complaint

                            </a>

                        </li>

                        <li>

                            <a href="<?= $footerComplaintsUrl ?>">

                                <i class="fa-solid fa-chevron-right"></i>

                                My Complaints

                            </a>

                        </li>

                    <?php else: ?>

                        <li>

                            <a href="<?= $footerAccountUrl ?>">

                                <i class="fa-solid fa-chevron-right"></i>

                                Manage Complaints

                            </a>

                        </li>

                    <?php endif; ?>

                    <?php if ($footerLoggedIn): ?>

                        <li>

                            <a href="<?= BASE_URL ?>notifications.php">

                                <i class="fa-solid fa-chevron-right"></i>

                                Notifications

                            </a>

                        </li>

                        <li>

                            <a href="<?= BASE_URL . $footerRole ?>/profile.php">

                                <i class="fa-solid fa-chevron-right"></i>

                                My Profile

                            </a>

                        </li>

                    <?php else: ?>

                        <li>

                            <a href="<?= BASE_URL ?>register.php">

                                <i class="fa-solid fa-chevron-right"></i>

                                Citizen Registration

                            </a>

                        </li>

                    <?php endif; ?>

                    <li>

                        <a href="<?= BASE_URL ?>contact.php">

                            <i class="fa-solid fa-chevron-right"></i>

                            Help & Support

                        </a>

                    </li>

                </ul>

            </div>

            <!-- ========================================
                 COLUMN 4 - CONTACT INFORMATION
            ========================================= -->

            <div class="sc-footer-column">

                <h3 class="sc-footer-title">

                    Get in Touch

                </h3>

                <div class="sc-footer-contact">

                    <a href="<?= BASE_URL ?>contact.php"
                       class="sc-footer-contact-item">

                        <div class="sc-footer-contact-icon">

                            <i class="fa-regular fa-envelope"></i>

                        </div>

                        <div>

                            <strong>Contact Support</strong>

                            <span>
                                Send us your questions
                            </span>

                        </div>

                    </a>

                    <a href="<?= BASE_URL ?>index.php"
                       class="sc-footer-contact-item">

                        <div class="sc-footer-contact-icon">

                            <i class="fa-solid fa-globe"></i>

                        </div>

                        <div>

                            <strong>Online Citizen Portal</strong>

                            <span>
                                Submit complaints anytime
                            </span>

                        </div>

                    </a>

                </div>

                <div class="sc-footer-mission">

                    <div class="sc-footer-mission-heading">

                        <i class="fa-solid fa-leaf"></i>

                        <h4>Our Mission</h4>

                    </div>

                    <p>

                        Cleaner streets. Safer communities.
                        Better cities for everyone.

                    </p>

                </div>

            </div>

        </div>

        <!-- ========================================
             FOOTER BOTTOM
        ========================================= -->

        <div class="sc-footer-bottom">

            <p>

                &copy; <?= date('Y') ?>

                <a href="<?= BASE_URL ?>index.php">

                    SmartCity Connect

                </a>

                . All rights reserved.

            </p>

            <div class="sc-footer-bottom-right">

                <span>

                    Made for a Better Tomorrow

                    <i class="fa-solid fa-heart"></i>

                </span>

            </div>

        </div>

    </div>

</footer>

<!-- ========================================
     BACK TO TOP BUTTON
======================================== -->

<button type="button"
        class="sc-back-to-top"
        id="scBackToTop"
        title="Back to top"
        aria-label="Back to top"
        hidden>

    <i class="fa-solid fa-arrow-up"></i>

</button>