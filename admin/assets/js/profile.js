document.addEventListener("DOMContentLoaded", function () {

    const profilePage = document.querySelector(".ap-page");

    if (!profilePage) {
        return;
    }

    const newPassword = document.getElementById(
        "new_password"
    );

    const confirmPassword = document.getElementById(
        "confirm_password"
    );

    if (!newPassword || !confirmPassword) {
        return;
    }


    // ========================================
    // PASSWORD STRENGTH INDICATOR
    // ========================================

    const strengthBox = document.createElement("div");

    strengthBox.className = "ap-password-strength";

    strengthBox.innerHTML = `
        <div class="ap-strength-track">
            <div class="ap-strength-fill"></div>
        </div>

        <span class="ap-strength-text"
              aria-live="polite">
            Enter a new password
        </span>
    `;

    newPassword.closest(".admin-profile-field")
        .appendChild(strengthBox);

    const strengthFill = strengthBox.querySelector(
        ".ap-strength-fill"
    );

    const strengthText = strengthBox.querySelector(
        ".ap-strength-text"
    );


    // ========================================
    // PASSWORD MATCH MESSAGE
    // ========================================

    const matchMessage = document.createElement("span");

    matchMessage.className = "ap-password-match";

    matchMessage.setAttribute("aria-live", "polite");

    confirmPassword.closest(".admin-profile-field")
        .appendChild(matchMessage);


    // ========================================
    // CHECK PASSWORD STRENGTH
    // ========================================

    function checkStrength() {

        const password = newPassword.value;

        if (password.length === 0) {

            strengthFill.style.width = "0%";

            strengthText.textContent =
                "Enter a new password";

            strengthText.style.color = "#64748b";

            return;

        }

        let score = 0;

        if (password.length >= 8) {
            score++;
        }

        if (/[A-Z]/.test(password)) {
            score++;
        }

        if (/[a-z]/.test(password)) {
            score++;
        }

        if (/[0-9]/.test(password)) {
            score++;
        }

        if (/[^A-Za-z0-9]/.test(password)) {
            score++;
        }

        let label;
        let color;
        let width;

        if (password.length < 8 || score <= 2) {

            label = "Weak Password";
            color = "#dc2626";
            width = "25%";

        } else if (score === 3) {

            label = "Fair Password";
            color = "#f97316";
            width = "50%";

        } else if (score === 4) {

            label = "Good Password";
            color = "#ca8a04";
            width = "75%";

        } else {

            label = "Strong Password";
            color = "#15803d";
            width = "100%";

        }

        strengthFill.style.width = width;

        strengthFill.style.backgroundColor = color;

        strengthText.textContent = label;

        strengthText.style.color = color;

    }


    // ========================================
    // CHECK PASSWORD MATCH
    // ========================================

    function checkPasswordMatch() {

        confirmPassword.setCustomValidity("");

        if (confirmPassword.value === "") {

            matchMessage.textContent = "";

            return false;

        }

        if (
            newPassword.value ===
            confirmPassword.value
        ) {

            matchMessage.textContent =
                "Passwords match.";

            matchMessage.style.color = "#15803d";

            return true;

        }

        matchMessage.textContent =
            "Passwords do not match.";

        matchMessage.style.color = "#dc2626";

        confirmPassword.setCustomValidity(
            "Passwords do not match."
        );

        return false;

    }


    // ========================================
    // INPUT EVENTS
    // ========================================

    newPassword.addEventListener("input", function () {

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

    const passwordForm = newPassword.closest("form");

    if (passwordForm) {

        passwordForm.addEventListener(
            "submit",
            function (event) {

                if (!checkPasswordMatch()) {

                    event.preventDefault();

                    confirmPassword.reportValidity();

                }

            }
        );

    }

});