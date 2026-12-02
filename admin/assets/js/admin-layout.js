document.addEventListener("DOMContentLoaded", function () {

    // Prevent duplicate initialization

    if (document.body.dataset.adminLayoutReady === "true") {
        return;
    }

    document.body.dataset.adminLayoutReady = "true";


    // ========================================
    // ADMIN SIDEBAR
    // ========================================

    const sidebar = document.getElementById("adminSidebar");

    const menuToggle = document.getElementById("adminMenuToggle");

    const mobileScreen = window.matchMedia("(max-width: 992px)");

    let overlay = document.querySelector(".admin-sidebar-overlay");

    if (!overlay) {

        overlay = document.createElement("div");

        overlay.className = "admin-sidebar-overlay";

        overlay.setAttribute("aria-hidden", "true");

        document.body.appendChild(overlay);

    }


    function openSidebar() {

        if (!sidebar || !mobileScreen.matches) {
            return;
        }

        sidebar.classList.add("show");

        overlay.classList.add("active");

        document.body.classList.add("admin-sidebar-open");

        sidebar.removeAttribute("inert");

        if (menuToggle) {

            menuToggle.setAttribute("aria-expanded", "true");

        }

        const firstLink = sidebar.querySelector(".menu-link");

        if (firstLink) {
            firstLink.focus();
        }

    }


    function closeSidebar(restoreFocus = false) {

        if (sidebar) {

            sidebar.classList.remove("show");

            if (mobileScreen.matches) {

                sidebar.setAttribute("inert", "");

            } else {

                sidebar.removeAttribute("inert");

            }

        }

        overlay.classList.remove("active");

        document.body.classList.remove("admin-sidebar-open");

        if (menuToggle) {

            menuToggle.setAttribute("aria-expanded", "false");

            if (restoreFocus && mobileScreen.matches) {

                menuToggle.focus();

            }

        }

    }


    if (sidebar && menuToggle) {

        menuToggle.addEventListener("click", function () {

            if (sidebar.classList.contains("show")) {

                closeSidebar(true);

            } else {

                openSidebar();

            }

        });

        sidebar.querySelectorAll(".menu-link").forEach(function (link) {

            link.addEventListener("click", function () {

                if (mobileScreen.matches) {

                    closeSidebar();

                }

            });

        });

    }


    overlay.addEventListener("click", function () {

        closeSidebar(true);

    });


    mobileScreen.addEventListener("change", function () {

        closeSidebar();

    });


    closeSidebar();


    // ========================================
    // ADMIN PROFILE DROPDOWN
    // ========================================

    const profileMenu = document.getElementById("adminProfileMenu");

    const profileToggle = document.getElementById("adminProfileToggle");

    document.addEventListener("click", function (event) {

        if (
            profileMenu &&
            profileMenu.open &&
            !profileMenu.contains(event.target)
        ) {

            profileMenu.open = false;

        }

    });


    // ========================================
    // ESCAPE KEY
    // ========================================

    document.addEventListener("keydown", function (event) {

        if (event.key !== "Escape") {
            return;
        }

        if (profileMenu && profileMenu.open) {

            profileMenu.open = false;

            if (profileToggle) {

                profileToggle.focus();

            }

            return;

        }

        if (sidebar && sidebar.classList.contains("show")) {

            closeSidebar(true);

        }

    });


    // ========================================
    // DISMISS ALERTS
    // ========================================

    document.querySelectorAll("[data-admin-dismiss]").forEach(function (button) {

        button.addEventListener("click", function () {

            const alert = button.closest(".admin-alert");

            if (alert) {

                alert.hidden = true;

            }

        });

    });


    // ========================================
    // SHOW / HIDE PASSWORD
    // ========================================

    document.querySelectorAll("[data-admin-password]").forEach(function (button) {

        button.addEventListener("click", function () {

            const inputId = button.dataset.adminPassword;

            const input = document.getElementById(inputId);

            if (!input) {
                return;
            }

            const showPassword = input.type === "password";

            input.type = showPassword ? "text" : "password";

            button.setAttribute(
                "aria-label",
                showPassword ? "Hide password" : "Show password"
            );

            button.setAttribute(
                "aria-pressed",
                String(showPassword)
            );

            const icon = button.querySelector("i");

            if (icon) {

                icon.classList.toggle("fa-eye", !showPassword);

                icon.classList.toggle("fa-eye-slash", showPassword);

            }

        });

    });


    // ========================================
    // TEXTAREA CHARACTER COUNTER
    // ========================================

    document.querySelectorAll("[data-admin-counter]").forEach(function (input) {

        const counterId = input.dataset.adminCounter;

        const counter = document.getElementById(counterId);

        if (!counter) {
            return;
        }

        function updateCounter() {

            const length = input.value.length;

            const maxLength = input.maxLength;

            counter.textContent = maxLength > 0
                ? length + " / " + maxLength
                : length;

        }

        input.addEventListener("input", updateCounter);

        updateCounter();

    });


    // ========================================
    // CONFIRM FORM ACTION
    // ========================================

    document.querySelectorAll("form[data-admin-confirm]").forEach(function (form) {

        form.addEventListener("submit", function (event) {

            const message = form.dataset.adminConfirm
                || "Are you sure you want to continue?";

            if (!window.confirm(message)) {

                event.preventDefault();

            }

        });

    });

});