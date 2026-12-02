document.addEventListener("DOMContentLoaded", function () {

    // ========================================
    // MANAGEMENT FORM ELEMENTS
    // ========================================

    const form = document.getElementById("avManagementForm");

    const departmentSelect =
        document.getElementById("department_id");

    const officerSelect =
        document.getElementById("officer_id");

    const statusSelect =
        document.getElementById("status");

    const officerHelp =
        document.getElementById("officerHelp");

    const formError =
        document.getElementById("avFormError");

    const formErrorText =
        document.getElementById("avFormErrorText");


    // ========================================
    // DEPARTMENT AND OFFICER FILTER
    // ========================================

    if (form && departmentSelect && officerSelect && statusSelect) {

        const allOfficers = Array.from(
            officerSelect.options
        ).filter(function (option) {

            return option.value !== "";

        });


        function filterOfficers(keepSelection = false) {

            const departmentId = departmentSelect.value;

            const selectedOfficer = keepSelection
                ? officerSelect.value
                : "";

            officerSelect.innerHTML = "";

            officerSelect.add(
                new Option("-- Unassigned --", "")
            );

            let count = 0;

            allOfficers.forEach(function (option) {

                if (
                    departmentId !== "" &&
                    option.dataset.department === departmentId
                ) {

                    const newOption = option.cloneNode(true);

                    newOption.selected =
                        newOption.value === selectedOfficer;

                    officerSelect.add(newOption);

                    count++;

                }

            });

            officerSelect.disabled = departmentId === "";

            if (departmentId === "") {

                officerHelp.textContent =
                    "Select a department first.";

            } else if (count === 0) {

                officerHelp.textContent =
                    "No active officers in this department.";

            } else {

                officerHelp.textContent =
                    count + " eligible officer(s) available.";

            }

        }


        // Department change

        departmentSelect.addEventListener("change", function () {

            filterOfficers(false);

            formError.hidden = true;

        });


        // Officer change

        officerSelect.addEventListener("change", function () {

            if (
                officerSelect.value !== "" &&
                ["pending", "verified"].includes(statusSelect.value)
            ) {

                statusSelect.value = "assigned";

            }

            formError.hidden = true;

        });


        statusSelect.addEventListener("change", function () {

            formError.hidden = true;

        });


        // Initial officer filtering

        filterOfficers(true);


        // ========================================
        // FORM VALIDATION
        // ========================================

        function showError(message) {

            formErrorText.textContent = message;

            formError.hidden = false;

            formError.scrollIntoView({
                behavior: "smooth",
                block: "nearest"
            });

        }


        form.addEventListener("submit", function (event) {

            const department = departmentSelect.value;

            const officer = officerSelect.value;

            const status = statusSelect.value;

            formError.hidden = true;


            // Officer requires department

            if (officer !== "" && department === "") {

                event.preventDefault();

                event.stopImmediatePropagation();

                showError(
                    "Please select a department before assigning an officer."
                );

                return;

            }


            // Assigned and in-progress complaints

            if (
                ["assigned", "in_progress"].includes(status) &&
                (department === "" || officer === "")
            ) {

                event.preventDefault();

                event.stopImmediatePropagation();

                showError(
                    "Please select a department and officer for this status."
                );

                return;

            }


            // Pending or verified cannot have officer

            if (
                ["pending", "verified"].includes(status) &&
                officer !== ""
            ) {

                event.preventDefault();

                event.stopImmediatePropagation();

                showError(
                    "Select Assigned status when assigning an officer."
                );

                return;

            }

        }, true);

    }


    // ========================================
    // IMAGE PREVIEW
    // ========================================

    const dialog = document.getElementById("avImageDialog");

    const previewImage =
        document.getElementById("avPreviewImage");

    const closeImage =
        document.getElementById("avCloseImage");

    if (
        dialog &&
        previewImage &&
        closeImage &&
        typeof dialog.showModal === "function"
    ) {

        document.querySelectorAll("[data-av-image]")
            .forEach(function (link) {

                link.addEventListener("click", function (event) {

                    event.preventDefault();

                    previewImage.src = link.href;

                    const image = link.querySelector("img");

                    previewImage.alt = image
                        ? image.alt
                        : "Complaint evidence";

                    dialog.showModal();

                });

            });


        closeImage.addEventListener("click", function () {

            dialog.close();

        });


        dialog.addEventListener("click", function (event) {

            if (event.target === dialog) {

                dialog.close();

            }

        });


        dialog.addEventListener("close", function () {

            previewImage.removeAttribute("src");

        });

    }

});