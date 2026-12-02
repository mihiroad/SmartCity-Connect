
document.addEventListener("DOMContentLoaded", function () {

    "use strict";

    // ========================================
    // SELECT ELEMENTS
    // ========================================

    const searchInput =
        document.getElementById("svCategorySearch");

    const clearButton =
        document.getElementById("svClearSearch");

    const resetButton =
        document.getElementById("svResetSearch");

    const categoryCount =
        document.getElementById("svCategoryCount");

    const categoryGrid =
        document.getElementById("svCategoryGrid");

    const noResults =
        document.getElementById("svNoResults");

    const categoryCards =
        document.querySelectorAll("[data-sv-category]");

    const totalCategories = categoryCards.length;

    if (!searchInput || !categoryGrid) {
        return;
    }

    // ========================================
    // CATEGORY SEARCH
    // ========================================

    function filterCategories() {

        const searchTerm = searchInput.value
            .trim()
            .toLowerCase();

        let visibleCount = 0;

        categoryCards.forEach(function (card) {

            const categoryName =
                (card.dataset.name || "")
                .toLowerCase();

            const categoryDescription =
                (card.dataset.description || "")
                .toLowerCase();

            const isMatch =
                categoryName.includes(searchTerm) ||
                categoryDescription.includes(searchTerm);

            card.hidden = !isMatch;

            if (isMatch) {
                visibleCount++;
            }

        });

        // Update Category Count

        if (categoryCount) {

            if (searchTerm === "") {

                categoryCount.textContent =
                    totalCategories +
                    " Available Categories";

            } else {

                categoryCount.textContent =
                    visibleCount +
                    " of " +
                    totalCategories +
                    " Categories";

            }

        }

        // Show or Hide Clear Button

        if (clearButton) {

            clearButton.hidden =
                searchInput.value.length === 0;

        }

        // Empty Search Result

        if (noResults) {

            noResults.hidden = visibleCount !== 0;

        }

        categoryGrid.hidden = visibleCount === 0;

    }

    // ========================================
    // CLEAR SEARCH
    // ========================================

    function clearSearch() {

        searchInput.value = "";

        filterCategories();

        searchInput.focus();

    }

    // ========================================
    // EVENT LISTENERS
    // ========================================

    searchInput.addEventListener(
        "input",
        filterCategories
    );

    if (clearButton) {

        clearButton.addEventListener(
            "click",
            clearSearch
        );

    }

    if (resetButton) {

        resetButton.addEventListener(
            "click",
            clearSearch
        );

    }

    // Clear Search With Escape Key

    searchInput.addEventListener(
        "keydown",
        function (event) {

            if (event.key === "Escape") {

                clearSearch();

            }

        }
    );

    // Initial State

    filterCategories();

});
