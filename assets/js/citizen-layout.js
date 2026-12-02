document.addEventListener("DOMContentLoaded", function () {

    "use strict";

    // ========================================
    // SIDEBAR ELEMENTS
    // ========================================

    const sidebar = document.getElementById(
        "citizenSidebar"
    );

    const overlay = document.getElementById(
        "citizenSidebarOverlay"
    );

    const menuToggle = document.getElementById(
        "citizenMenuToggle"
    );

    const sidebarClose = document.getElementById(
        "citizenSidebarClose"
    );

    const mobileScreen = window.matchMedia(
        "(max-width: 992px)"
    );

    // ========================================
    // PROFILE DROPDOWN ELEMENTS
    // ========================================

    const profileToggle = document.getElementById(
        "citizenProfileToggle"
    );

    const profileDropdown = document.getElementById(
        "citizenProfileDropdown"
    );

    // ========================================
    // OPEN SIDEBAR
    // ========================================

    function openSidebar() {

        if (!sidebar || !overlay || !mobileScreen.matches) {
            return;
        }

        closeProfileDropdown();

        sidebar.classList.add("open");

        overlay.classList.add("active");

        document.body.classList.add(
            "citizen-sidebar-open"
        );

        if (menuToggle) {
            menuToggle.setAttribute(
                "aria-expanded",
                "true"
            );
        }

        if (sidebarClose) {
            sidebarClose.focus();
        }
    }

    // ========================================
    // CLOSE SIDEBAR
    // ========================================

    function closeSidebar(restoreFocus = false) {

        if (sidebar) {
            sidebar.classList.remove("open");
        }

        if (overlay) {
            overlay.classList.remove("active");
        }

        document.body.classList.remove(
            "citizen-sidebar-open"
        );

        if (menuToggle) {

            menuToggle.setAttribute(
                "aria-expanded",
                "false"
            );

            if (restoreFocus && mobileScreen.matches) {
                menuToggle.focus();
            }
        }
    }

    // ========================================
    // MOBILE MENU TOGGLE
    // ========================================

    if (menuToggle && sidebar) {

        menuToggle.addEventListener(
            "click",
            function () {

                if (sidebar.classList.contains("open")) {

                    closeSidebar(true);

                } else {

                    openSidebar();

                }
            }
        );
    }

    // ========================================
    // CLOSE BUTTON
    // ========================================

    if (sidebarClose) {

        sidebarClose.addEventListener(
            "click",
            function () {
                closeSidebar(true);
            }
        );
    }

    // ========================================
    // OVERLAY CLICK
    // ========================================

    if (overlay) {

        overlay.addEventListener(
            "click",
            function () {
                closeSidebar(true);
            }
        );
    }

    // ========================================
    // SIDEBAR MENU LINKS
    // ========================================

    if (sidebar) {

        const sidebarLinks = sidebar.querySelectorAll(
            ".citizen-menu-link"
        );

        sidebarLinks.forEach(function (link) {

            link.addEventListener("click", function () {

                if (mobileScreen.matches) {

                    closeSidebar();

                }
            });
        });
    }

    // ========================================
    // OPEN PROFILE DROPDOWN
    // ========================================

    function openProfileDropdown() {

        if (!profileDropdown || !profileToggle) {
            return;
        }

        closeSidebar();

        profileDropdown.hidden = false;

        profileToggle.setAttribute(
            "aria-expanded",
            "true"
        );
    }

    // ========================================
    // CLOSE PROFILE DROPDOWN
    // ========================================

    function closeProfileDropdown() {

        if (profileDropdown) {
            profileDropdown.hidden = true;
        }

        if (profileToggle) {

            profileToggle.setAttribute(
                "aria-expanded",
                "false"
            );
        }
    }

    // ========================================
    // PROFILE BUTTON CLICK
    // ========================================

    if (profileToggle && profileDropdown) {

        profileToggle.addEventListener(
            "click",
            function (event) {

                event.stopPropagation();

                if (profileDropdown.hidden) {

                    openProfileDropdown();

                } else {

                    closeProfileDropdown();

                }
            }
        );
    }

    // ========================================
    // OUTSIDE CLICK
    // ========================================

    document.addEventListener(
        "click",
        function (event) {

            if (!profileToggle || !profileDropdown) {
                return;
            }

            if (
                !profileToggle.contains(event.target) &&
                !profileDropdown.contains(event.target)
            ) {

                closeProfileDropdown();

            }
        }
    );

    // ========================================
    // ESCAPE KEY
    // ========================================

    document.addEventListener(
        "keydown",
        function (event) {

            if (event.key !== "Escape") {
                return;
            }

            if (
                sidebar &&
                sidebar.classList.contains("open")
            ) {

                closeSidebar(true);

            }

            if (
                profileDropdown &&
                !profileDropdown.hidden
            ) {

                closeProfileDropdown();

                if (profileToggle) {
                    profileToggle.focus();
                }
            }
        }
    );

    // ========================================
    // RESPONSIVE SCREEN CHANGE
    // ========================================

    function handleScreenChange(event) {

        if (!event.matches) {

            closeSidebar();

        }

        closeProfileDropdown();
    }

    if (typeof mobileScreen.addEventListener === "function") {

        mobileScreen.addEventListener(
            "change",
            handleScreenChange
        );

    } else {

        mobileScreen.addListener(
            handleScreenChange
        );
    }

});