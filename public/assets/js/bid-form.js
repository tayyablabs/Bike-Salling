/*
 * Bid form: validate the amount against the minimum and increment, show
 * live feedback, and confirm before placing a binding bid.
 * Usage: <form data-bid-form data-min-bid="..." data-increment="...">
 */
(function () {
    "use strict";

    document.querySelectorAll("[data-bid-form]").forEach(function (form) {
        var amountInput = form.querySelector('input[name="amount"]');
        var submitButton = form.querySelector('button[type="submit"]');

        if (!amountInput) {
            return;
        }

        var minimum = parseFloat(form.getAttribute("data-min-bid") || amountInput.getAttribute("min") || "0");
        var increment = parseFloat(form.getAttribute("data-increment") || amountInput.getAttribute("step") || "0");
        var feedback = document.createElement("div");

        if (!Number.isFinite(minimum) || minimum < 0) {
            minimum = 0;
        }

        if (!Number.isFinite(increment) || increment <= 0) {
            increment = 1;
        }

        feedback.className = "form-text bb-bid-feedback";
        feedback.setAttribute("aria-live", "polite");
        amountInput.insertAdjacentElement("afterend", feedback);

        var validate = function () {
            var value = parseFloat(amountInput.value);
            var aligned = true;
            var message = "";

            if (Number.isFinite(value) && value >= minimum && increment > 0) {
                var steps = (value - minimum) / increment;
                aligned = Math.abs(steps - Math.round(steps)) < 1e-6;
            }

            var valid = Number.isFinite(value) && value >= minimum && aligned;

            if (amountInput.value === "") {
                message = "Enter the amount you want to bid.";
            } else if (!Number.isFinite(value)) {
                message = "Enter a valid number.";
            } else if (value < minimum) {
                message = "The minimum next bid is " + window.BB.formatPKR(minimum) + ".";
            } else if (!aligned) {
                message = "Increase your bid in steps of " + window.BB.formatPKR(increment)
                    + " (for example " + window.BB.formatPKR(minimum) + ").";
            } else {
                message = "You are bidding " + window.BB.formatPKR(value) + ". Bids are binding.";
            }

            amountInput.classList.toggle("is-invalid", amountInput.value !== "" && !valid);
            feedback.classList.toggle("text-danger", amountInput.value !== "" && !valid);
            feedback.classList.toggle("text-success", valid);
            feedback.textContent = message;

            if (submitButton) {
                submitButton.disabled = amountInput.value !== "" && !valid;
            }

            return valid;
        };

        amountInput.addEventListener("input", validate);
        amountInput.addEventListener("change", validate);
        validate();

        form.addEventListener("submit", function (event) {
            if (!validate()) {
                event.preventDefault();
                amountInput.focus();
                return;
            }

            var value = parseFloat(amountInput.value);

            if (!window.confirm("Place a binding bid of " + window.BB.formatPKR(value) + "? This cannot be undone.")) {
                event.preventDefault();
            }
        });
    });
})();
