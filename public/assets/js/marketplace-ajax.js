(function ($) {
    "use strict";

    $(function () {
        var $section = $("#bikes");
        var activeRequest = null;

        if (!$section.length) {
            return;
        }

        // Keeps JSON <script> data (used by the gallery) and removes runnable scripts.
        function parseSection(html) {
            var section = new DOMParser().parseFromString(html, "text/html").getElementById("bikes");
            if (!section) {
                return $();
            }
            section.querySelectorAll('script:not([type="application/json"])').forEach(function (script) {
                script.remove();
            });
            return $(document.importNode(section, true));
        }

        function setLoadMore(nextHref) {
            var $button = $("#marketplace-load-more");

            if (!nextHref) {
                $("#marketplace-load-more-wrap").remove();
                return;
            }

            if (!$button.length) {
                $button = $('<div class="text-center mt-3" id="marketplace-load-more-wrap"><button id="marketplace-load-more" class="btn btn-outline-dark" type="button">Load more bikes</button></div>')
                    .appendTo($section)
                    .find("#marketplace-load-more");
            }

            $button.data("next-page", nextHref);
        }

        function refreshLoadMore() {
            var $nextLink = $section.find('.bb-pagination a[aria-label="Next page"]').filter(function () {
                return !$(this).closest(".disabled").length;
            }).first();

            setLoadMore($nextLink.attr("href") || null);
        }

        function loadListings(href, updateHistory) {
            var requestUrl = new URL(href, window.location.href);

            if (requestUrl.origin !== window.location.origin) {
                return;
            }

            requestUrl.hash = "";

            if (activeRequest) {
                activeRequest.abort();
            }

            var request = $.ajax({
                url: requestUrl.href,
                method: "GET",
                dataType: "html"
            });
            activeRequest = request;
            $section.attr("aria-busy", "true");
            $("#marketplace-ajax-status").text("Updating motorcycle listings...");

            request.done(function (html) {
                var $updatedSection = parseSection(html);

                if (!$updatedSection.length) {
                    $("#marketplace-ajax-status").text("The listings could not be updated. Please try again.");
                    return;
                }

                var hadFocus = $section[0].contains(document.activeElement);
                $section.empty().append($updatedSection.contents());
                refreshLoadMore();

                if (updateHistory) {
                    requestUrl.hash = "bikes";
                    window.history.pushState({}, "", requestUrl.href);
                }

                $("#marketplace-ajax-status").text("Motorcycle listings updated.");
                if (hadFocus) {
                    $section.attr("tabindex", "-1")[0].focus({ preventScroll: true });
                }
                document.dispatchEvent(new CustomEvent("bb:marketplace-updated"));
            });

            request.fail(function (_, status) {
                if (status !== "abort") {
                    $("#marketplace-ajax-status").text("The listings could not be updated. Please try again.");
                }
            });

            request.always(function () {
                if (activeRequest === request) {
                    activeRequest = null;
                    $section.removeAttr("aria-busy");
                }
            });
        }

        function loadMoreListings($button) {
            var href = $button.data("next-page");

            if (!href || activeRequest) {
                return;
            }

            var requestUrl = new URL(href, window.location.href);
            requestUrl.hash = "";
            var originalText = $button.text();
            $button.prop("disabled", true).text("Loading...");
            $("#marketplace-ajax-status").text("Loading more motorcycles...");

            var request = $.ajax({
                url: requestUrl.href,
                method: "GET",
                dataType: "html"
            });
            activeRequest = request;

            request.done(function (html) {
                var $updatedSection = parseSection(html);
                var $currentGrid = $section.find(".row.row-cols-1").first();
                var $nextGrid = $updatedSection.find(".row.row-cols-1").first();

                if (!$updatedSection.length || !$currentGrid.length || !$nextGrid.length) {
                    $("#marketplace-ajax-status").text("More bikes could not be loaded. Please try again.");
                    return;
                }

                var $added = $nextGrid.children();
                $added.appendTo($currentGrid);
                // Gallery data placed outside the grid must come across too.
                $updatedSection.find('script[type="application/json"][id]').each(function () {
                    if (!document.getElementById(this.id)) {
                        $section.append(this);
                    }
                });
                $added.first().find("a, button").first().trigger("focus");

                var $nextLink = $updatedSection.find('.bb-pagination a[aria-label="Next page"]').filter(function () {
                    return !$(this).closest(".disabled").length;
                }).first();
                setLoadMore($nextLink.attr("href") || null);
                $("#marketplace-ajax-status").text("More motorcycles loaded.");
                document.dispatchEvent(new CustomEvent("bb:marketplace-updated"));
            });

            request.fail(function (_, status) {
                if (status !== "abort") {
                    $("#marketplace-ajax-status").text("More bikes could not be loaded. Please try again.");
                }
            });

            request.always(function () {
                if (activeRequest === request) {
                    activeRequest = null;
                }
                $button.prop("disabled", false).text(originalText);
            });
        }

        $section.on("submit", "#marketplace-filter-form", function (event) {
            event.preventDefault();
            var query = $(this).serialize();
            loadListings("index.php" + (query ? "?" + query : "") + "#bikes", true);
        });

        $section.on("click", ".nav-pills a, .bb-pagination a", function (event) {
            var href = $(this).attr("href");

            if (!href || $(this).closest(".disabled").length) {
                return;
            }

            event.preventDefault();
            loadListings(href, true);
        });

        $section.on("click", "#marketplace-load-more", function () {
            loadMoreListings($(this));
        });

        refreshLoadMore();

        window.addEventListener("popstate", function () {
            if (window.location.pathname.endsWith("index.php") || window.location.pathname.endsWith("/")) {
                loadListings(window.location.href, false);
            }
        });
    });
})(jQuery);
