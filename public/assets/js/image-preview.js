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
        var maxFiles = parseInt(input.getAttribute("data-max-files") || "", 10);
        var initialMaxFiles = Number.isFinite(maxFiles) ? Math.max(0, maxFiles) : 1;
        var removePhotoInputs = input.hasAttribute("data-max-files")
            ? document.querySelectorAll("[data-remove-bike-photo]")
            : [];
        var initiallyRemoved = Array.prototype.filter.call(removePhotoInputs, function (checkbox) {
            return checkbox.checked;
        }).length;
        var feedback = document.createElement("div");
        var objectUrls = [];

        if (!Number.isFinite(maxBytes) || maxBytes <= 0) {
            maxBytes = 5 * 1024 * 1024;
        }

        feedback.className = "form-text bb-image-feedback";
        feedback.setAttribute("aria-live", "polite");
        input.insertAdjacentElement("afterend", feedback);

        var clearPreview = function () {
            objectUrls.forEach(function (objectUrl) {
                URL.revokeObjectURL(objectUrl);
            });
            objectUrls = [];

            preview.innerHTML = "";
            preview.classList.add("d-none");
        };

        input.addEventListener("change", function () {
            var files = Array.prototype.slice.call(input.files || []);

            clearPreview();
            input.classList.remove("is-invalid");
            feedback.classList.remove("text-danger");
            feedback.textContent = "";

            if (!files.length) {
                return;
            }

            var allowed = parseInt(input.getAttribute("data-max-files") || "", 10);
            if (!Number.isFinite(allowed)) {
                allowed = initialMaxFiles;
            }

            if (files.length > allowed) {
                input.classList.add("is-invalid");
                feedback.classList.add("text-danger");
                feedback.textContent = "Choose no more than " + allowed + " photos.";
                input.value = "";
                return;
            }

            for (var index = 0; index < files.length; index += 1) {
                var file = files[index];
                if (allowedTypes.indexOf(file.type) === -1) {
                    input.classList.add("is-invalid");
                    feedback.classList.add("text-danger");
                    feedback.textContent = "Choose JPG, PNG, or WebP photos only.";
                    input.value = "";
                    clearPreview();
                    return;
                }

                if (file.size > maxBytes) {
                    input.classList.add("is-invalid");
                    feedback.classList.add("text-danger");
                    feedback.textContent = file.name + " is " + window.BB.formatBytes(file.size)
                        + ". The maximum is " + window.BB.formatBytes(maxBytes) + " per photo.";
                    input.value = "";
                    clearPreview();
                    return;
                }

                var objectUrl = URL.createObjectURL(file);
                objectUrls.push(objectUrl);

                var image = document.createElement("img");
                image.className = "bb-image-preview-img";
                image.src = objectUrl;
                image.alt = "Selected photo " + (index + 1);

                var meta = document.createElement("span");
                meta.className = "bb-image-preview-meta";
                meta.textContent = file.name + " · " + window.BB.formatBytes(file.size);

                preview.append(image, meta);
            }

            preview.classList.remove("d-none");
            feedback.textContent = files.length + (files.length === 1 ? " photo selected." : " photos selected.")
                + " They will be uploaded when you save.";
        });

        Array.prototype.forEach.call(removePhotoInputs, function (checkbox) {
            checkbox.addEventListener("change", function () {
                var removedCount = Array.prototype.filter.call(removePhotoInputs, function (item) {
                    return item.checked;
                }).length;
                input.setAttribute(
                    "data-max-files",
                    String(Math.max(0, initialMaxFiles + removedCount - initiallyRemoved))
                );
            });
        });
    });
})();
