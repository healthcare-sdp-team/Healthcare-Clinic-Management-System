<?php

require_once __DIR__ . '/badge.php';
require_once __DIR__ . '/button.php';

/** Escape a scalar for use as HTML text or an attribute. */
function tableEscape(mixed $value): string
{
    return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Accept local and HTTP(S) links while rejecting ambiguous URL syntax. */
function tableUrl(mixed $value): string
{
    if (!is_string($value) || $value === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $value) || str_starts_with($value, '//')) {
        return '';
    }
    if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $value)) {
        return preg_match('~^https?://~i', $value) && parse_url($value, PHP_URL_HOST) ? $value : '';
    }
    return $value;
}

/** Keep only valid CSS class tokens. */
function tableClasses(mixed $value): string
{
    return is_string($value) ? implode(' ', array_filter(
        preg_split('/\s+/', trim($value)),
        static fn(string $token): bool => (bool) preg_match('/\A[a-zA-Z_][a-zA-Z0-9_-]*\z/', $token)
    )) : '';
}

/** Render a decorative Lucide icon from a validated name. */
function tableIcon(mixed $name): string
{
    return is_string($name) && preg_match('/\A[a-z][a-z0-9-]*\z/', $name)
        ? '<i data-lucide="' . tableEscape($name) . '" aria-hidden="true"></i>' : '';
}

/**
 * Render configured actions. Callbacks receive the row and return action options.
 * Action buttons expose an identifier for application event handlers.
 */
function tableActions(mixed $actions, array $row = []): string
{
    $actions = is_callable($actions) ? $actions($row) : $actions;
    $html = '';
    foreach (is_array($actions) ? $actions : [] as $action) {
        if (!is_array($action) || ($action['visible'] ?? true) === false) {
            continue;
        }
        $label = tableEscape($action['label'] ?? 'Action') ?: 'Action';
        $title = tableEscape($action['accessibleLabel'] ?? $action['tooltip'] ?? $action['label'] ?? 'Action') ?: 'Action';
        $icon = tableIcon($action['icon'] ?? '');
        $iconOnly = ($action['iconOnly'] ?? false) && $icon !== '';
        $url = tableUrl($action['url'] ?? '');
        $disabled = ($action['disabled'] ?? false) === true;
        $command = $action['action'] ?? '';
        $variant = $action['variant'] ?? 'secondary';
        $variant = in_array($variant, ['primary', 'secondary', 'danger', 'success', 'warning', 'outline'], true) ? $variant : 'secondary';
        $hover = ($action['hover'] ?? false) === true ? ' ui-btn--hover' : '';
        $html .= '<span class="ui-table__action' . ($iconOnly ? ' ui-table__action--icon' : '') . '">';
        if ($url !== '' && !$disabled && empty($action['destructive']) && $command === '') {
            $html .= '<a class="ui-btn ui-btn--small ui-btn--' . $variant . $hover . '" href="' . tableEscape($url) . '" aria-label="' . $title . '" title="' . $title . '">' . $icon . ($iconOnly ? '' : $label) . '</a>';
        } elseif ($icon === '' && $title === $label) {
            $html .= renderButton([
                'text' => $action['label'] ?? 'Action', 'size' => 'small', 'variant' => $variant,
                'name' => 'tableAction', 'value' => is_string($command) ? $command : '',
                'disabled' => $disabled || !is_string($command) || $command === '',
            ]);
        } else {
            $html .= '<button type="button" class="ui-btn ui-btn--small ui-btn--' . $variant . '" name="tableAction" value="' . tableEscape($command)
                . '" aria-label="' . $title . '" title="' . $title . '"' . ($disabled || !is_string($command) || $command === '' ? ' disabled' : '') . '>'
                . $icon . ($iconOnly ? '' : $label) . '</button>';
        }
        $html .= '</span>';
    }
    return $html;
}

