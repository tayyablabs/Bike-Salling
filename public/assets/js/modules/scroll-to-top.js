(function () {
    "use strict";

    var button = document.querySelector(".bb-back-to-top");
    if (!button) {
        return;
    }

    var scheduled = false;

    function updateVisibility() {
        button.hidden = window.scrollY < 400;
        scheduled = false;
    }

    window.addEventListener("scroll", function () {
        if (!scheduled) {
            scheduled = true;
            window.requestAnimationFrame(updateVisibility);
        }
    }, { passive: true });

    button.addEventListener("click", function () {
        var reduceMotion = document.documentElement.classList.contains("bb-reduced-motion")
            || (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
        window.scrollTo({
            top: 0,
            behavior: reduceMotion ? "auto" : "smooth"
        });
    });

    updateVisibility();
})();
