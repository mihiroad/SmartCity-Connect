document.addEventListener("DOMContentLoaded", function () {

    const filterForm = document.getElementById(
        "activityFilterForm"
    );

    const fromDate = document.getElementById(
        "fromDate"
    );

    const toDate = document.getElementById(
        "toDate"
    );

    if (!filterForm || !fromDate || !toDate) {

        return;

    }


    // ========================================
    // DATE RANGE VALIDATION
    // ========================================

    function validateDateRange() {

        toDate.setCustomValidity("");

        if (
            fromDate.value &&
            toDate.value &&
            fromDate.value > toDate.value
        ) {

            toDate.setCustomValidity(
                "To date cannot be before From date."
            );

            return false;

        }

        return true;

    }


    // ========================================
    // UPDATE DATE LIMITS
    // ========================================

    function updateDateLimits() {

        if (fromDate.value) {

            toDate.min = fromDate.value;

        } else {

            toDate.removeAttribute("min");

        }

        if (toDate.value) {

            fromDate.max = toDate.value;

        } else {

            fromDate.removeAttribute("max");

        }

        validateDateRange();

    }

    fromDate.addEventListener(
        "change",
        updateDateLimits
    );

    toDate.addEventListener(
        "change",
        updateDateLimits
    );


    // ========================================
    // FORM SUBMISSION
    // ========================================

    filterForm.addEventListener("submit", function (event) {

        if (!validateDateRange()) {

            event.preventDefault();

            toDate.reportValidity();

        }

    });

    updateDateLimits();

});