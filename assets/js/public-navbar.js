document.addEventListener("DOMContentLoaded", function () {

    const toggle = document.getElementById("scMenuToggle");

    const menu = document.getElementById("scNavMenu");

    if (!toggle || !menu) {
        return;
    }

    const icon = toggle.querySelector("i");

    const mobileScreen = window.matchMedia(
        "(max-width: 992px)"
    );

    // ========================================
    // MENU STATE
    // ========================================

    function setMenu(open) {

        menu.classList.toggle("open", open);

        toggle.setAttribute(
            "aria-expanded",
            String(open)
        );

        toggle.setAttribute(
            "aria-label",
            open ? "Close navigation" : "Open navigation"
        );

        if (icon) {

            icon.classList.toggle("fa-bars", !open);

            icon.classList.toggle("fa-xmark", open);
        }
    }

    // ========================================
    // TOGGLE MOBILE MENU
    // ========================================

    toggle.addEventListener("click", function () {

        setMenu(!menu.classList.contains("open"));

    });

    // ========================================
    // CLOSE WHEN LINK CLICKED
    // ========================================

    menu.querySelectorAll("a").forEach(function (link) {

        link.addEventListener("click", function () {

            if (mobileScreen.matches) {
                setMenu(false);
            }

        });

    });

    // ========================================
    // CLOSE ON OUTSIDE CLICK
    // ========================================

    document.addEventListener("click", function (event) {

        if (
            mobileScreen.matches &&
            !menu.contains(event.target) &&
            !toggle.contains(event.target)
        ) {
            setMenu(false);
        }

    });

    // ========================================
    // CLOSE ON ESCAPE KEY
    // ========================================

    document.addEventListener("keydown", function (event) {

        if (
            event.key === "Escape" &&
            menu.classList.contains("open")
        ) {

            setMenu(false);

            toggle.focus();
        }

    });

    // ========================================
    // RESPONSIVE SCREEN CHANGE
    // ========================================

    mobileScreen.addEventListener("change", function () {

        setMenu(false);

    });

});