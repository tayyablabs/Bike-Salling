/*
 * Warn before leaving a form with unsaved changes.
 * Usage: <form data-guard-unsaved>
 */
(function () {
    "use strict";

    document.querySelectorAll("form[data-guard-unsaved]").forEach(function (form) {
        var dirty = false;
        var submitting = false;

        form.addEventListener("input", function () {
            dirty = true;
        });

        form.addEventListener("change", function () {
            dirty = true;
        });

        form.addEventListener("submit", function (event) {
            submitting = true;
            // A cancelled submit (validation or "Cancel") must keep the warning.
            window.setTimeout(function () {
                if (event.defaultPrevented) {
                    submitting = false;
                }
            }, 0);
        });

        window.addEventListener("beforeunload", function (event) {
            if (!dirty || submitting) {
                return;
            }

            event.preventDefault();
            event.returnValue = "";
        });
    });
})();
