document.addEventListener("DOMContentLoaded", function () {

    // ========================================
    // SIDEBAR ELEMENTS
    // ========================================

    const sidebar = document.getElementById(
        "officerSidebar"
    );

    const menuToggle = document.getElementById(
        "officerMenuToggle"
    );

    const sidebarClose = document.getElementById(
        "officerSidebarClose"
    );

    const sidebarOverlay = document.getElementById(
        "officerSidebarOverlay"
    );

    const mobileScreen = window.matchMedia(
        "(max-width: 992px)"
    );

    // ========================================
    // PROFILE DROPDOWN ELEMENTS
    // ========================================

    const profileToggle = document.getElementById(
        "officerProfileToggle"
    );

    const profileDropdown = document.getElementById(
        "officerProfileDropdown"
    );

    // ========================================
    // OPEN SIDEBAR
    // ========================================

    function openSidebar() {

        if (!sidebar || !mobileScreen.matches) {
            return;
        }

        closeProfileDropdown();

        sidebar.classList.add("open");

        sidebar.removeAttribute("inert");

        if (sidebarOverlay) {
            sidebarOverlay.classList.add("active");
        }

        document.body.classList.add(
            "officer-sidebar-open"
        );

        if (menuToggle) {

            menuToggle.setAttribute(
                "aria-expanded",
                "true"
            );

            menuToggle.setAttribute(
                "aria-label",
                "Close sidebar"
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

        if (!sidebar) {
            return;
        }

        sidebar.classList.remove("open");

        if (sidebarOverlay) {
            sidebarOverlay.classList.remove("active");
        }

        document.body.classList.remove(
            "officer-sidebar-open"
        );

        if (menuToggle) {

            menuToggle.setAttribute(
                "aria-expanded",
                "false"
            );

            menuToggle.setAttribute(
                "aria-label",
                "Open sidebar"
            );

            if (restoreFocus && mobileScreen.matches) {
                menuToggle.focus();
            }
        }

        if (mobileScreen.matches) {

            sidebar.setAttribute("inert", "");

        } else {

            sidebar.removeAttribute("inert");
        }
    }

    // ========================================
    // SIDEBAR TOGGLE BUTTON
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

    // Close Button

    if (sidebarClose) {

        sidebarClose.addEventListener(
            "click",
            function () {
                closeSidebar(true);
            }
        );
    }

    // Overlay Click

    if (sidebarOverlay) {

        sidebarOverlay.addEventListener(
            "click",
            function () {
                closeSidebar(true);
            }
        );
    }

    // Close Sidebar After Clicking Menu Link

    if (sidebar) {

        const sidebarLinks = sidebar.querySelectorAll(
            ".officer-menu-link"
        );

        sidebarLinks.forEach(function (link) {

            link.addEventListener("click", function () {

                if (mobileScreen.matches) {
                    closeSidebar(true);
                }

            });

        });
    }

    // ========================================
    // RESPONSIVE SCREEN CHANGE
    // ========================================

    function syncSidebar() {

        const focusInsideSidebar =
            sidebar &&
            sidebar.contains(document.activeElement);

        closeSidebar(
            Boolean(focusInsideSidebar)
        );
    }

    mobileScreen.addEventListener(
        "change",
        syncSidebar
    );

    syncSidebar();

    // ========================================
    // OPEN PROFILE DROPDOWN
    // ========================================

    function openProfileDropdown() {

        if (!profileToggle || !profileDropdown) {
            return;
        }

        profileDropdown.hidden = false;

        profileToggle.setAttribute(
            "aria-expanded",
            "true"
        );
    }

    // ========================================
    // CLOSE PROFILE DROPDOWN
    // ========================================

    function closeProfileDropdown(restoreFocus = false) {

        if (!profileToggle || !profileDropdown) {
            return;
        }

        profileDropdown.hidden = true;

        profileToggle.setAttribute(
            "aria-expanded",
            "false"
        );

        if (restoreFocus) {
            profileToggle.focus();
        }
    }

    // ========================================
    // PROFILE BUTTON CLICK
    // ========================================

    if (profileToggle && profileDropdown) {

        profileToggle.addEventListener(
            "click",
            function () {

                if (profileDropdown.hidden) {

                    openProfileDropdown();

                } else {

                    closeProfileDropdown();
                }
            }
        );

        // Close When Clicking Outside

        document.addEventListener(
            "click",
            function (event) {

                const clickedToggle =
                    profileToggle.contains(event.target);

                const clickedDropdown =
                    profileDropdown.contains(event.target);

                if (!clickedToggle && !clickedDropdown) {

                    closeProfileDropdown();
                }
            }
        );

        // Close When Keyboard Focus Leaves

        document.addEventListener(
            "focusin",
            function (event) {

                if (
                    !profileDropdown.hidden &&
                    !profileToggle.contains(event.target) &&
                    !profileDropdown.contains(event.target)
                ) {
                    closeProfileDropdown();
                }
            }
        );
    }

    // ========================================
    // KEYBOARD SUPPORT
    // ========================================

    document.addEventListener(
        "keydown",
        function (event) {

            // Escape Key

            if (event.key === "Escape") {

                if (
                    profileDropdown &&
                    !profileDropdown.hidden
                ) {

                    closeProfileDropdown(true);

                    return;
                }

                if (
                    sidebar &&
                    sidebar.classList.contains("open")
                ) {

                    closeSidebar(true);
                }
            }

            // Keep Keyboard Focus Inside Mobile Sidebar

            if (
                event.key === "Tab" &&
                sidebar &&
                mobileScreen.matches &&
                sidebar.classList.contains("open")
            ) {

                const focusable = Array.from(
                    sidebar.querySelectorAll(
                        'a[href], button:not([disabled]), ' +
                        'input:not([disabled]), ' +
                        'select:not([disabled]), ' +
                        'textarea:not([disabled]), ' +
                        '[tabindex]:not([tabindex="-1"])'
                    )
                ).filter(function (element) {

                    return element.getClientRects().length > 0;

                });

                if (focusable.length === 0) {
                    return;
                }

                const first = focusable[0];

                const last =
                    focusable[focusable.length - 1];

                if (
                    event.shiftKey &&
                    (
                        document.activeElement === first ||
                        !sidebar.contains(document.activeElement)
                    )
                ) {

                    event.preventDefault();

                    last.focus();

                } else if (
                    !event.shiftKey &&
                    (
                        document.activeElement === last ||
                        !sidebar.contains(document.activeElement)
                    )
                ) {

                    event.preventDefault();

                    first.focus();
                }
            }
        }
    );

});