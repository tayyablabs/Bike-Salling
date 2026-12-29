/*
 * Bike Bazaar shared JavaScript helpers.
 * Loaded before the other modules so BB.formatBytes, BB.debounce, and
 * BB.formatPKR are available everywhere.
 */
window.BB = window.BB || {};

(function (BB) {
    "use strict";

    BB.formatBytes = function (bytes) {
        if (!bytes || bytes < 0) {
            return "0 B";
        }

        var units = ["B", "KB", "MB", "GB"];
        var index = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
        var value = bytes / Math.pow(1024, index);

        return (index === 0 ? String(Math.round(value)) : value.toFixed(1)) + " " + units[index];
    };

    BB.debounce = function (callback, delay) {
        var timer = null;

        return function () {
            var args = arguments;
            var context = this;

            window.clearTimeout(timer);
            timer = window.setTimeout(function () {
                callback.apply(context, args);
            }, delay);
        };
    };

    BB.formatPKR = function (value) {
        return "PKR " + Math.round(value).toLocaleString("en-US");
    };
})(window.BB);
