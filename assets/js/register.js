
document.addEventListener("DOMContentLoaded", function () {

    "use strict";

    const form = document.getElementById("rgRegisterForm");

    if (!form) {
        return;
    }

    const name = document.getElementById("rgName");
    const email = document.getElementById("rgEmail");
    const mobile = document.getElementById("rgMobile");

    const password =
        document.getElementById("rgPassword");

    const confirmPassword =
        document.getElementById("rgConfirmPassword");

    const strengthText =
        document.getElementById("rgStrengthText");

    const strengthBars =
        document.querySelectorAll(".rg-strength-bars span");

    const matchMessage =
        document.getElementById("rgPasswordMatch");

    const submitButton =
        document.getElementById("rgSubmitButton");

    const buttonText = submitButton.querySelector("span");
    const buttonIcon = submitButton.querySelector("i");

    let submitting = false;

    // ========================================
    // SHOW / HIDE PASSWORD
    // ========================================

    document.querySelectorAll("[data-rg-password]")
        .forEach(function (button) {

            button.addEventListener("click", function () {

                const input = document.getElementById(
                    button.dataset.rgPassword
                );

                if (!input) {
                    return;
                }

                const visible = input.type === "password";

                input.type = visible ? "text" : "password";

                button.querySelector("i").className = visible
                    ? "fa-regular fa-eye-slash"
                    : "fa-regular fa-eye";

                button.setAttribute(
                    "aria-label",
                    visible ? "Hide password" : "Show password"
                );

                button.setAttribute(
                    "aria-pressed",
                    String(visible)
                );

            });

        });

    // ========================================
    // PASSWORD RULE VALIDATION
    // ========================================

    function updateRule(id, valid) {

        const rule = document.getElementById(id);

        if (!rule) {
            return;
        }

        rule.classList.toggle("valid", valid);

        const icon = rule.querySelector("i");

        icon.className = valid
            ? "fa-solid fa-circle-check"
            : "fa-regular fa-circle";

    }

    // ========================================
    // PASSWORD STRENGTH
    // ========================================

    function checkPasswordStrength() {

        const value = password.value;

        const hasLength = value.length >= 8;
        const hasUpper = /[A-Z]/.test(value);
        const hasNumber = /[0-9]/.test(value);
        const hasSpecial = /[^A-Za-z0-9\s]/.test(value);

        updateRule("rgRuleLength", hasLength);
        updateRule("rgRuleUpper", hasUpper);
        updateRule("rgRuleNumber", hasNumber);
        updateRule("rgRuleSpecial", hasSpecial);

        let score = 0;

        if (hasLength) score++;
        if (hasUpper) score++;
        if (hasNumber) score++;
        if (hasSpecial) score++;

        if (!hasLength && value.length > 0) {
            score = 1;
        }

        if (value.length === 0) {
            score = 0;
        }

        const levels = [
            { text: "Not entered", className: "" },
            { text: "Weak", className: "weak" },
            { text: "Fair", className: "fair" },
            { text: "Good", className: "good" },
            { text: "Strong", className: "strong" }
        ];

        const level = levels[score];

        strengthText.textContent = level.text;
        strengthText.className = level.className;

        strengthBars.forEach(function (bar, index) {

            bar.className = index < score
                ? level.className
                : "";

        });

    }

    // ========================================
    // CONFIRM PASSWORD VALIDATION
    // ========================================

    function checkPasswordMatch() {

        const value = confirmPassword.value;

        const messageText =
            matchMessage.querySelector("span");

        const messageIcon =
            matchMessage.querySelector("i");

        confirmPassword.classList.remove(
            "rg-valid",
            "rg-invalid"
        );

        if (value === "") {

            matchMessage.hidden = true;

            confirmPassword.setCustomValidity("");

            return false;

        }

        matchMessage.hidden = false;

        const matched = password.value === value;

        if (matched) {

            matchMessage.className =
                "rg-password-match match";

            messageText.textContent =
                "Passwords match.";

            messageIcon.className =
                "fa-solid fa-circle-check";

            confirmPassword.classList.add("rg-valid");

            confirmPassword.setCustomValidity("");

        } else {

            matchMessage.className =
                "rg-password-match mismatch";

            messageText.textContent =
                "Passwords do not match.";

            messageIcon.className =
                "fa-solid fa-circle-xmark";

            confirmPassword.classList.add("rg-invalid");

            confirmPassword.setCustomValidity(
                "Passwords do not match."
            );

        }

        return matched;

    }

    password.addEventListener("input", function () {

        checkPasswordStrength();
        checkPasswordMatch();

    });

    confirmPassword.addEventListener(
        "input",
        checkPasswordMatch
    );

    // ========================================
    // MOBILE NUMBER VALIDATION
    // ========================================

    mobile.addEventListener("input", function () {

        this.value = this.value
            .replace(/[^0-9]/g, "")
            .slice(0, 15);

    });

    name.addEventListener("input", function () {

        name.setCustomValidity("");

    });

    // ========================================
    // REGISTRATION FORM SUBMISSION
    // ========================================

    form.addEventListener("submit", function (event) {

        if (submitting) {

            event.preventDefault();
            return;

        }

        name.value = name.value.trim();
        email.value = email.value.trim();

        if (name.value === "") {

            name.setCustomValidity(
                "Please enter your full name."
            );

        } else {

            name.setCustomValidity("");

        }

        const matched = checkPasswordMatch();

        if (!matched || !form.checkValidity()) {

            event.preventDefault();
            form.reportValidity();
            return;

        }

        submitting = true;

        submitButton.disabled = true;

        submitButton.setAttribute("aria-busy", "true");

        buttonText.textContent = "Creating Account...";

        buttonIcon.className =
            "fa-solid fa-spinner fa-spin";

    });

    // ========================================
    // RESET AFTER BACK NAVIGATION
    // ========================================

    window.addEventListener("pageshow", function () {

        submitting = false;

        submitButton.disabled = false;

        submitButton.removeAttribute("aria-busy");

        buttonText.textContent = "Create Account";

        buttonIcon.className = "fa-solid fa-user-plus";

        document.querySelectorAll("[data-rg-password]")
            .forEach(function (button) {

                const input = document.getElementById(
                    button.dataset.rgPassword
                );

                if (input) {
                    input.type = "password";
                }

                button.setAttribute(
                    "aria-pressed",
                    "false"
                );

                button.setAttribute(
                    "aria-label",
                    "Show password"
                );

                button.querySelector("i").className =
                    "fa-regular fa-eye";

            });

        checkPasswordStrength();
        checkPasswordMatch();

    });

    checkPasswordStrength();
    checkPasswordMatch();

});
