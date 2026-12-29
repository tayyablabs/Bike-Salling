/*
 * Admin table search: add a compact search box above every admin data table,
 * filter rows live, and show a "X of Y rows" counter.
 */
(function () {
    "use strict";

    if (!document.body.classList.contains("bb-admin-body")) {
        return;
    }

    document.querySelectorAll(".table-responsive table").forEach(function (table) {
        var tbody = table.tBodies[0];

        if (!tbody) {
            return;
        }

        var dataRows = Array.prototype.filter.call(tbody.rows, function (row) {
            return !row.querySelector("td[colspan]");
        });

        if (dataRows.length < 3) {
            return;
        }

        var wrapper = table.closest(".table-responsive");

        if (!wrapper || !wrapper.parentNode) {
            return;
        }

        var toolbar = document.createElement("div");
        var input = document.createElement("input");
        var count = document.createElement("span");
        var emptyRow = document.createElement("tr");
        var columnCount = table.tHead && table.tHead.rows[0] ? table.tHead.rows[0].cells.length : 1;

        toolbar.className = "bb-table-toolbar d-flex flex-wrap align-items-center gap-2";
        input.type = "search";
        input.className = "form-control form-control-sm bb-table-search";
        input.placeholder = "Search this table…";
        input.setAttribute("aria-label", "Search this table");
        count.className = "small text-secondary bb-table-count";
        count.setAttribute("aria-live", "polite");

        emptyRow.className = "bb-table-empty d-none";
        emptyRow.innerHTML = '<td colspan="' + columnCount + '" class="text-center text-secondary py-4">No rows match your search.</td>';
        tbody.appendChild(emptyRow);

        toolbar.append(input, count);
        wrapper.parentNode.insertBefore(toolbar, wrapper);

        var updateCount = function (visible) {
            count.textContent = visible + " of " + dataRows.length + " rows";
        };

        var filterRows = function () {
            var query = input.value.trim().toLowerCase();
            var visible = 0;

            dataRows.forEach(function (row) {
                var matches = query === "" || row.textContent.toLowerCase().indexOf(query) !== -1;

                row.hidden = !matches;

                if (matches) {
                    visible++;
                }
            });

            emptyRow.classList.toggle("d-none", visible > 0 || query === "");
            updateCount(visible);
        };

        input.addEventListener("input", window.BB.debounce(filterRows, 120));
        updateCount(dataRows.length);
    });
})();