/** Render one cell. A renderer callback may return trusted application HTML. */
function tableCell(array $column, array $row, mixed $fallback): string
{
    $value = $row[$column['key']] ?? null;
    if (is_callable($column['render'] ?? null)) {
        return (string) $column['render']($value, $row, $column);
    }
    if ($column['type'] === 'actions') {
        return tableActions($column['actions'] ?? [], $row);
    }
    if ($value === null) {
        return tableEscape($fallback);
    }
    $text = tableEscape($value);
    switch ($column['type']) {
        case 'badge':
            return is_scalar($value) ? renderBadge(['status' => (string) $value] + (is_array($column['badge'] ?? null) ? $column['badge'] : []) + ['size' => 'small', 'rounded' => 'small']) : tableEscape($fallback);
        case 'number':
        case 'currency':
            if (is_numeric($value) && is_finite((float) $value)) {
                $money = $column['type'] === 'currency';
                $precision = $money ? 2 : min(10, max(0, (int) ($column['precision'] ?? 0)));
                return ($money ? tableEscape($column['currency'] ?? 'LKR') . ' ' : '') . number_format((float) $value, $precision);
            }
            break;
        case 'date':
            return $text !== '' ? '<time' . (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) ? ' datetime="' . $text . '"' : '') . '>' . $text . '</time>' : tableEscape($fallback);
        case 'link':
            $url = tableUrl(is_array($value) ? ($value['url'] ?? '') : $value);
            $label = is_array($value) ? tableEscape($value['label'] ?? $url) : $text;
            return $url !== '' ? '<a href="' . tableEscape($url) . '">' . $label . '</a>' : ($label ?: tableEscape($fallback));
        case 'image':
        case 'avatar':
            $avatar = $column['type'] === 'avatar';
            $url = tableUrl(is_array($value) ? ($value['src'] ?? $value['url'] ?? '') : ($avatar ? '' : $value));
            $name = is_array($value) ? tableEscape($value['name'] ?? '') : $text;
            $image = $url !== '' ? '<img class="ui-table__image" loading="lazy" src="' . tableEscape($url) . '" alt="' . ($avatar ? '' : tableEscape(is_array($value) ? ($value['alt'] ?? '') : '')) . '">' : '';
            return $avatar ? '<span class="ui-table__avatar">' . ($image ?: tableIcon('circle-user-round')) . ($name ?: tableEscape($fallback)) . '</span>' : ($image ?: tableEscape($fallback));
    }
    return is_scalar($value) ? $text : tableEscape($fallback);
}

/** Produce a filter, search, or sort value without exporting whole row objects. */
function tableCellValue(array $column, array $row, string $purpose): string
{
    $value = $row[$column['key']] ?? null;
    if (is_callable($column[$purpose . 'Value'] ?? null)) {
        $value = $column[$purpose . 'Value']($value, $row);
    }
    if (is_array($value)) {
        $value = $value['name'] ?? $value['label'] ?? '';
    }
    return is_scalar($value) ? (string) $value : '';
}

/** Render empty or loading content across all rendered columns. */
function tableState(array $state, int $span, string $kind): void
{
    ?>
    <tr data-table-state="<?= $kind ?>" <?= $kind === 'filtered' ? 'hidden' : '' ?>>
        <td colspan="<?= $span ?>" class="ui-table__state">
            <?= tableIcon($state['icon'] ?? '') ?>
            <strong><?= tableEscape($state['title'] ?? '') ?></strong>
            <?php if (!empty($state['description'])): ?><p><?= tableEscape($state['description']) ?></p><?php endif; ?>
            <?= tableActions($state['actions'] ?? []) ?>
        </td>
    </tr>
    <?php
}

/**
 * Render a generic, independently controlled table.
 *
 * @param array $options Column and row data, presentation flags, actions, and
 *     client/server controls. Server mode accepts query, params, sortKey,
 *     sortDirection and pagination metadata from the calling page.
 *     footerContent and callbacks supply trusted application markup.
 * @return string Escaped HTML with semantic headers and optional controls.
 */
