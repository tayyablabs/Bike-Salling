/*
 * CNIC auto-formatting: 3410112345671 -> 34101-1234567-1.
 * Usage: <input data-cnic-format>
 */
(function () {
    "use strict";

    document.querySelectorAll("[data-cnic-format]").forEach(function (input) {
        var format = function () {
            var caret = document.activeElement === input ? input.selectionStart : null;
            var digitsBefore = caret === null ? 0 : input.value.slice(0, caret).replace(/\D+/g, "").length;
            var digits = input.value.replace(/\D+/g, "").slice(0, 13);
            var formatted = digits;

            if (digits.length > 5) {
                formatted = digits.slice(0, 5) + "-" + digits.slice(5);
            }

            if (digits.length > 12) {
                formatted = digits.slice(0, 5) + "-" + digits.slice(5, 12) + "-" + digits.slice(12);
            }

            input.value = formatted;

            if (caret !== null) {
                var position = 0;
                for (var seen = 0; position < formatted.length && seen < digitsBefore; position++) {
                    if (/\d/.test(formatted[position])) seen++;
                }
                input.setSelectionRange(position, position);
            }
        };

        input.addEventListener("input", format);
        format();
    });
})();
