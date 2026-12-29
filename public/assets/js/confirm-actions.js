/*
 * Destructive actions: ask for confirmation before submitting a form or
 * following a link that carries a data-confirm message.
 */
(function () {
    "use strict";

    document.querySelectorAll("[data-confirm]").forEach(function (element) {
        var message = element.getAttribute("data-confirm");

        if (!message) {
            return;
        }

        var eventName = element.tagName === "FORM" ? "submit" : "click";

        element.addEventListener(eventName, function (event) {
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
})();
