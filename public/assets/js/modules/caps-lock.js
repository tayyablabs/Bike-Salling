/*
 * Caps Lock warning for password fields (login and signup).
 */
(function () {
    "use strict";

    document.querySelectorAll('input[type="password"]').forEach(function (input) {
        var warning = document.createElement("div");
        var anchor = input.closest(".input-group") || input;

        warning.className = "form-text text-warning d-none bb-caps-warning";
        warning.innerHTML = '<i class="bi bi-exclamation-triangle me-1"></i>Caps Lock is on.';
        anchor.insertAdjacentElement("afterend", warning);

        var update = function (event) {
            if (typeof event.getModifierState !== "function") {
                return;
            }

            warning.classList.toggle("d-none", !event.getModifierState("CapsLock"));
        };

        input.addEventListener("keydown", update);
        input.addEventListener("keyup", update);
        input.addEventListener("blur", function () {
            warning.classList.add("d-none");
        });
    });
})();
