/*
 * Flash messages: auto-dismiss success and info alerts after a short
 * reading window. Error alerts stay until the user closes them.
 */
(function () {
    "use strict";

    // Only closable messages disappear, and never while being read or focused.
    document.querySelectorAll(".alert-success.alert-dismissible, .alert-info.alert-dismissible").forEach(function (alert) {
        var delay = Math.max(8000, alert.textContent.trim().length * 100);
        var timer;

        var stop = function () {
            window.clearTimeout(timer);
        };

        var start = function () {
            stop();
            timer = window.setTimeout(function () {
                if (alert.isConnected && window.bootstrap && !alert.matches(":hover, :focus-within")) {
                    window.bootstrap.Alert.getOrCreateInstance(alert).close();
                }
            }, delay);
        };

        alert.addEventListener("mouseenter", stop);
        alert.addEventListener("focusin", stop);
        alert.addEventListener("mouseleave", start);
        alert.addEventListener("focusout", start);
        start();
    });
})();
