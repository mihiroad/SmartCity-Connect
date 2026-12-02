document.addEventListener("DOMContentLoaded", function () {

    const form = document.querySelector(
        ".of-page .officer-form"
    );

    if (!form) return;


    // ========================================
    // PASSWORD FIELDS
    // ========================================

    const password = form.querySelector(
        'input[name="password"], input[name="new_password"]'
    );

    const confirmPassword = form.querySelector(
        'input[name="confirm_password"]'
    );

    if (!password || !confirmPassword) return;


    // ========================================
    // PASSWORD VISIBILITY
    // ========================================

    function addPasswordToggle(input) {

        // Preserve existing Edit Officer toggle.

        if (input.closest(".officer-password-wrapper")) {
            return;
        }

        const wrapper = document.createElement("div");

        wrapper.className = "of-password-wrapper";

        input.parentNode.insertBefore(wrapper, input);

        wrapper.appendChild(input);

        const button = document.createElement("button");

        button.type = "button";

        button.className = "of-password-toggle";

        button.setAttribute(
            "aria-label",
            "Show password"
        );

        button.innerHTML =
            '<i class="fa-solid fa-eye"></i>';

        wrapper.appendChild(button);

        button.addEventListener("click", function () {

            const isHidden = input.type === "password";

            input.type = isHidden
                ? "text"
                : "password";

            button.innerHTML = isHidden
                ? '<i class="fa-solid fa-eye-slash"></i>'
                : '<i class="fa-solid fa-eye"></i>';

            button.setAttribute(
                "aria-label",
                isHidden ? "Hide password" : "Show password"
            );

        });

    }

    addPasswordToggle(password);

    addPasswordToggle(confirmPassword);


    // ========================================
    // PASSWORD STRENGTH ELEMENT
    // ========================================

    const strengthBox = document.createElement("div");

    strengthBox.className = "of-password-strength";

    strengthBox.hidden = true;

    strengthBox.innerHTML = `
        <div class="of-strength-track">
            <div class="of-strength-fill"></div>
        </div>
        <div class="of-strength-text"
             aria-live="polite"></div>
    `;

    password.closest(".officer-form-group")
        .appendChild(strengthBox);

    const strengthFill = strengthBox.querySelector(
        ".of-strength-fill"
    );

    const strengthText = strengthBox.querySelector(
        ".of-strength-text"
    );


    // ========================================
    // CHECK PASSWORD STRENGTH
    // ========================================

    function checkStrength() {

        const value = password.value;

        strengthBox.hidden = value.length === 0;

        let score = 0;

        if (value.length >= 8) score++;

        if (/[A-Z]/.test(value) &&
            /[a-z]/.test(value)) score++;

        if (/[0-9]/.test(value)) score++;

        if (/[^A-Za-z0-9]/.test(value)) score++;

        if (value.length < 8) {

            strengthFill.style.width = "20%";

            strengthFill.style.background = "#dc2626";

            strengthText.textContent =
                "Use at least 8 characters.";

            return;

        }

        const levels = [
            "",
            "Weak",
            "Fair",
            "Good",
            "Strong"
        ];

        const colors = [
            "",
            "#dc2626",
            "#d97706",
            "#2563eb",
            "#15803d"
        ];

        strengthFill.style.width =
            (score * 25) + "%";

        strengthFill.style.background =
            colors[score];

        strengthText.textContent =
            "Password strength: " + levels[score];

    }


    // ========================================
    // CONFIRM PASSWORD MESSAGE
    // ========================================

    const matchMessage = document.createElement("div");

    matchMessage.className = "of-password-match";

    matchMessage.setAttribute("aria-live", "polite");

    confirmPassword.closest(".officer-form-group")
        .appendChild(matchMessage);


    function checkPasswordMatch() {

        confirmPassword.setCustomValidity("");

        if (
            password.value === "" &&
            confirmPassword.value === ""
        ) {

            matchMessage.textContent = "";

            return true;

        }

        if (password.value !== confirmPassword.value) {

            matchMessage.textContent =
                "Passwords do not match.";

            matchMessage.className =
                "of-password-match invalid";

            confirmPassword.setCustomValidity(
                "Passwords do not match."
            );

            return false;

        }

        matchMessage.textContent =
            "Passwords match.";

        matchMessage.className =
            "of-password-match valid";

        return true;

    }


    // ========================================
    // INPUT EVENTS
    // ========================================

    password.addEventListener("input", function () {

        checkStrength();

        checkPasswordMatch();

    });

    confirmPassword.addEventListener(
        "input",
        checkPasswordMatch
    );


    // ========================================
    // FORM VALIDATION
    // ========================================

    form.addEventListener("submit", function (event) {

        if (!checkPasswordMatch()) {

            event.preventDefault();

            confirmPassword.reportValidity();

            confirmPassword.focus();

        }

    });

});