function renderTable(array $options = []): string
{
    static $instances = [];
    $e = 'tableEscape';
    $id = $options['id'] ?? 'shared-table';
    $id = is_string($id) && preg_match('/\A[a-zA-Z][a-zA-Z0-9_-]*\z/', $id) ? $id : 'shared-table';
    $baseId = $id;
    for ($suffix = 2; isset($instances[$id]); $suffix++) {
        $id = $baseId . '-' . $suffix;
    }
    $instances[$id] = true;

    $columns = [];
    foreach ((array) ($options['columns'] ?? []) as $column) {
        if (!is_array($column) || !is_string($column['key'] ?? null) || $column['key'] === '' || ($column['visible'] ?? true) === false) {
            continue;
        }
        $column += ['label' => $column['key'], 'type' => 'text', 'alignment' => 'left', 'sortable' => false];
        $column['alignment'] = in_array($column['alignment'], ['left', 'center', 'right'], true) ? $column['alignment'] : 'left';
        $column['type'] = in_array($column['type'], ['text', 'number', 'date', 'currency', 'badge', 'avatar', 'image', 'link', 'actions', 'custom'], true) ? $column['type'] : 'text';
        $columns[$column['key']] = $column;
    }
    if (!$columns) {
        $columns['_value'] = ['key' => '_value', 'label' => 'Records', 'type' => 'text', 'alignment' => 'left', 'sortable' => false];
    }
    if (!empty($options['actions'])) {
        $columns[] = ['key' => '', 'label' => 'Actions', 'type' => 'actions', 'alignment' => 'right', 'sortable' => false, 'actions' => $options['actions']];
    }
    $columns = array_values($columns);
    $rows = array_values(array_filter((array) ($options['rows'] ?? []), 'is_array'));
    $server = ($options['mode'] ?? 'client') === 'server';
    $loading = ($options['loading'] ?? false) === true;
    $selectable = ($options['selectable'] ?? false) === true;
    $searchable = ($options['searchable'] ?? false) === true;
    $sortable = ($options['sortable'] ?? true) === true;
    $span = count($columns) + (int) $selectable;
    $fallback = $options['fallback'] ?? '—';
    $rowKey = is_string($options['rowKey'] ?? null) ? $options['rowKey'] : 'id';
    $pagination = (array) ($options['pagination'] ?? []);
    $paged = ($pagination['enabled'] ?? false) === true;
    $sizes = array_values(array_unique(array_filter((array) ($pagination['pageSizeOptions'] ?? [5, 10, 25, 50]), static fn($n) => is_int($n) && $n > 0)));
    $size = max(1, is_numeric($pagination['pageSize'] ?? null) ? (int) $pagination['pageSize'] : 10);
    if (!in_array($size, $sizes, true)) {
        $sizes[] = $size;
    }
    sort($sizes);
    $total = $server && $paged && is_numeric($pagination['totalRecords'] ?? null) ? max(0, (int) $pagination['totalRecords']) : count($rows);
    $pages = max(1, (int) ceil($total / $size));
    $page = $paged ? min($pages, max(1, is_numeric($pagination['currentPage'] ?? null) ? (int) $pagination['currentPage'] : 1)) : 1;
    $query = (array) ($options['query'] ?? []);
    $params = array_replace(['search' => 'q', 'page' => 'page', 'pageSize' => 'pageSize', 'sort' => 'sort', 'direction' => 'direction'], (array) ($options['params'] ?? []));
    foreach ($params as $key => $param) {
        if (!is_string($param) || !preg_match('/\A[a-zA-Z_][a-zA-Z0-9_-]*\z/', $param)) {
            $params[$key] = $key;
        }
    }
    $filters = array_filter((array) ($options['filters'] ?? []), static fn($filter) => is_array($filter)
        && is_string($filter['key'] ?? null) && $filter['key'] !== '');
    $filterNames = [];
    foreach ($filters as $filter) {
        $filterNames[$filter['key']] = is_string($filter['name'] ?? null) ? $filter['name'] : $filter['key'];
    }
    $url = static fn(array $changes): string => '?' . http_build_query(array_replace($query, $changes), '', '&', PHP_QUERY_RFC3986);
    $direction = ($options['sortDirection'] ?? '') === 'desc' ? 'desc' : 'asc';
    $sortKey = $options['sortKey'] ?? '';
    $appearance = $options['variant'] ?? 'default';
    $appearance = in_array($appearance, ['default', 'bordered', 'minimal'], true) ? $appearance : 'default';
    $spacing = $options['size'] ?? 'medium';
    $spacing = in_array($spacing, ['small', 'medium', 'large'], true) ? $spacing : 'medium';
    $classes = ['ui-table', 'ui-table--' . $appearance, 'ui-table--size-' . $spacing, tableClasses($options['className'] ?? '')];
    foreach (['striped' => false, 'hover' => true, 'bordered' => false, 'rounded' => true, 'stickyHeader' => false, 'responsive' => true] as $flag => $default) {
        if (($options[$flag] ?? $default) === true) {
            $classes[] = 'ui-table--' . strtolower($flag);
        }
    }
    $footer = ($options['footer'] ?? true) !== false;
    $empty = (array) ($options['emptyState'] ?? []) + ['title' => 'No records', 'description' => 'There are no records to display.'];
    $filtered = (array) ($options['noMatchState'] ?? []) + ['title' => 'No matching records', 'description' => 'Clear search or filters to see more records.'];
    $activeFilters = $searchable && !empty($query[$params['search']]);
    foreach ($filterNames as $name) {
        $activeFilters = $activeFilters || (is_scalar($query[$name] ?? null) && (string) $query[$name] !== '');
    }
    $counts = $total ? ($paged ? (($page - 1) * $size + 1) . '–' . min($page * $size, $total) . ' of ' : '') . $total . ' records' : '0 records';

    ob_start();
    ?>
    <section id="<?= $e($id) ?>" class="<?= $e(implode(' ', $classes)) ?>" data-ui-table
             data-mode="<?= $server ? 'server' : 'client' ?>" data-page="<?= $page ?>" data-size="<?= $paged ? $size : 0 ?>">
        <?php if (($options['header'] ?? true) !== false): ?>
            <!-- Optional heading and controls for this table instance. -->
            <header class="ui-table__header">
                <div class="ui-table__summary">
                    <?php if (!empty($options['title'])): ?><h3><?= $e($options['title']) ?></h3><?php endif; ?>
                    <?php if (!empty($options['description'])): ?><p class="ui-table__description"><?= $e($options['description']) ?></p><?php endif; ?>
                    <p data-table-count aria-live="polite"><?= $e($server ? $counts : count($rows) . ' records') ?></p>
                </div>
                <div class="ui-table__toolbar">
                    <?php if ($searchable || $filters): ?>
                        <?php if ($server): ?><form method="get" class="ui-table__controls"><?php else: ?><div class="ui-table__controls" data-table-enhance hidden><?php endif; ?>
                        <?php if ($server): ?>
                            <?php foreach (array_diff_key($query, array_flip(array_merge([$params['search'], $params['page']], array_values($filterNames)))) as $key => $value): ?>
                                <?php if (is_scalar($value)): ?><input type="hidden" name="<?= $e($key) ?>" value="<?= $e($value) ?>"><?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <?php if ($searchable): ?>
                            <label class="ui-table__search">
                                <span class="ui-table__sr">Search <?= $server ? 'records' : 'loaded records' ?></span>
                                <?= tableIcon('search') ?>
                                <input type="search" placeholder="Search" <?= $server ? 'name="' . $e($params['search']) . '" value="' . $e($query[$params['search']] ?? '') . '"' : 'data-table-search' ?>>
                            </label>
                        <?php endif; ?>
                        <?php foreach ($filters as $filter): $name = $filterNames[$filter['key']]; ?>
                            <label><?= $e($filter['label'] ?? $filter['key']) ?>
                                <select <?= $server ? 'name="' . $e($name) . '"' : 'data-table-filter="' . $e($filter['key']) . '"' ?>>
                                    <option value="">All</option>
                                    <?php foreach ((array) ($filter['options'] ?? []) as $value => $label): ?>
                                        <option value="<?= $e($value) ?>" <?= $server && is_scalar($query[$name] ?? null) && (string) $query[$name] === (string) $value ? 'selected' : '' ?>><?= $e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endforeach; ?>
                        <?php if ($server): ?>
                            <?= renderButton(['text' => 'Apply', 'type' => 'submit', 'size' => 'small', 'variant' => 'primary']) ?>
                            <a href="<?= $e($url(array_fill_keys(array_merge([$params['search'], $params['page']], array_values($filterNames)), null))) ?>">Reset</a>
                        </form>
                        <?php else: ?>
                            <button type="button" data-table-reset>Reset</button>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?= tableActions($options['headerActions'] ?? []) ?>
                </div>
            </header>
        <?php endif; ?>

        <div class="ui-table__scroll" role="region" aria-label="<?= $e($options['title'] ?? 'Records table') ?>" tabindex="0">
            <table aria-busy="<?= $loading ? 'true' : 'false' ?>">
                <caption class="ui-table__sr"><?= $e($options['caption'] ?? $options['title'] ?? 'Records') ?></caption>
                <thead><tr>
                    <?php if ($selectable): ?><th scope="col"><input type="checkbox" data-table-all data-table-enhance hidden aria-label="Select all visible rows"></th><?php endif; ?>
                    <?php foreach ($columns as $index => $column):
                        $canSort = $sortable && $column['sortable'] === true && $column['type'] !== 'actions';
                        $active = $server && $canSort && $column['key'] === $sortKey;
                        $width = $column['width'] ?? '';
                        ?>
                        <th scope="col" class="ui-table__align-<?= $column['alignment'] ?>" <?= $active ? 'aria-sort="' . ($direction === 'asc' ? 'ascending' : 'descending') . '"' : '' ?>
                            <?= is_string($width) && preg_match('/\A\d+(?:\.\d+)?(?:px|rem|em|%|ch)\z/', $width) ? 'style="width:' . $e($width) . '"' : '' ?>>
                            <?php if ($canSort && $server): ?>
                                <a href="<?= $e($url([$params['sort'] => $column['key'], $params['direction'] => $active && $direction === 'asc' ? 'desc' : 'asc', $params['page'] => 1])) ?>">
                                    <?= $e($column['label']) ?> <span aria-hidden="true"><?= $active ? ($direction === 'asc' ? '↑' : '↓') : '↕' ?></span>
                                </a>
                            <?php elseif ($canSort): ?>
                                <span data-table-sort-label><?= $e($column['label']) ?></span>
                                <button type="button" data-table-sort="<?= $index ?>" data-sort-type="<?= $e($column['type']) ?>" data-table-enhance hidden>
                                    <?= $e($column['label']) ?> <span data-table-sort-icon aria-hidden="true">↕</span>
                                </button>
                            <?php else: ?><?= $e($column['label']) ?><?php endif; ?>
                        </th>
                    <?php endforeach; ?>
                </tr></thead>
                <tbody>
                    <?php if ($loading): ?>
                        <?php tableState(['title' => $options['loadingMessage'] ?? 'Loading records…'], $span, 'loading'); ?>
                    <?php elseif (!$rows): ?>
                        <?php tableState($server && $activeFilters ? $filtered : $empty, $span, 'empty'); ?>
                    <?php else:
                        $rowIds = [];
                        foreach ($rows as $index => $row):
                            $rawId = $row[$rowKey] ?? null;
                            $rowId = is_scalar($rawId) && (string) $rawId !== '' ? (string) $rawId : 'row-' . ($index + 1);
                            $baseRowId = $rowId;
                            for ($suffix = 2; isset($rowIds[$rowId]); $suffix++) {
                                $rowId = $baseRowId . '-' . $suffix;
                            }
                            $rowIds[$rowId] = true;
                            $rowClass = $options['rowClass'] ?? null;
                            $rowClass = tableClasses(is_callable($rowClass) ? $rowClass($row) : ($row['className'] ?? ''));
                            ?>
                            <tr data-table-row="<?= $e($rowId) ?>" class="<?= $e($rowClass) ?>">
                                <?php if ($selectable): ?><td><input type="checkbox" data-table-select data-table-enhance hidden value="<?= $e($rowId) ?>" aria-label="Select record <?= $e($rowId) ?>"></td><?php endif; ?>
                                <?php foreach ($columns as $column): ?>
                                    <td class="ui-table__align-<?= $column['alignment'] ?> <?= $e(tableClasses($column['className'] ?? '')) ?><?= in_array($column['type'], ['number', 'currency'], true) ? ' type-numeric' : '' ?>"
                                        <?php if (!$server): ?>
                                            data-table-key="<?= $e($column['key']) ?>"
                                            data-sort-value="<?= $e(tableCellValue($column, $row, 'sort')) ?>"
                                            data-filter-value="<?= $e(tableCellValue($column, $row, 'filter')) ?>"
                                        <?php endif; ?>>
                                        <?= tableCell($column, $row, $fallback) ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$server): ?><?php tableState($filtered, $span, 'filtered'); ?><?php endif; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($footer): ?>
            <!-- Pagination and selection are independent of the table header. -->
            <footer class="ui-table__footer">
                <span data-table-count><?= $e($server ? $counts : count($rows) . ' records') ?></span>
                <?php if ($selectable): ?>
                    <div data-table-enhance hidden class="ui-table__controls">
                        <span data-table-selected aria-live="polite">0 selected</span>
                        <span data-table-bulk hidden><?= tableActions($options['bulkActions'] ?? []) ?></span>
                    </div>
                <?php endif; ?>
                <?php if ($paged && !$loading): ?>
                    <?php if ($server): ?>
                        <form method="get" class="ui-table__controls">
                            <?php foreach (array_diff_key($query, array_flip([$params['page'], $params['pageSize']])) as $key => $value): ?>
                                <?php if (is_scalar($value)): ?><input type="hidden" name="<?= $e($key) ?>" value="<?= $e($value) ?>"><?php endif; ?>
                            <?php endforeach; ?>
                            <label>Rows per page <select name="<?= $e($params['pageSize']) ?>">
                                <?php foreach ($sizes as $choice): ?><option value="<?= $choice ?>" <?= $choice === $size ? 'selected' : '' ?>><?= $choice ?></option><?php endforeach; ?>
                            </select></label>
                            <?= renderButton(['text' => 'Apply', 'type' => 'submit', 'size' => 'small']) ?>
                        </form>
                        <nav class="ui-table__controls ui-table__pagination" aria-label="Table pagination">
                            <?php if ($page > 1): ?><a href="<?= $e($url([$params['page'] => $page - 1])) ?>">Previous</a><?php endif; ?>
                            <?php foreach (array_unique([1, ...range(max(1, $page - 2), min($pages, $page + 2)), $pages]) as $number): ?>
                                <a <?= $number === $page ? 'aria-current="page"' : '' ?> href="<?= $e($url([$params['page'] => $number])) ?>"><?= $number ?></a>
                            <?php endforeach; ?>
                            <?php if ($page < $pages): ?><a href="<?= $e($url([$params['page'] => $page + 1])) ?>">Next</a><?php endif; ?>
                        </nav>
                    <?php else: ?>
                        <div class="ui-table__controls" data-table-enhance hidden>
                            <label>Rows per page <select data-table-size>
                                <?php foreach ($sizes as $choice): ?><option value="<?= $choice ?>" <?= $choice === $size ? 'selected' : '' ?>><?= $choice ?></option><?php endforeach; ?>
                            </select></label>
                            <nav class="ui-table__controls ui-table__pagination" aria-label="Table pagination">
                                <button type="button" data-table-page="previous">Previous</button>
                                <span class="ui-table__controls" data-table-pages></span>
                                <button type="button" data-table-page="next">Next</button>
                            </nav>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
                <?= is_string($options['footerContent'] ?? null) ? $options['footerContent'] : '' ?>
            </footer>
        <?php endif; ?>
    </section>
    <?php
    return ob_get_clean();
}
