/*
 * Confirm-password match.
 * Usage: <input data-match-password="#signup-password">
 */
(function () {
    "use strict";

    document.querySelectorAll("[data-match-password]").forEach(function (input) {
        var target = document.querySelector(input.getAttribute("data-match-password") || "");

        if (!target) {
            return;
        }

        var feedback = document.createElement("div");
        var anchor = input.closest(".input-group") || input;

        feedback.className = "invalid-feedback";
        feedback.setAttribute("data-field-feedback", "");
        anchor.insertAdjacentElement("afterend", feedback);

        var validate = function () {
            var value = input.value;
            var matches = value === "" || value === target.value;

            input.classList.toggle("is-invalid", !matches);
            input.classList.toggle("is-valid", matches && value !== "");
            input.setCustomValidity(matches ? "" : "Passwords do not match.");
            feedback.textContent = matches ? "" : "Passwords do not match.";
            feedback.classList.toggle("d-block", !matches);
        };

        input.addEventListener("input", validate);
        input.addEventListener("blur", validate);
        target.addEventListener("input", function () {
            if (input.value !== "") {
                validate();
            }
        });
    });
})();
