/*
 * Sell form: toggle the fixed-price and auction field groups, update
 * required attributes, and swap the submit button label/icon.
 */
(function () {
    "use strict";

    var listingType = document.querySelector("[data-listing-type]");

    if (!listingType) {
        return;
    }

    var groups = document.querySelectorAll("[data-sale-fields]");
    var submit = listingType.form ? listingType.form.querySelector('button[type="submit"]') : null;
    var submitLabel = submit ? submit.querySelector(".bb-submit-label") || submit : null;
    var icon = submit ? submit.querySelector("i") : null;

    var syncFields = function () {
        var selected = listingType.value;

        groups.forEach(function (group) {
            var active = group.getAttribute("data-sale-fields") === selected;
            var controls = group.querySelectorAll("input, select, textarea");

            group.classList.toggle("d-none", !active);
            controls.forEach(function (control) {
                control.disabled = !active;

                if (!active) {
                    control.required = false;
                } else if (control.name === "price" && selected === "fixed") {
                    control.required = true;
                } else if (selected === "auction" && ["starting_bid", "bid_increment", "auction_end"].indexOf(control.name) !== -1) {
                    control.required = true;
                } else {
                    control.required = false;
                }
            });
        });

        if (submitLabel) {
            submitLabel.textContent = selected === "auction" ? "Start auction" : "Publish listing";
        }

        if (icon) {
            icon.className = selected === "auction" ? "bi bi-hammer me-1" : "bi bi-upload me-1";
        }
    };

    listingType.addEventListener("change", syncFields);
    syncFields();
})();
