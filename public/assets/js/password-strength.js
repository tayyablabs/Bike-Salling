/*
 * Password strength meter.
 * Usage: <div data-password-strength="#signup-password"></div>
 */
(function () {
    "use strict";

    var meter = document.querySelector("[data-password-strength]");

    if (!meter) {
        return;
    }

    var input = document.querySelector(meter.getAttribute("data-password-strength") || "");
    var bar = document.createElement("div");
    var fill = document.createElement("span");
    var label = document.createElement("div");

    bar.className = "bb-strength-bar";
    label.className = "small mt-1 bb-strength-label";
    label.setAttribute("aria-live", "polite");
    bar.appendChild(fill);
    meter.append(bar, label);

    var strengthState = function (value) {
        if (value === "") {
            return { score: 0, label: "", className: "" };
        }

        var score = 0;

        if (value.length >= 8) score++;
        if (value.length >= 12) score++;
        if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score++;
        if (/\d/.test(value)) score++;
        if (/[^A-Za-z0-9]/.test(value)) score++;

        if (score <= 1) return { score: score, label: "Very weak", className: "bg-danger" };
        if (score === 2) return { score: score, label: "Weak", className: "bg-warning" };
        if (score === 3) return { score: score, label: "Fair", className: "bg-info" };
        if (score === 4) return { score: score, label: "Good", className: "bg-primary" };

        return { score: score, label: "Strong", className: "bg-success" };
    };

    var render = function () {
        var state = strengthState(input ? input.value : "");

        bar.classList.toggle("d-none", state.score === 0);
        label.textContent = state.score === 0 ? "" : "Password strength: " + state.label;
        fill.className = state.className;
        fill.style.width = Math.max(8, state.score * 20) + "%";
    };

    if (input) {
        input.addEventListener("input", render);
        render();
    }
})();
