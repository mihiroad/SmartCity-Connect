<?php

require_once __DIR__ . '/../../includes/auth.php';

requireRole('admin');

$currentPage = basename($_SERVER['PHP_SELF']);

$adminMenu = [

    'OVERVIEW' => [

        [
            'title' => 'Dashboard',
            'icon' => 'fa-gauge-high',
            'url' => 'admin/dashboard.php',
            'pages' => ['dashboard.php']
        ]

    ],

    'COMPLAINT MANAGEMENT' => [

        [
            'title' => 'Manage Complaints',
            'icon' => 'fa-file-circle-exclamation',
            'url' => 'admin/manage_complaints.php',
            'pages' => [
                'manage_complaints.php',
                'view_complaint.php',
                'assign_complaint.php'
            ]
        ],

        [
            'title' => 'Manage Categories',
            'icon' => 'fa-layer-group',
            'url' => 'admin/manage_categories.php',
            'pages' => ['manage_categories.php']
        ],

        [
            'title' => 'Manage Departments',
            'icon' => 'fa-building',
            'url' => 'admin/manage_departments.php',
            'pages' => ['manage_departments.php']
        ]

    ],

    'USER MANAGEMENT' => [

        [
            'title' => 'Manage Citizens',
            'icon' => 'fa-users',
            'url' => 'admin/manage_citizens.php',
            'pages' => ['manage_citizens.php']
        ],

        [
            'title' => 'Manage Officers',
            'icon' => 'fa-user-shield',
            'url' => 'admin/manage_officers.php',
            'pages' => [
                'manage_officers.php',
                'add_officer.php',
                'edit_officer.php'
            ]
        ]

    ],

    'REPORTS & ANALYTICS' => [

        [
            'title' => 'Reports & Analytics',
            'icon' => 'fa-chart-column',
            'url' => 'admin/reports.php',
            'pages' => ['reports.php']
        ],

        [
            'title' => 'Officer Performance',
            'icon' => 'fa-chart-line',
            'url' => 'admin/officer_performance.php',
            'pages' => ['officer_performance.php']
        ],

        [
            'title' => 'Manage Feedback',
            'icon' => 'fa-star-half-stroke',
            'url' => 'admin/manage_feedback.php',
            'pages' => ['manage_feedback.php']
        ],

        [
            'title' => 'Activity Logs',
            'icon' => 'fa-clock-rotate-left',
            'url' => 'admin/activity_logs.php',
            'pages' => ['activity_logs.php']
        ]

    ],

    'COMMUNICATION' => [

        [
            'title' => 'Contact Messages',
            'icon' => 'fa-envelope',
            'url' => 'admin/manage_messages.php',
            'pages' => ['manage_messages.php']
        ],

        [
            'title' => 'Notifications',
            'icon' => 'fa-bell',
            'url' => 'notifications.php',
            'pages' => ['notifications.php']
        ]

    ],

    'ACCOUNT' => [

        [
            'title' => 'My Profile',
            'icon' => 'fa-user-gear',
            'url' => 'admin/profile.php',
            'pages' => ['profile.php']
        ]

    ]

];

?>

<aside class="sidebar" id="adminSidebar">

    <!-- Sidebar Brand -->

    <a href="<?= BASE_URL ?>admin/dashboard.php"
       class="sidebar-brand">

        <div class="brand-icon">
            <i class="fa-solid fa-city"></i>
        </div>

        <div class="admin-brand-text">

            <h2>
                Smart<span>City</span>
            </h2>

            <small>ADMIN PANEL</small>

        </div>

    </a>


    <!-- Sidebar Navigation -->

    <nav class="sidebar-menu"
         aria-label="Admin navigation">

        <?php foreach ($adminMenu as $label => $items): ?>

            <div class="admin-menu-group">

                <p class="menu-label">
                    <?= htmlspecialchars(
                        $label,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </p>

                <?php foreach ($items as $item): ?>

                    <?php
                    $isActive = in_array(
                        $currentPage,
                        $item['pages'],
                        true
                    );
                    ?>

                    <a href="<?= BASE_URL . $item['url'] ?>"
                       class="menu-link <?= $isActive ? 'active' : '' ?>"
                       <?= $isActive ? 'aria-current="page"' : '' ?>>

                        <i class="fa-solid <?= $item['icon'] ?>"
                           aria-hidden="true"></i>

                        <span>
                            <?= htmlspecialchars(
                                $item['title'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </span>

                        <?php if ($isActive): ?>

                            <span class="admin-active-dot"></span>

                        <?php endif; ?>

                    </a>

                <?php endforeach; ?>

            </div>

        <?php endforeach; ?>

    </nav>


    <!-- Sidebar Bottom -->

    <div class="sidebar-bottom">

        <div class="admin-sidebar-info">

            <div class="admin-sidebar-info-icon">
                <i class="fa-solid fa-shield-halved"></i>
            </div>

            <div>
                <strong>Administration</strong>
                <small>System Management</small>
            </div>

        </div>

        <a href="<?= BASE_URL ?>index.php"
           class="menu-link">

            <i class="fa-solid fa-globe"></i>
            <span>Visit Website</span>

        </a>

        <a href="<?= BASE_URL ?>logout.php"
           class="menu-link logout-link">

            <i class="fa-solid fa-right-from-bracket"></i>
            <span>Logout</span>

        </a>

    </div>

</aside>