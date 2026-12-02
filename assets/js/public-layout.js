document.addEventListener("DOMContentLoaded", function () {

    "use strict";

    const reducedMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    );

    // ========================================
    // 1. SCROLL REVEAL ANIMATION
    // ========================================

    const revealElements = document.querySelectorAll(
        "[data-sc-reveal]"
    );

    if (
        revealElements.length > 0 &&
        "IntersectionObserver" in window &&
        !reducedMotion.matches
    ) {

        const revealObserver = new IntersectionObserver(
            function (entries, observer) {

                entries.forEach(function (entry) {

                    if (entry.isIntersecting) {

                        entry.target.classList.add(
                            "sc-visible"
                        );

                        observer.unobserve(entry.target);
                    }

                });

            },
            {
                threshold: 0.05
            }
        );

        document.body.classList.add("sc-reveal-ready");

        revealElements.forEach(function (element) {

            revealObserver.observe(element);

            element.addEventListener("focusin", function () {

                element.classList.add("sc-visible");

                revealObserver.unobserve(element);

            });

        });
    }

    // ========================================
    // 2. ANIMATED STATISTICS COUNTER
    // ========================================

    const counters = document.querySelectorAll(
        "[data-sc-counter]"
    );

    function animateCounter(element) {

        const target = Number(
            element.dataset.scCounter
        );

        if (!Number.isSafeInteger(target) || target < 0) {
            return;
        }

        const suffix = element.dataset.scSuffix || "";

        const duration = 1500;

        const formatter = new Intl.NumberFormat("en-IN");

        if (reducedMotion.matches || target === 0) {

            element.textContent =
                formatter.format(target) + suffix;

            return;
        }

        let startTime = null;

        function updateCounter(timestamp) {

            if (startTime === null) {
                startTime = timestamp;
            }

            const progress = Math.min(
                (timestamp - startTime) / duration,
                1
            );

            const easedProgress =
                1 - Math.pow(1 - progress, 3);

            const current = Math.floor(
                easedProgress * target
            );

            element.textContent =
                formatter.format(current) + suffix;

            if (progress < 1) {

                requestAnimationFrame(updateCounter);

            } else {

                element.textContent =
                    formatter.format(target) + suffix;
            }

        }

        requestAnimationFrame(updateCounter);
    }

    if ("IntersectionObserver" in window) {

        const counterObserver = new IntersectionObserver(
            function (entries, observer) {

                entries.forEach(function (entry) {

                    if (entry.isIntersecting) {

                        animateCounter(entry.target);

                        observer.unobserve(entry.target);
                    }

                });

            },
            {
                threshold: 0.1
            }
        );

        counters.forEach(function (counter) {

            counterObserver.observe(counter);

        });

    } else {

        counters.forEach(animateCounter);
    }

    // ========================================
    // 3. FAQ ACCORDION
    // ========================================

    document.querySelectorAll(".sc-faq-list")
        .forEach(function (faqList) {

            const items = faqList.querySelectorAll(
                ".sc-faq-item"
            );

            function setFaq(item, open) {

                const question = item.querySelector(
                    ".sc-faq-question"
                );

                const answer = item.querySelector(
                    ".sc-faq-answer"
                );

                if (!question || !answer) {
                    return;
                }

                item.classList.toggle("active", open);

                question.setAttribute(
                    "aria-expanded",
                    String(open)
                );

                answer.hidden = !open;
            }

            items.forEach(function (item) {

                const question = item.querySelector(
                    ".sc-faq-question"
                );

                const answer = item.querySelector(
                    ".sc-faq-answer"
                );

                if (!question || !answer) {
                    return;
                }

                setFaq(
                    item,
                    item.classList.contains("active")
                );

                question.addEventListener(
                    "click",
                    function () {

                        const wasOpen =
                            item.classList.contains("active");

                        items.forEach(function (otherItem) {

                            setFaq(otherItem, false);

                        });

                        setFaq(item, !wasOpen);
                    }
                );

            });

        });

    // ========================================
    // 4. SHOW / HIDE PASSWORD
    // ========================================

    const passwordButtons = document.querySelectorAll(
        "[data-sc-password]"
    );

    passwordButtons.forEach(function (button) {

        const inputId = button.dataset.scPassword;

        const input = document.getElementById(inputId);

        if (
            !input ||
            input.tagName !== "INPUT" ||
            input.type !== "password"
        ) {
            return;
        }

        button.setAttribute("aria-controls", inputId);

        button.setAttribute("aria-pressed", "false");

        button.addEventListener("click", function () {

            const isPassword = input.type === "password";

            input.type = isPassword
                ? "text"
                : "password";

            const icon = button.querySelector("i");

            if (icon) {

                icon.classList.toggle(
                    "fa-eye",
                    !isPassword
                );

                icon.classList.toggle(
                    "fa-eye-slash",
                    isPassword
                );
            }

            button.setAttribute(
                "aria-label",
                isPassword
                    ? "Hide password"
                    : "Show password"
            );

            button.setAttribute(
                "aria-pressed",
                String(isPassword)
            );

        });

    });

    // ========================================
    // 5. TEXTAREA CHARACTER COUNTER
    // ========================================

    const textareas = document.querySelectorAll(
        "textarea[data-sc-count]"
    );

    textareas.forEach(function (textarea) {

        const counterId = textarea.dataset.scCount;

        const counter = document.getElementById(
            counterId
        );

        if (!counter) {
            return;
        }

        function updateCharacterCount() {

            const currentLength = textarea.value.length;

            const maxLength = textarea.maxLength;

            if (maxLength > 0) {

                counter.textContent =
                    currentLength + " / " + maxLength;

            } else {

                counter.textContent =
                    currentLength + " characters";
            }

        }

        textarea.addEventListener(
            "input",
            updateCharacterCount
        );

        updateCharacterCount();

    });

    // ========================================
    // 6. DISMISS ALERT MESSAGES
    // ========================================

    const alertButtons = document.querySelectorAll(
        "[data-sc-dismiss]"
    );

    alertButtons.forEach(function (button) {

        button.addEventListener("click", function () {

            const alert = button.closest(".sc-alert");

            if (alert) {
                alert.hidden = true;
            }

        });

    });

});