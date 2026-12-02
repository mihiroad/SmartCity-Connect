document.addEventListener("DOMContentLoaded", function () {

    const backToTop = document.getElementById("scBackToTop");

    if (!backToTop) {
        return;
    }

    // ========================================
    // SHOW / HIDE BACK TO TOP BUTTON
    // ========================================

    function updateBackToTop() {

        backToTop.hidden = window.scrollY <= 350;

    }

    window.addEventListener(
        "scroll",
        updateBackToTop,
        { passive: true }
    );

    updateBackToTop();

    // ========================================
    // SCROLL TO TOP
    // ========================================

    backToTop.addEventListener("click", function () {

        const reducedMotion = window.matchMedia(
            "(prefers-reduced-motion: reduce)"
        ).matches;

        window.scrollTo({
            top: 0,
            behavior: reducedMotion ? "auto" : "smooth"
        });

    });

});