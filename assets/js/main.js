
document.addEventListener("DOMContentLoaded", function () {

    // Close mobile navbar after clicking a link
    const navLinks = document.querySelectorAll(".navbar-nav .nav-link");

    navLinks.forEach(function (link) {
        link.addEventListener("click", function () {
            const navbar = document.querySelector(".navbar-collapse");

            if (navbar && navbar.classList.contains("show")) {
                bootstrap.Collapse.getOrCreateInstance(navbar).hide();
            }
        });
    });

});
