/*
 * Copy the current page URL (listing share button).
 * Usage: <button data-copy-url>Copy link</button>
 */
(function () {
    "use strict";

    document.querySelectorAll("[data-copy-url]").forEach(function (button) {
        var original = button.innerHTML;

        var showCopied = function (copied) {
            button.innerHTML = '<i class="bi ' + (copied ? "bi-check2" : "bi-x-lg") + ' me-1"></i>'
                + (copied ? "Copied!" : "Copy failed");

            window.setTimeout(function () {
                button.innerHTML = original;
            }, 2000);
        };

        button.addEventListener("click", function () {
            var url = window.location.href;

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(url).then(function () {
                    showCopied(true);
                }).catch(function () {
                    showCopied(false);
                });
                return;
            }

            var helper = document.createElement("textarea");
            helper.value = url;
            helper.setAttribute("readonly", "");
            helper.style.position = "fixed";
            helper.style.opacity = "0";
            document.body.appendChild(helper);
            helper.select();

            var copied = false;

            try {
                copied = document.execCommand("copy");
            } catch (error) {
                copied = false;
            }

            document.body.removeChild(helper);
            showCopied(copied);
        });
    });
})();
