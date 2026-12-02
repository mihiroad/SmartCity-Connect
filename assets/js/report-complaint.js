document.addEventListener("DOMContentLoaded", function () {

    "use strict";

    // ========================================
    // DESCRIPTION CHARACTER COUNTER
    // ========================================

    const description = document.getElementById("description");

    const descriptionCount = document.getElementById(
        "descriptionCount"
    );

    function updateCharacterCount() {

        if (!description || !descriptionCount) {
            return;
        }

        descriptionCount.textContent =
            description.value.length + " / 5000";
    }

    if (description) {

        description.addEventListener(
            "input",
            updateCharacterCount
        );

        updateCharacterCount();
    }

    // ========================================
    // IMAGE UPLOAD ELEMENTS
    // ========================================

    const imageInput = document.getElementById("images");

    const uploadZone = document.getElementById("uploadZone");

    const imagePreview = document.getElementById("imagePreview");

    const uploadError = document.getElementById("uploadError");

    const uploadFooter = document.getElementById("uploadFooter");

    const fileCount = document.getElementById("fileCount");

    const clearImages = document.getElementById("clearImages");

    const form = document.getElementById("reportComplaintForm");

    const maxFiles = 5;

    const maxSize = 5 * 1024 * 1024;

    const allowedTypes = [
        "image/jpeg",
        "image/png",
        "image/webp"
    ];

    let previewUrls = [];

    if (!imageInput || !imagePreview) {
        return;
    }

    // ========================================
    // ERROR MESSAGE
    // ========================================

    function showError(message) {

        if (uploadError) {

            uploadError.textContent = message;

            uploadError.hidden = false;
        }
    }

    function hideError() {

        if (uploadError) {

            uploadError.textContent = "";

            uploadError.hidden = true;
        }
    }

    // ========================================
    // CLEAR PREVIEW
    // ========================================

    function clearPreview() {

        previewUrls.forEach(function (url) {

            URL.revokeObjectURL(url);

        });

        previewUrls = [];

        imagePreview.replaceChildren();

        if (uploadFooter) {

            uploadFooter.hidden = true;
        }

        if (fileCount) {

            fileCount.textContent = "";
        }
    }

    // ========================================
    // VALIDATE IMAGES
    // ========================================

    function validateFiles(files) {

        if (files.length > maxFiles) {

            return "You can upload a maximum of 5 images.";
        }

        for (const file of files) {

            if (!allowedTypes.includes(file.type)) {

                return "Only JPG, PNG and WEBP images are allowed.";
            }

            if (file.size <= 0 || file.size > maxSize) {

                return "Each image must be valid and no larger than 5 MB.";
            }
        }

        return "";
    }

    // ========================================
    // DISPLAY IMAGE PREVIEW
    // ========================================

    function displayImages(files) {

        clearPreview();

        hideError();

        const error = validateFiles(files);

        if (error) {

            imageInput.value = "";

            showError(error);

            return;
        }

        Array.from(files).forEach(function (file) {

            const previewItem = document.createElement("div");

            previewItem.className = "rc-preview-item";

            const image = document.createElement("img");

            const imageUrl = URL.createObjectURL(file);

            previewUrls.push(imageUrl);

            image.src = imageUrl;

            image.alt = "Complaint photo preview";

            const imageName = document.createElement("span");

            imageName.className = "rc-preview-name";

            imageName.textContent = file.name;

            previewItem.appendChild(image);

            previewItem.appendChild(imageName);

            imagePreview.appendChild(previewItem);

        });

        if (files.length > 0) {

            if (uploadFooter) {

                uploadFooter.hidden = false;
            }

            if (fileCount) {

                fileCount.textContent =
                    files.length + " of 5 images selected";
            }
        }
    }

    // ========================================
    // FILE INPUT CHANGE
    // ========================================

    imageInput.addEventListener("change", function () {

        displayImages(imageInput.files);

    });

    // ========================================
    // DRAG AND DROP
    // ========================================

    if (uploadZone) {

        uploadZone.addEventListener("dragover", function (event) {

            event.preventDefault();

            uploadZone.classList.add("drag-active");

        });

        uploadZone.addEventListener("dragleave", function (event) {

            if (!uploadZone.contains(event.relatedTarget)) {

                uploadZone.classList.remove("drag-active");
            }

        });

        uploadZone.addEventListener("drop", function (event) {

            event.preventDefault();

            uploadZone.classList.remove("drag-active");

            const droppedFiles = event.dataTransfer.files;

            const error = validateFiles(droppedFiles);

            if (error) {

                showError(error);

                return;
            }

            try {

                const dataTransfer = new DataTransfer();

                Array.from(droppedFiles).forEach(function (file) {

                    dataTransfer.items.add(file);

                });

                imageInput.files = dataTransfer.files;

                displayImages(imageInput.files);

            } catch (error) {

                showError(
                    "Drag and drop is unavailable. Please use Browse Files."
                );
            }

        });
    }

    // ========================================
    // REMOVE ALL IMAGES
    // ========================================

    if (clearImages) {

        clearImages.addEventListener("click", function () {

            imageInput.value = "";

            clearPreview();

            hideError();

        });
    }

    // ========================================
    // FORM SUBMISSION
    // ========================================

    if (form) {

        form.addEventListener("submit", function (event) {

            const error = validateFiles(imageInput.files);

            if (error) {

                event.preventDefault();

                showError(error);

                uploadZone?.scrollIntoView({
                    behavior: "smooth",
                    block: "center"
                });
            }

        });
    }

    // Release preview URLs

    window.addEventListener("pagehide", function (event) {

        if (!event.persisted) {

            previewUrls.forEach(function (url) {

                URL.revokeObjectURL(url);

            });
        }

    });

});