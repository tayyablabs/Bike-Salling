/*
 * Password visibility: show/hide the password in an associated input
 * and swap the eye icon.
 */
(function () {
    "use strict";

    document.querySelectorAll("[data-toggle-password]").forEach(function (button) {
        var target = document.querySelector(button.getAttribute("data-toggle-password") || "");
        var icon = button.querySelector("i");

        if (!target) {
            return;
        }

        button.addEventListener("click", function () {
            var show = target.type === "password";
            target.type = show ? "text" : "password";
            button.setAttribute("aria-label", show ? "Hide password" : "Show password");

            if (icon) {
                icon.className = show ? "bi bi-eye-slash" : "bi bi-eye";
            }
        });
    });
})();
