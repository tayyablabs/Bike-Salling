(function ($) {
    "use strict";

    $(function () {
        $(document).on("submit", ".bb-feedback-form", function (event) {
            event.preventDefault();

            var $form = $(this);
            var $button = $form.find('button[type="submit"]');
            var $status = $form.find(".bb-feedback-status");

            if (!$status.length) {
                $status = $('<div class="col-12 bb-feedback-status small" role="status" aria-live="polite"></div>');
                $form.append($status);
            }

            $button.prop("disabled", true);
            $status.removeClass("text-danger text-success").text("Submitting your review...");

            $.ajax({
                url: $form.attr("action"),
                method: "POST",
                data: $form.serialize(),
                dataType: "json"
            }).done(function (response) {
                if (!response || response.success === false || response.ok === false || !response.message) {
                    $status.addClass("text-danger").text((response && response.message)
                        || "Your review could not be submitted. Please try again.");
                    $button.prop("disabled", false);
                    return;
                }

                var stars = "★".repeat(Math.max(0, Math.min(5, parseInt(response.rating, 10) || 0)));
                var $success = $('<div class="alert alert-success mb-0 d-flex flex-wrap align-items-center gap-2"></div>');
                $success.append($("<i>").addClass("bi bi-check-circle"));
                $success.append($("<span>").text(response.message + " " + stars));
                $form.replaceWith($success);
            }).fail(function (xhr) {
                var response = xhr.responseJSON;
                var message = response && response.message
                    ? response.message
                    : "Your review could not be submitted. Please try again.";
                $status.addClass("text-danger").text(message);
                $button.prop("disabled", false);
            });
        });
    });
})(jQuery);
