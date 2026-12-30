<?php
declare(strict_types=1);

// Reusable pieces of the interface. They only turn values into HTML: no database, no permissions.
// Arguments named $html (or described as HTML) are trusted markup; everything else is escaped here.

function asset(string $path): string
{
    static $versions = [];
    $versions[$path] ??= substr(hash('sha256', (string) @filemtime(__DIR__ . "/../../public/assets/$path")), 0, 8);
    return "/assets/$path?v={$versions[$path]}";
}

/** An icon from the Lucide set (see cli/icons.php). Give $label only when no words stand beside it. */
function icon(string $name, string $label = ''): string
{
    return '<svg class="icon" focusable="false" ' . ($label === '' ? 'aria-hidden="true"' : 'role="img" aria-label="' . e($label) . '"') . '><use href="' . asset('icons.svg') . '#' . e($name) . '"></use></svg>';
}

/** Attribute name => value. True gives a bare attribute; false or null leaves it out. */
function attributes(array $attributes): string
{
    $html = '';
    foreach ($attributes as $name => $value) {
        $html .= $value === true ? " $name" : ($value === false || $value === null ? '' : " $name=\"" . e($value) . '"');
    }
    return $html;
}

/** $tone: '' (main action), 'quiet' or 'danger'. */
function button(string $label, string $tone = '', string $icon = '', array $attributes = []): string
{
    return '<button class="button' . ($tone === '' ? '' : " button-$tone") . '"' . attributes($attributes) . '>' . ($icon === '' ? '' : icon($icon)) . '<span>' . e($label) . '</span></button>';
}

function link_button(string $label, string $url, string $tone = '', string $icon = ''): string
{
    return '<a class="button' . ($tone === '' ? '' : " button-$tone") . '" href="' . e($url) . '">' . ($icon === '' ? '' : icon($icon)) . '<span>' . e($label) . '</span></a>';
}

/** A status in words, with a coloured dot as a second cue. $tone: neutral, good, warn or bad. */
function badge(string $text, string $tone = 'neutral'): string
{
    return '<span class="badge badge-' . e($tone) . '">' . e($text) . '</span>';
}

/** A message for the reader. $type: info, success or error. $html is trusted markup. */
function notice(string $type, string $html): string
{
    return '<div class="notice notice-' . e($type) . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">' . icon(['success' => 'circle-check', 'error' => 'circle-alert'][$type] ?? 'info') . '<div>' . $html . '</div></div>';
}

/** A titled block. $html and $aside (shown beside the title) are trusted markup. */
function card(string $title, string $html, string $aside = '', string $class = ''): string
{
    return '<section class="card' . ($class === '' ? '' : " $class") . '">'
        . ($title === '' ? '' : '<div class="card-head"><h2>' . e($title) . '</h2>' . $aside . '</div>') . $html . '</section>';
}

/** What to show when a list has nothing in it. $actionHtml is trusted markup. */
function empty_state(string $title, string $text = '', string $actionHtml = '', string $icon = 'inbox'): string
{
    return '<div class="empty">' . icon($icon) . '<p class="empty-title">' . e($title) . '</p>' . ($text === '' ? '' : '<p>' . e($text) . '</p>') . $actionHtml . '</div>';
}

/** One figure with its meaning. The whole card is a link when $url is given. */
function stat_card(string $label, string $value, string $note = '', string $icon = '', string $url = ''): string
{
    $tag = $url === '' ? 'div' : 'a';
    return "<$tag class=\"stat\"" . ($url === '' ? '' : ' href="' . e($url) . '"') . '><span class="stat-label">' . ($icon === '' ? '' : icon($icon)) . e($label) . '</span><span class="stat-value">' . e($value) . '</span>'
        . ($note === '' ? '' : '<span class="stat-note">' . e($note) . '</span>') . "</$tag>";
}

/** Label => value pairs. Labels are escaped; values are trusted markup. */
function details_list(array $pairs): string
{
    $html = '';
    foreach ($pairs as $label => $value) {
        $html .= '<div><dt>' . e($label) . '</dt><dd>' . $value . '</dd></div>';
    }
    return '<dl class="details">' . $html . '</dl>';
}

/** Rows with something on the left and a note or button on the right: [main, side], both trusted markup. */
function row_list(array $rows): string
{
    return '<ul class="row-list">' . implode('', array_map(fn ($r) => '<li><div>' . $r[0] . '</div>' . (($r[1] ?? '') === '' ? '' : '<div class="row-side">' . $r[1] . '</div>') . '</li>', $rows)) . '</ul>';
}

/**
 * A table that turns into cards where it does not fit, so it never scrolls sideways.
 * $columns: list of label, or [label, class, link, sorted]. Class 'number' aligns right. Sorted: ascending, descending or ''.
 * $rows: list of cells of trusted markup. The first cell names the row unless $options['plain'].
 * $options: plain, class, total (cells of a last row), caption (read by screen readers).
 */
