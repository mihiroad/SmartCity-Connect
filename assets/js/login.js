
document.addEventListener("DOMContentLoaded", function () {

    "use strict";

    // ========================================
    // SELECT ELEMENTS
    // ========================================

    const form =
        document.getElementById("lgLoginForm");

    const email =
        document.getElementById("lgEmail");

    const password =
        document.getElementById("lgPassword");

    const passwordToggle =
        document.getElementById("lgPasswordToggle");

    const capsWarning =
        document.getElementById("lgCapsWarning");

    const submitButton =
        document.getElementById("lgSubmitButton");

    if (!form || !email || !password || !submitButton) {
        return;
    }

    const buttonText =
        submitButton.querySelector("span");

    const buttonIcon =
        submitButton.querySelector("i");

    let submitting = false;

    // ========================================
    // SHOW / HIDE PASSWORD
    // ========================================

    if (passwordToggle) {

        passwordToggle.addEventListener(
            "click",
            function () {

                const showPassword =
                    password.type === "password";

                password.type = showPassword
                    ? "text"
                    : "password";

                const icon =
                    passwordToggle.querySelector("i");

                if (icon) {

                    icon.className = showPassword
                        ? "fa-regular fa-eye-slash"
                        : "fa-regular fa-eye";

                }

                passwordToggle.setAttribute(
                    "aria-label",
                    showPassword
                        ? "Hide password"
                        : "Show password"
                );

                passwordToggle.setAttribute(
                    "aria-pressed",
                    String(showPassword)
                );

            }
        );

    }

    // ========================================
    // CAPS LOCK WARNING
    // ========================================

    function checkCapsLock(event) {

        if (
            capsWarning &&
            typeof event.getModifierState === "function"
        ) {

            capsWarning.hidden =
                !event.getModifierState("CapsLock");

        }

    }

    password.addEventListener(
        "keydown",
        checkCapsLock
    );

    password.addEventListener(
        "keyup",
        checkCapsLock
    );

    password.addEventListener(
        "blur",
        function () {

            if (capsWarning) {

                capsWarning.hidden = true;

            }

        }
    );

    // ========================================
    // LOGIN FORM SUBMISSION
    // ========================================

    form.addEventListener("submit", function (event) {

        if (submitting) {

            event.preventDefault();

            return;

        }

        email.value = email.value.trim();

        if (!form.checkValidity()) {

            event.preventDefault();

            form.reportValidity();

            return;

        }

        submitting = true;

        submitButton.disabled = true;

        submitButton.setAttribute(
            "aria-busy",
            "true"
        );

        if (buttonText) {

            buttonText.textContent =
                "Signing In...";

        }

        if (buttonIcon) {

            buttonIcon.className =
                "fa-solid fa-spinner fa-spin";

        }

    });

    // ========================================
    // RESET AFTER BACK NAVIGATION
    // ========================================

    window.addEventListener("pageshow", function () {

        submitting = false;

        submitButton.disabled = false;

        submitButton.removeAttribute("aria-busy");

        if (buttonText) {

            buttonText.textContent =
                "Sign In";

        }

        if (buttonIcon) {

            buttonIcon.className =
                "fa-solid fa-right-to-bracket";

        }

        password.type = "password";

        if (passwordToggle) {

            passwordToggle.setAttribute(
                "aria-label",
                "Show password"
            );

            passwordToggle.setAttribute(
                "aria-pressed",
                "false"
            );

            const icon =
                passwordToggle.querySelector("i");

            if (icon) {

                icon.className =
                    "fa-regular fa-eye";

            }

        }

        if (capsWarning) {

            capsWarning.hidden = true;

        }

    });

});
