(function () {
    "use strict";

    var root = document.documentElement;
    var toolbar = document.querySelector(".bb-accessibility");

    if (!toolbar) {
        return;
    }

    var toggle = toolbar.querySelector(".bb-accessibility-toggle");
    var panel = toolbar.querySelector(".bb-accessibility-panel");
    var closeButton = toolbar.querySelector(".bb-accessibility-close");
    var textOutput = toolbar.querySelector("[data-a11y-text-output]");
    var themeSelect = toolbar.querySelector("[data-a11y-theme]");
    var statusOutput = toolbar.querySelector("[data-a11y-status]");
    var textButtons = toolbar.querySelectorAll("[data-a11y-text]");
    var preferenceKey = "bb-accessibility-preferences";
    var scaleSteps = [1, 1.125, 1.25, 1.5, 1.75, 2];
    var themeClasses = {
        light: "bb-theme-light",
        dark: "bb-theme-dark",
        modern: "bb-theme-modern",
        "dark-modern": "bb-theme-dark-modern"
    };
    var preferences = {
        textScale: 1,
        theme: "system",
        highContrast: false,
        underlineLinks: false,
        readableFont: false,
        textSpacing: false,
        focusHighlight: false,
        reduceMotion: window.matchMedia
            ? window.matchMedia("(prefers-reduced-motion: reduce)").matches
            : false
    };
    var preferenceClasses = {
        highContrast: "bb-high-contrast",
        underlineLinks: "bb-underline-links",
        readableFont: "bb-readable-font",
        textSpacing: "bb-text-spacing",
        focusHighlight: "bb-focus-highlight",
        reduceMotion: "bb-reduced-motion"
    };

    function applyTheme() {
        var selectedTheme = preferences.theme;
        if (selectedTheme === "system") {
            selectedTheme = window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches
                ? "dark"
                : "light";
        }

        Object.keys(themeClasses).forEach(function (key) {
            root.classList.toggle(themeClasses[key], key === selectedTheme);
        });
        root.setAttribute(
            "data-bs-theme",
            selectedTheme === "dark" || selectedTheme === "dark-modern" ? "dark" : "light"
        );
    }

    function loadPreferences() {
        try {
            var saved = JSON.parse(window.localStorage.getItem(preferenceKey) || "null");
            if (!saved || typeof saved !== "object") {
                return;
            }

            if (scaleSteps.indexOf(saved.textScale) !== -1) {
                preferences.textScale = saved.textScale;
            }
            if (["system", "light", "dark", "modern", "dark-modern"].indexOf(saved.theme) !== -1) {
                preferences.theme = saved.theme;
            }
            Object.keys(preferenceClasses).forEach(function (key) {
                preferences[key] = saved[key] === true;
            });
        } catch (error) {
            // Storage may be unavailable in private browsing; defaults still work.
        }
    }

    function savePreferences() {
        try {
            window.localStorage.setItem(preferenceKey, JSON.stringify(preferences));
        } catch (error) {
            // The toolbar remains usable for the current page without storage.
        }
    }

    function renderPreferences() {
        var step = scaleSteps.indexOf(preferences.textScale);
        var percentage = preferences.textScale * 100;
        var percentageLabel = (Number.isInteger(percentage) ? percentage : percentage.toFixed(1)) + "%";
        root.style.fontSize = percentageLabel;
        textOutput.textContent = percentageLabel;
        themeSelect.value = preferences.theme;

        textButtons.forEach(function (button) {
            var action = button.getAttribute("data-a11y-text");
            button.disabled = (action === "decrease" && step <= 0)
                || (action === "increase" && step >= scaleSteps.length - 1);
        });

        Object.keys(preferenceClasses).forEach(function (key) {
            root.classList.toggle(preferenceClasses[key], preferences[key]);
            toolbar.querySelector('[data-a11y-toggle="' + key + '"]')
                .setAttribute("aria-pressed", String(preferences[key]));
        });
        applyTheme();
    }

    function setPanelOpen(open) {
        panel.hidden = !open;
        toggle.setAttribute("aria-expanded", String(open));
        toggle.setAttribute("aria-label", open ? "Close accessibility options" : "Open accessibility options");

        if (open) {
            panel.querySelector("button:not(:disabled)").focus();
        } else {
            toggle.focus();
        }
    }

    toggle.addEventListener("click", function () {
        setPanelOpen(panel.hidden);
    });

    closeButton.addEventListener("click", function () {
        setPanelOpen(false);
    });

    themeSelect.addEventListener("change", function () {
        preferences.theme = themeSelect.value;
        renderPreferences();
        savePreferences();
        statusOutput.textContent = "Color theme updated.";
    });

    panel.addEventListener("click", function (event) {
        var button = event.target.closest("[data-a11y-text], [data-a11y-toggle], [data-a11y-reset], [data-a11y-preset]");
        if (!button) {
            return;
        }

        if (button.getAttribute("data-a11y-preset") === "reading") {
            preferences.textScale = 1.125;
            preferences.highContrast = true;
            preferences.underlineLinks = true;
            preferences.readableFont = true;
            preferences.textSpacing = true;
            preferences.focusHighlight = true;
            preferences.reduceMotion = true;
            statusOutput.textContent = "Accessible reading preset applied. You can adjust any option above.";
        } else if (button.hasAttribute("data-a11y-reset")) {
            preferences.textScale = 1;
            preferences.theme = "system";
            Object.keys(preferenceClasses).forEach(function (key) {
                preferences[key] = key === "reduceMotion" && window.matchMedia
                    ? window.matchMedia("(prefers-reduced-motion: reduce)").matches
                    : false;
            });
            statusOutput.textContent = "Accessibility options reset to system preferences.";
        } else if (button.hasAttribute("data-a11y-text")) {
            var textAction = button.getAttribute("data-a11y-text");
            var currentStep = scaleSteps.indexOf(preferences.textScale);
            if (textAction === "reset") {
                preferences.textScale = 1;
            } else if (textAction === "increase" && currentStep < scaleSteps.length - 1) {
                preferences.textScale = scaleSteps[currentStep + 1];
            } else if (textAction === "decrease" && currentStep > 0) {
                preferences.textScale = scaleSteps[currentStep - 1];
            }
        } else {
            var preference = button.getAttribute("data-a11y-toggle");
            if (Object.prototype.hasOwnProperty.call(preferences, preference)) {
                preferences[preference] = !preferences[preference];
            }
        }

        renderPreferences();
        savePreferences();
        button.focus();
    });

    var colorScheme = window.matchMedia ? window.matchMedia("(prefers-color-scheme: dark)") : null;
    if (colorScheme) {
        colorScheme.addEventListener("change", function () {
            if (preferences.theme === "system") {
                applyTheme();
            }
        });
    }

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape" && !panel.hidden) {
            setPanelOpen(false);
        }
    });

    loadPreferences();
    renderPreferences();
})();