function data_table(array $columns, array $rows, array $options = []): string
{
    if (!$rows) {
        return '<p class="card-note">Nothing here.</p>';
    }
    $columns = array_map(fn ($c) => (array) $c + ['', '', '', ''], $columns);
    $n = count($columns);
    $size = $n <= 3 ? 'few' : ($n <= 5 ? 'some' : ($n <= 7 ? 'many' : 'lots'));
    // Explicit roles, because browsers drop the table meaning when CSS changes the display of a table.
    $html = '<div class="table-wrap table-' . $size . '"><table role="table" class="data ' . e($options['class'] ?? '') . '">' . (isset($options['caption']) ? '<caption class="visually-hidden">' . e($options['caption']) . '</caption>' : '') . '<thead role="rowgroup"><tr role="row">';
    foreach ($columns as [$label, $class, $link, $sorted]) {
        $text = e($label) . ($sorted === '' ? '' : icon($sorted === 'ascending' ? 'arrow-up' : 'arrow-down'));
        $html .= '<th role="columnheader" scope="col"' . attributes(['class' => $class ?: null, 'aria-sort' => $sorted ?: null]) . '>' . ($link === '' ? $text : '<a href="' . e($link) . '">' . $text . '</a>') . '</th>';
    }
    $html .= '</tr></thead><tbody role="rowgroup">';
    $line = function (array $cells, bool $named, string $class) use ($columns): string {
        $html = '<tr role="row"' . ($class === '' ? '' : " class=\"$class\"") . '>';
        foreach (array_values($cells) as $i => $cell) {
            $attributes = ['class' => trim($columns[$i][1] . ($cell === '' ? ' blank' : '')) ?: null];
            $html .= $named && $i === 0 ? '<th role="rowheader" scope="row"' . attributes($attributes) . '>' . $cell . '</th>'
                : '<td role="cell"' . attributes($attributes + ['data-label' => $columns[$i][0]]) . '><span>' . $cell . '</span></td>';
        }
        return $html . '</tr>';
    };
    foreach ($rows as $row) {
        $html .= $line($row, empty($options['plain']), '');
    }
    return $html . (isset($options['total']) ? $line($options['total'], false, 'total') : '') . '</tbody></table></div>';
}

/** A labelled choice for a filter or form. $options: value => label. */
function select_field(string $name, string $label, array $options, string $value, string $class = ''): string
{
    $html = '<div class="field' . ($class === '' ? '' : " $class") . '"><label for="' . e($name) . '">' . e($label) . '</label><select id="' . e($name) . '" name="' . e($name) . '">';
    foreach ($options as $v => $text) {
        $html .= '<option value="' . e($v) . '"' . ((string) $v === $value ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    return $html . '</select></div>';
}

/** A labelled input of a filter bar. */
function filter_field(string $name, string $label, string $value, string $type = 'date'): string
{
    return '<div class="field' . ($type === 'search' ? ' field-search' : '') . '"><label for="' . e($name) . '">' . e($label) . '</label><input id="' . e($name) . '" name="' . e($name) . '" type="' . e($type) . '" value="' . e($value) . '"></div>';
}

/**
 * The filters above a list. On a phone they fold behind one button. $fieldsHtml is trusted markup.
 * $active: whether a filter is in use, so that the reader can see it and clear it.
 */
function filter_bar(string $fieldsHtml, bool $active = false, string $clearUrl = '', string $label = 'Filter'): string
{
    return '<div class="filter-bar"><button type="button" class="button button-quiet filter-toggle" data-toggle="filters" aria-expanded="false" aria-controls="filters">' . icon('list-filter') . '<span>' . e($label) . ($active ? ' (on)' : '') . '</span></button>'
        . '<form method="get" class="filters" id="filters" role="search" aria-label="This list">' . $fieldsHtml . '<div class="filter-actions">' . button($label, 'quiet', 'list-filter') . ($active && $clearUrl !== '' ? '<a class="text-link" href="' . e($clearUrl) . '">Clear</a>' : '') . '</div></form></div>';
}

/** A part the reader opens when needed. Works without a script. $html is trusted markup. */
function disclosure(string $label, string $html, bool $open = false, string $icon = 'chevron-down'): string
{
    return '<details class="disclosure"' . ($open ? ' open' : '') . '><summary>' . icon($icon) . '<span>' . e($label) . '</span></summary><div class="disclosure-body">' . $html . '</div></details>';
}

/** Attributes for a form that asks "are you sure?" in a dialog first. */
function confirm_attributes(string $title, string $text, string $button, bool $danger = false): array
{
    return ['data-confirm' => $title, 'data-confirm-text' => $text, 'data-confirm-button' => $button, 'data-confirm-danger' => $danger];
}

function pagination(int $page, int $pages, array $query): string
{
    if ($pages <= 1) {
        return '';
    }
    $url = fn (int $to) => '?' . http_build_query(array_filter($query, fn ($v) => $v !== '') + ['page' => $to]);
    return '<nav class="pagination" aria-label="Pages"><span>Page ' . $page . ' of ' . $pages . '</span><div>' . ($page > 1 ? link_button('Previous', $url($page - 1), 'quiet', 'chevron-left') : '')
        . ($page < $pages ? link_button('Next', $url($page + 1), 'quiet', 'chevron-right') : '') . '</div></nav>';
}

/** Steps with a Done or Open mark: list of [label, done, detail]. */
function checklist(array $items): string
{
    return '<ul class="checklist">' . implode('', array_map(fn ($c) => '<li>' . icon($c['done'] ? 'circle-check' : 'clock') . '<div><strong>' . e($c['label']) . '</strong> <span class="muted">' . e($c['detail']) . '</span></div>'
        . badge($c['done'] ? 'Done' : 'Open', $c['done'] ? 'good' : 'warn') . '</li>', $items)) . '</ul>';
}

/** What a function prints, as text. */
function capture(callable $print): string
{
    ob_start();
    $print();
    return (string) ob_get_clean();
}
