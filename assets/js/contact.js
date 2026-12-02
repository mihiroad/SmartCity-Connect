
document.addEventListener("DOMContentLoaded", function () {

    "use strict";

    // ========================================
    // SELECT ELEMENTS
    // ========================================

    const form =
        document.getElementById("cuContactForm");

    const message =
        document.getElementById("cuMessage");

    const messageCount =
        document.getElementById("cuMessageCount");

    const submitButton =
        document.getElementById("cuSubmitButton");

    if (!form || !message || !submitButton) {
        return;
    }

    const buttonText =
        submitButton.querySelector("span");

    const buttonIcon =
        submitButton.querySelector("i");

    const maxLength = message.maxLength;

    let submitting = false;

    // ========================================
    // MESSAGE CHARACTER COUNTER
    // ========================================

    function updateCharacterCount() {

        if (!messageCount) {
            return;
        }

        const length = message.value.length;

        messageCount.textContent =
            length + " / " + maxLength;

        messageCount.classList.toggle(
            "near-limit",
            length >= maxLength * 0.9 &&
            length < maxLength
        );

        messageCount.classList.toggle(
            "at-limit",
            length >= maxLength
        );

    }

    message.addEventListener(
        "input",
        updateCharacterCount
    );

    updateCharacterCount();

    // ========================================
    // REQUIRED FIELD VALIDATION
    // ========================================

    const requiredFields =
        form.querySelectorAll("[required]");

    requiredFields.forEach(function (field) {

        field.addEventListener("input", function () {

            field.setCustomValidity("");

        });

    });

    // ========================================
    // FORM SUBMISSION
    // ========================================

    form.addEventListener("submit", function (event) {

        if (submitting) {

            event.preventDefault();

            return;

        }

        let valid = true;

        requiredFields.forEach(function (field) {

            if (field.value.trim() === "") {

                field.setCustomValidity(
                    "Please complete this field."
                );

                valid = false;

            } else {

                field.setCustomValidity("");

            }

        });

        if (!valid || !form.checkValidity()) {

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
                "Sending Message...";

        }

        if (buttonIcon) {

            buttonIcon.className =
                "fa-solid fa-spinner fa-spin";

        }

    });

    // ========================================
    // RESET BUTTON ON BACK NAVIGATION
    // ========================================

    window.addEventListener("pageshow", function () {

        submitting = false;

        submitButton.disabled = false;

        submitButton.removeAttribute("aria-busy");

        if (buttonText) {

            buttonText.textContent =
                "Send Message";

        }

        if (buttonIcon) {

            buttonIcon.className =
                "fa-solid fa-paper-plane";

        }

        updateCharacterCount();

    });

});
