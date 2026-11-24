(() => {
    const naturalOrder = new Intl.Collator(undefined, { numeric: true, sensitivity: "base" });

    document.querySelectorAll("[data-ui-table]").forEach((root) => {
        if (root.dataset.tableReady) return;
        root.dataset.tableReady = "true";
        const find = (selector) => root.querySelector(selector);
        const all = (selector) => Array.from(root.querySelectorAll(selector));
        const body = find("tbody");
        const rows = all("[data-table-row]");
        const search = find("[data-table-search]");
        const filters = all("[data-table-filter]");
        const sortButtons = all("[data-table-sort]");
        const selectAll = find("[data-table-all]");
        const selectedCount = find("[data-table-selected]");
        const bulk = find("[data-table-bulk]");
        const pages = find("[data-table-pages]");
        const previous = find('[data-table-page="previous"]');
        const next = find('[data-table-page="next"]');
        const client = root.dataset.mode === "client";
        let visible = rows;
        let page = Number(root.dataset.page);
        let size = Number(root.dataset.size);
        let sort = null;

        /** Select-all operates on visible rows. Individual selections survive client paging. */
        function updateSelection() {
            if (!selectAll) return;
            const selected = rows.filter((row) => row.querySelector("[data-table-select]").checked);
            const visibleSelected = selected.filter((row) => !row.hidden).length;
            selectAll.disabled = visible.length === 0;
            selectAll.checked = visible.length > 0 && visibleSelected === visible.length;
            selectAll.indeterminate = visibleSelected > 0 && !selectAll.checked;
            if (selectedCount) selectedCount.textContent = selected.length + " selected";
            if (bulk) bulk.hidden = selected.length === 0;
        }

        /** Render a bounded page range and preserve keyboard focus after a page change. */
        function updatePages(totalPages, restoreFocus) {
            if (!pages) return;
            previous.disabled = page === 1;
            next.disabled = page === totalPages;
            pages.replaceChildren();
            const numbers = new Set([1]);
            for (let number = Math.max(1, page - 2); number <= Math.min(totalPages, page + 2); number++) {
                numbers.add(number);
            }
            numbers.add(totalPages);
            numbers.forEach((number) => {
                const button = document.createElement("button");
                button.type = "button";
                button.dataset.tablePage = String(number);
                button.textContent = String(number);
                button.setAttribute("aria-label", "Page " + number);
                if (number === page) button.setAttribute("aria-current", "page");
                pages.append(button);
                if (restoreFocus && number === page) button.focus();
            });
        }

        /** Filter loaded rows, then sort and paginate the matching subset. */
        function refresh(restoreFocus = false) {
            const term = (search?.value ?? "").trim().toLocaleLowerCase();
            const matching = rows.filter((row) => {
                const cells = Array.from(row.querySelectorAll("[data-table-key]"));
                return (!term || cells.some((cell) => cell.textContent.toLocaleLowerCase().includes(term)
                    || cell.dataset.filterValue.toLocaleLowerCase().includes(term)))
                    && filters.every((filter) => !filter.value || cells.some((cell) =>
                        cell.dataset.tableKey === filter.dataset.tableFilter && cell.dataset.filterValue === filter.value));
            });

            if (sort) {
                matching.sort((left, right) => {
                    const offset = selectAll ? 1 : 0;
                    const a = left.cells[sort.index + offset].dataset.sortValue;
                    const b = right.cells[sort.index + offset].dataset.sortValue;
                    if (a === "" || b === "") return Number(a === "") - Number(b === "");
                    let result = naturalOrder.compare(a, b);
                    if (["number", "currency"].includes(sort.type) && Number.isFinite(Number(a)) && Number.isFinite(Number(b))) {
                        result = Number(a) - Number(b);
                    } else if (sort.type === "date") {
                        const dateA = Date.parse(a), dateB = Date.parse(b);
                        if (Number.isFinite(dateA) && Number.isFinite(dateB)) result = dateA - dateB;
                    }
                    return result * sort.direction;
                });
            }

            const totalPages = size ? Math.max(1, Math.ceil(matching.length / size)) : 1;
            page = Math.min(Math.max(1, page), totalPages);
            const start = size ? (page - 1) * size : 0;
            visible = size ? matching.slice(start, start + size) : matching;
            const shown = new Set(visible);
            rows.forEach((row) => { row.hidden = !shown.has(row); });
            const empty = find('[data-table-state="filtered"]');
            if (empty) empty.hidden = matching.length !== 0;
            matching.forEach((row) => body.insertBefore(row, empty));
            const count = size && matching.length ? (start + 1) + "–" + (start + visible.length) + " of " : "";
            all("[data-table-count]").forEach((node) => {
                node.textContent = count + matching.length + " records" + (matching.length !== rows.length ? " (" + rows.length + " loaded)" : "");
            });
            updatePages(totalPages, restoreFocus);
            updateSelection();
        }

        // Enhance only this table instance. Server mode leaves filtering and sorting to the page.
        all("[data-table-enhance]").forEach((control) => { control.hidden = false; });
        all("[data-table-sort-label]").forEach((label) => { label.hidden = true; });
        root.addEventListener("input", (event) => {
            if (event.target === search) {
                page = 1;
                refresh();
            }
        });
        root.addEventListener("change", (event) => {
            const control = event.target;
            if (control === selectAll) {
                visible.forEach((row) => { row.querySelector("[data-table-select]").checked = selectAll.checked; });
                updateSelection();
            } else if (control.matches("[data-table-select]")) {
                updateSelection();
            } else if (client && control.matches("[data-table-size], [data-table-filter]")) {
                if (control.matches("[data-table-size]")) size = Number(control.value);
                page = 1;
                refresh();
            }
        });
        root.addEventListener("click", (event) => {
            const action = event.target.closest('button[name="tableAction"]:enabled');
            if (action) {
                const row = action.closest("[data-table-row]");
                root.dispatchEvent(new CustomEvent("table:action", {
                    bubbles: true,
                    detail: {
                        action: action.value,
                        rowId: row?.dataset.tableRow ?? null,
                        selectedIds: rows.filter((item) => item.querySelector("[data-table-select]")?.checked)
                            .map((item) => item.dataset.tableRow),
                    },
                }));
            }

            if (!client) return;
            const sortButton = event.target.closest("[data-table-sort]");
            const pageButton = event.target.closest("[data-table-page]");
            if (sortButton) {
                const index = Number(sortButton.dataset.tableSort);
                sort = { index, type: sortButton.dataset.sortType, direction: sort?.index === index ? -sort.direction : 1 };
                sortButtons.forEach((button) => {
                    button.closest("th").removeAttribute("aria-sort");
                    button.querySelector("[data-table-sort-icon]").textContent = "↕";
                });
                sortButton.closest("th").setAttribute("aria-sort", sort.direction === 1 ? "ascending" : "descending");
                sortButton.querySelector("[data-table-sort-icon]").textContent = sort.direction === 1 ? "↑" : "↓";
                page = 1;
                refresh();
            } else if (pageButton) {
                const target = pageButton.dataset.tablePage;
                page = target === "previous" ? page - 1 : target === "next" ? page + 1 : Number(target);
                refresh(pages?.contains(pageButton) || pageButton === previous || pageButton === next);
            } else if (event.target.closest("[data-table-reset]")) {
                if (search) search.value = "";
                filters.forEach((filter) => { filter.value = ""; });
                page = 1;
                refresh();
            }
        });

        if (client && !find('[data-table-state="loading"]')) refresh();
        else updateSelection();
    });
})();
