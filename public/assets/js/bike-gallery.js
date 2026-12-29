(function () {
    "use strict";

    document.addEventListener("slid.bs.carousel", function (event) {
        var gallery = event.target.closest(".bb-bike-gallery");
        var status = gallery && gallery.querySelector("[data-bike-gallery-status]");
        if (!status) {
            return;
        }

        var slides = gallery.querySelectorAll(".carousel-item");
        var index = Array.prototype.indexOf.call(slides, event.relatedTarget);
        if (index !== -1 && slides.length > 1) {
            status.textContent = "Showing photo " + (index + 1) + " of " + slides.length;
            status.dispatchEvent(new CustomEvent("bb:gallery-slide", { bubbles: true }));
        }
    });

    var modalElement = document.getElementById("bb-gallery-modal");

    if (!modalElement || !window.bootstrap || !window.bootstrap.Modal) {
        return;
    }

    var modal = window.bootstrap.Modal.getOrCreateInstance(modalElement);
    var titleElement = modalElement.querySelector("[data-gallery-title]");
    var imageElement = modalElement.querySelector("[data-gallery-image]");
    var counterElement = modalElement.querySelector("[data-gallery-counter]");
    var thumbsElement = modalElement.querySelector("[data-gallery-thumbs]");
    var prevButton = modalElement.querySelector("[data-gallery-prev]");
    var nextButton = modalElement.querySelector("[data-gallery-next]");
    var sampleNote = modalElement.querySelector("[data-gallery-sample]");
    var detailLink = modalElement.querySelector("[data-gallery-detail-link]");

    var state = {
        images: [],
        index: 0,
        title: "",
        trigger: null
    };

    function update() {
        var total = state.images.length;
        if (!total) {
            return;
        }

        var image = state.images[state.index] || state.images[0];
        var altSuffix = state.title ? " of " + state.title : "";
        imageElement.src = image.url;
        imageElement.alt = "Photo " + (state.index + 1) + altSuffix;
        counterElement.textContent = "Photo " + (state.index + 1) + " of " + total;
        sampleNote.hidden = !image.sample;

        var single = total <= 1;
        prevButton.hidden = single;
        nextButton.hidden = single;

        Array.prototype.forEach.call(thumbsElement.children, function (thumb, index) {
            var active = index === state.index;
            thumb.classList.toggle("active", active);
            thumb.setAttribute("aria-selected", active ? "true" : "false");
            thumb.setAttribute("tabindex", active ? "0" : "-1");
            if (active) {
                if (typeof thumb.scrollIntoView === "function") {
                    thumb.scrollIntoView({ block: "nearest", inline: "nearest" });
                }
            }
        });
    }

    function goTo(index) {
        var total = state.images.length;
        if (!total) {
            return;
        }
        state.index = ((index % total) + total) % total;
        update();
    }

    function buildThumbs() {
        thumbsElement.innerHTML = "";

        state.images.forEach(function (image, index) {
            var thumb = document.createElement("button");
            thumb.type = "button";
            thumb.className = "bb-gallery-thumb";
            thumb.setAttribute("role", "tab");
            thumb.setAttribute("aria-label", "Show photo " + (index + 1) + " of " + state.images.length);

            var thumbImage = document.createElement("img");
            thumbImage.src = image.url;
            thumbImage.alt = "";
            thumbImage.loading = "lazy";
            thumb.appendChild(thumbImage);

            thumb.addEventListener("click", function () {
                goTo(index);
            });

            thumbsElement.appendChild(thumb);
        });

        thumbsElement.hidden = state.images.length <= 1;
    }

    function parseImages(trigger) {
        var raw = trigger.getAttribute("data-gallery-images");

        if (!raw) {
            var sourceSelector = trigger.getAttribute("data-gallery-source");
            var source = sourceSelector ? document.querySelector(sourceSelector) : null;
            if (source) {
                raw = source.textContent;
            }
        }

        if (!raw) {
            return [];
        }

        try {
            var parsed = JSON.parse(raw);
            if (!Array.isArray(parsed)) {
                return [];
            }

            return parsed
                .map(function (item) {
                    if (typeof item === "string") {
                        return { url: item, sample: false };
                    }
                    return {
                        url: String(item && item.url ? item.url : ""),
                        sample: Boolean(item && item.sample)
                    };
                })
                .filter(function (item) {
                    return item.url !== "";
                });
        } catch (error) {
            return [];
        }
    }

    document.addEventListener("click", function (event) {
            var trigger = event.target.closest("[data-bike-gallery-open]");
            if (!trigger) {
                return;
            }

            var images = parseImages(trigger);
            if (!images.length) {
                return;
            }

            state.images = images;
            state.title = trigger.getAttribute("data-gallery-title") || "Bike photos";
            state.trigger = trigger;

            var start = parseInt(trigger.getAttribute("data-gallery-start") || "0", 10);
            if (isNaN(start) || start < 0) {
                start = 0;
            }
            state.index = Math.min(start, images.length - 1);

            titleElement.textContent = state.title;

            var detailUrl = trigger.getAttribute("data-gallery-url");
            var hideDetailLink = trigger.getAttribute("data-gallery-hide-detail-link") === "1";
            if (detailUrl && !hideDetailLink) {
                detailLink.href = detailUrl;
                detailLink.hidden = false;
            } else {
                detailLink.hidden = true;
            }

            buildThumbs();
            update();
            modal.show();
    });

    prevButton.addEventListener("click", function () {
        goTo(state.index - 1);
    });

    nextButton.addEventListener("click", function () {
        goTo(state.index + 1);
    });

    modalElement.addEventListener("keydown", function (event) {
        if (event.key === "ArrowLeft") {
            event.preventDefault();
            goTo(state.index - 1);
        } else if (event.key === "ArrowRight") {
            event.preventDefault();
            goTo(state.index + 1);
        } else if (event.key === "Home") {
            event.preventDefault();
            goTo(0);
        } else if (event.key === "End") {
            event.preventDefault();
            goTo(state.images.length - 1);
        }
    });

    modalElement.addEventListener("hidden.bs.modal", function () {
        imageElement.removeAttribute("src");
        if (state.trigger && state.trigger.isConnected && typeof state.trigger.focus === "function") {
            state.trigger.focus();
        }
    });
})();
