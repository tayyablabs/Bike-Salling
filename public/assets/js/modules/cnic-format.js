/*
 * CNIC auto-formatting: 3410112345671 -> 34101-1234567-1.
 * Usage: <input data-cnic-format>
 */
(function () {
    "use strict";

    document.querySelectorAll("[data-cnic-format]").forEach(function (input) {
        var format = function () {
            var digits = input.value.replace(/\D+/g, "").slice(0, 13);
            var formatted = digits;

            if (digits.length > 5) {
                formatted = digits.slice(0, 5) + "-" + digits.slice(5);
            }

            if (digits.length > 12) {
                formatted = digits.slice(0, 5) + "-" + digits.slice(5, 12) + "-" + digits.slice(12);
            }

            input.value = formatted;
        };

        input.addEventListener("input", format);
        format();
    });
})();
