/*
 * Live character counters for textareas that declare a maxlength.
 */
(function () {
    "use strict";

    document.querySelectorAll("textarea[maxlength]").forEach(function (textarea) {
        var max = parseInt(textarea.getAttribute("maxlength") || "", 10);

        if (!Number.isFinite(max) || max <= 0) {
            return;
        }

        var counter = document.createElement("div");

        counter.className = "form-text text-end bb-char-counter";
        counter.setAttribute("aria-live", "polite");
        textarea.insertAdjacentElement("afterend", counter);

        var render = function () {
            var length = textarea.value.length;

            counter.textContent = length + " / " + max + " characters";
            counter.classList.toggle("text-danger", length >= max * 0.95);
        };

        textarea.addEventListener("input", render);
        render();
    });
})();
