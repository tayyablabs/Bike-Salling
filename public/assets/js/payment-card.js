/*
 * Checkout payment: switch between card and bank-transfer fields, format
 * the card number, and update the non-sensitive card preview.
 */
(function () {
    "use strict";

    var paymentOptions = document.querySelectorAll('input[name="payment_option"]');

    if (paymentOptions.length === 0) {
        return;
    }

    var cardFields = document.getElementById("bb-card-fields");
    var bankFields = document.getElementById("bb-bank-fields");
    var cardNumber = document.querySelector("[data-card-number]");
    var cardPreview = document.querySelector("[data-card-preview]");
    var cardBrand = document.querySelector("[data-card-brand]");
    var cardName = document.querySelector("[data-card-name]");
    var cardExpiry = document.querySelector("[data-card-expiry]");
    var nameInput = document.getElementById("card_name");
    var monthInput = document.getElementById("expiry_month");
    var yearInput = document.getElementById("expiry_year");

    var selectedMethod = function () {
        var selected = document.querySelector('input[name="payment_option"]:checked');

        return selected ? selected.value : "card";
    };

    var syncPaymentFields = function () {
        var cardSelected = selectedMethod() === "card";

        if (cardFields) {
            cardFields.classList.toggle("d-none", !cardSelected);
        }

        if (bankFields) {
            bankFields.classList.toggle("d-none", cardSelected);
        }
    };

    var detectBrand = function (value) {
        var digits = value.replace(/\D+/g, "");

        if (/^4/.test(digits)) return "Visa";
        if (/^5[1-5]/.test(digits)) return "Mastercard";
        if (/^3[47]/.test(digits)) return "American Express";
        if (/^3(?:0[0-5]|[68])/.test(digits)) return "Diners Club";
        if (/^6(?:011|5)/.test(digits)) return "Discover";
        if (/^35/.test(digits)) return "JCB";

        return "Card";
    };

    var formatCardNumber = function (value) {
        var digits = value.replace(/\D+/g, "").slice(0, 19);

        return digits.replace(/(.{4})/g, "$1 ").trim();
    };

    var updatePreview = function () {
        if (cardNumber && cardPreview) {
            var digits = cardNumber.value.replace(/\D+/g, "");
            var masked = digits ? "•••• •••• •••• " + digits.slice(-4) : "•••• •••• •••• ••••";
            cardPreview.textContent = masked;
        }

        if (cardBrand) {
            cardBrand.textContent = cardNumber ? detectBrand(cardNumber.value) : "Card";
        }

        if (cardName && nameInput) {
            cardName.textContent = nameInput.value.trim() !== "" ? nameInput.value.trim().toUpperCase() : "CARDHOLDER NAME";
        }

        if (cardExpiry && monthInput && yearInput) {
            cardExpiry.textContent = (monthInput.value || "MM") + "/" + (yearInput.value ? yearInput.value.slice(-2) : "YY");
        }
    };

    if (cardNumber) {
        cardNumber.addEventListener("input", function () {
            var cursor = cardNumber.selectionStart;
            var digitsBefore = cardNumber.value.slice(0, cursor).replace(/\D+/g, "").length;
            cardNumber.value = formatCardNumber(cardNumber.value);

            var position = 0;
            for (var seen = 0; position < cardNumber.value.length && seen < digitsBefore; position++) {
                if (/\d/.test(cardNumber.value[position])) seen++;
            }
            cardNumber.setSelectionRange(position, position);

            updatePreview();
        });
    }

    [nameInput, monthInput, yearInput].forEach(function (input) {
        if (input) {
            input.addEventListener("input", updatePreview);
            input.addEventListener("change", updatePreview);
        }
    });

    paymentOptions.forEach(function (option) {
        option.addEventListener("change", function () {
            syncPaymentFields();
            updatePreview();
        });
    });

    syncPaymentFields();
    updatePreview();
})();
