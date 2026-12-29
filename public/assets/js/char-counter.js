/*
 * Live character counters for textareas that declare a maxlength.
 */
(function () {
    "use strict";

    document.querySelectorAll("textarea[maxlength]").forEach(function (textarea, index) {
        var max = parseInt(textarea.getAttribute("maxlength") || "", 10);

        if (!Number.isFinite(max) || max <= 0) {
            return;
        }

        var counter = document.createElement("div");

        counter.className = "form-text text-end bb-char-counter";
        counter.id = "bb-counter-" + index;
        textarea.setAttribute("aria-describedby",
            ((textarea.getAttribute("aria-describedby") || "") + " " + counter.id).trim());

        // Screen readers hear a message only near the limit, after typing pauses.
        var announcer = document.createElement("div");
        var timer;
        announcer.className = "visually-hidden";
        announcer.setAttribute("role", "status");
        textarea.insertAdjacentElement("afterend", counter);
        counter.insertAdjacentElement("afterend", announcer);

        var render = function () {
            var length = textarea.value.length;

            counter.textContent = length + " / " + max + " characters";
            counter.classList.toggle("text-danger", length >= max * 0.95);
        };

        textarea.addEventListener("input", function () {
            render();
            window.clearTimeout(timer);
            timer = window.setTimeout(function () {
                var left = max - textarea.value.length;
                announcer.textContent = left <= max * 0.1 ? left + " characters left" : "";
            }, 800);
        });
        render();
    });
})();
