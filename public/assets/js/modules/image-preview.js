/*
 * Listing photo preview + client-side validation.
 * Usage:
 *   <input type="file" data-image-preview="#preview-id" data-max-size="5242880">
 *   <div id="preview-id" class="bb-image-preview d-none"></div>
 */
(function () {
    "use strict";

    var allowedTypes = ["image/jpeg", "image/png", "image/webp"];

    document.querySelectorAll('input[type="file"][data-image-preview]').forEach(function (input) {
        var preview = document.querySelector(input.getAttribute("data-image-preview") || "");

        if (!preview) {
            return;
        }

        var maxBytes = parseInt(input.getAttribute("data-max-size") || "", 10);
        var feedback = document.createElement("div");
        var objectUrl = null;

        if (!Number.isFinite(maxBytes) || maxBytes <= 0) {
            maxBytes = 5 * 1024 * 1024;
        }

        feedback.className = "form-text bb-image-feedback";
        feedback.setAttribute("aria-live", "polite");
        input.insertAdjacentElement("afterend", feedback);

        var clearPreview = function () {
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }

            preview.innerHTML = "";
            preview.classList.add("d-none");
        };

        input.addEventListener("change", function () {
            var file = input.files && input.files[0];

            clearPreview();
            input.classList.remove("is-invalid");
            feedback.classList.remove("text-danger");
            feedback.textContent = "";

            if (!file) {
                return;
            }

            if (allowedTypes.indexOf(file.type) === -1) {
                input.classList.add("is-invalid");
                feedback.classList.add("text-danger");
                feedback.textContent = "Choose a JPG, PNG, or WebP image.";
                input.value = "";
                return;
            }

            if (file.size > maxBytes) {
                input.classList.add("is-invalid");
                feedback.classList.add("text-danger");
                feedback.textContent = "That photo is " + window.BB.formatBytes(file.size)
                    + ". The maximum is " + window.BB.formatBytes(maxBytes) + ".";
                input.value = "";
                return;
            }

            objectUrl = URL.createObjectURL(file);

            var image = document.createElement("img");
            image.className = "bb-image-preview-img";
            image.src = objectUrl;
            image.alt = "Selected photo preview";

            var meta = document.createElement("span");
            meta.className = "bb-image-preview-meta";
            meta.textContent = file.name + " · " + window.BB.formatBytes(file.size);

            preview.innerHTML = "";
            preview.append(image, meta);
            preview.classList.remove("d-none");
            feedback.textContent = "Photo looks good. It will be uploaded when you save.";
        });

        window.addEventListener("beforeunload", clearPreview);
    });
})();
