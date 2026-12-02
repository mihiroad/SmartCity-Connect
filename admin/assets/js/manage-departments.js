document.addEventListener("DOMContentLoaded", function () {

    const description = document.getElementById(
        "description"
    );

    const counter = document.getElementById(
        "departmentCounter"
    );

    const departmentName = document.getElementById(
        "department_name"
    );


    // ========================================
    // DESCRIPTION CHARACTER COUNTER
    // ========================================

    if (description && counter) {

        function updateCounter() {

            const length = description.value.length;

            counter.textContent = length + " / 1000";

            counter.style.color = length >= 1000
                ? "#dc2626"
                : "#64748b";

        }

        description.addEventListener(
            "input",
            updateCounter
        );

        updateCounter();

    }


    // ========================================
    // DEPARTMENT NAME VALIDATION
    // ========================================

    if (departmentName) {

        const form = departmentName.closest("form");

        departmentName.addEventListener("input", function () {

            departmentName.setCustomValidity("");

        });

        if (form) {

            form.addEventListener("submit", function (event) {

                const name = departmentName.value.trim();

                if (name.length < 2) {

                    event.preventDefault();

                    departmentName.setCustomValidity(
                        "Enter a valid department name."
                    );

                    departmentName.reportValidity();

                    departmentName.focus();

                }

            });

        }

    }

});