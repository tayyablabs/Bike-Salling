/*
 * Flash messages: auto-dismiss success and info alerts after a short
 * reading window. Error alerts stay until the user closes them.
 */
(function () {
    "use strict";

    document.querySelectorAll(".alert-success, .alert-info").forEach(function (alert) {
        window.setTimeout(function () {
            if (!alert.isConnected || !window.bootstrap) {
                return;
            }

            window.bootstrap.Alert.getOrCreateInstance(alert).close();
        }, 7000);
    });
})();
