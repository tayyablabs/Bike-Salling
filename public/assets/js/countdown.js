/*
 * Live auction countdowns.
 * An element with data-countdown-reload refreshes the page once after the
 * countdown reaches zero, so the server can render the final auction state.
 */
(function () {
    "use strict";

    var countdowns = document.querySelectorAll("[data-countdown]");
    var hasMarketplace = document.querySelector("#bikes") !== null;

    if (countdowns.length === 0 && !hasMarketplace) {
        return;
    }

    var pad = function (value) {
        return value < 10 ? "0" + value : String(value);
    };

    // Optional: <body data-server-now="<?= date('c') ?>"> corrects a wrong device clock.
    var serverNow = Date.parse(document.body.getAttribute("data-server-now") || "");
    var offset = Number.isNaN(serverNow) ? 0 : serverNow - Date.now();

    // Reload at most once per auction end time, even across page loads.
    var reloadOnce = function (end) {
        var key = "bb-ended:" + window.location.pathname + window.location.search + ":" + end;
        try {
            if (window.sessionStorage.getItem(key)) {
                return;
            }
            window.sessionStorage.setItem(key, "1");
        } catch (error) {
            return; // Without storage a reload loop cannot be prevented.
        }
        window.bbCountdownReloaded = true;
        window.setTimeout(function () {
            window.location.reload();
        }, 4000);
    };

    var render = function () {
        var now = Date.now() + offset;

        countdowns.forEach(function (element) {
            var raw = element.getAttribute("data-countdown");
            var end = raw ? Date.parse(raw) : NaN;

            if (Number.isNaN(end)) {
                return;
            }

            var seconds = Math.max(0, Math.floor((end - now) / 1000));

            if (seconds <= 0) {
                element.textContent = "Ended";
                element.classList.add("text-secondary");

                if (element.hasAttribute("data-countdown-reload") && !window.bbCountdownReloaded) {
                    reloadOnce(end);
                }

                return;
            }

            var days = Math.floor(seconds / 86400);
            var hours = Math.floor((seconds % 86400) / 3600);
            var minutes = Math.floor((seconds % 3600) / 60);
            var secs = seconds % 60;

            if (days > 0) {
                element.textContent = days + "d " + pad(hours) + "h " + pad(minutes) + "m";
            } else if (hours > 0) {
                element.textContent = pad(hours) + "h " + pad(minutes) + "m " + pad(secs) + "s";
            } else {
                element.textContent = pad(minutes) + "m " + pad(secs) + "s";
            }
        });
    };

    document.addEventListener("bb:marketplace-updated", function () {
        countdowns = document.querySelectorAll("[data-countdown]");
        render();
    });

    render();
    window.setInterval(render, 1000);
})();
