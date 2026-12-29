/*
 * Stops a POST form (bid, payment, listing) being sent twice.
 * This helps the user only; PHP must still reject duplicate requests.
 */
(function () {
    "use strict";

    // On window, so it runs after the form's own validation and confirm handlers.
    window.addEventListener("submit", function (event) {
        var form = event.target;

        if (event.defaultPrevented || form.method !== "post" || form.target === "_blank") {
            return;
        }

        if (form.dataset.bbSending) {
            event.preventDefault();
            return;
        }

        form.dataset.bbSending = "1";
        form.setAttribute("aria-busy", "true");
    });

    // Restore forms when the user comes back with the Back button.
    window.addEventListener("pageshow", function () {
        document.querySelectorAll("form[data-bb-sending]").forEach(function (form) {
            delete form.dataset.bbSending;
            form.removeAttribute("aria-busy");
        });
    });
})();
