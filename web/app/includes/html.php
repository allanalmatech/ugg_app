<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function iso_utc(string $utc): string
{
    return str_replace(' ', 'T', $utc) . 'Z';
}

/** Formats a stored UTC time in the group's time zone. */
function local_time(?string $utc, string $format = 'j M Y, g:i A', int $offsetSeconds = 0): string
{
    static $zone = null;
    if ($utc === null) {
        return 'Never';
    }
    $zone ??= new DateTimeZone(group_settings()['timezone']);
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->modify("$offsetSeconds seconds")->setTimezone($zone)->format($format);
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function badge(string $text, string $tone = 'neutral'): string
{
    return '<span class="badge badge-' . e($tone) . '">' . e($text) . '</span>';
}

/** A labelled input. $attributes: raw attribute name => value (true for a bare attribute). */
function field(string $name, string $label, mixed $value, array $errors = [], array $attributes = [], string $hint = ''): string
{
    $id = "f-$name";
    $described = trim(($hint !== '' ? "$id-hint " : '') . (isset($errors[$name]) ? "$id-error" : ''));
    $attributes += ['type' => 'text'];
    if ($described !== '') {
        $attributes['aria-describedby'] = $described;
    }
    if (isset($errors[$name])) {
        $attributes['aria-invalid'] = 'true';
    }
    $html = '';
    foreach ($attributes as $key => $attribute) {
        $html .= $attribute === true ? " $key" : ($attribute === false ? '' : " $key=\"" . e($attribute) . '"');
    }
    $valueHtml = $attributes['type'] === 'password' ? '' : ' value="' . e(is_scalar($value) ? $value : '') . '"';
    return '<div class="field"><label for="' . e($id) . '">' . e($label) . '</label>'
        . ($hint !== '' ? '<p class="hint" id="' . e($id) . '-hint">' . e($hint) . '</p>' : '')
        . '<input id="' . e($id) . '" name="' . e($name) . '"' . $valueHtml . $html . '>' . field_error($name, $errors) . '</div>';
}

function field_error(string $name, array $errors): string
{
    return isset($errors[$name]) ? '<p class="field-error" id="f-' . e($name) . '-error">' . e($errors[$name]) . '</p>' : '';
}

function pagination(int $page, int $pages, array $query): string
{
    if ($pages <= 1) {
        return '';
    }
    $link = fn (int $to, string $text) => '<a class="button button-quiet" href="?' . e(http_build_query(array_filter($query, fn ($v) => $v !== '') + ['page' => $to])) . '">' . $text . '</a>';
    return '<nav class="pagination" aria-label="Pages">' . ($page > 1 ? $link($page - 1, 'Previous') : '')
        . '<span>Page ' . $page . ' of ' . $pages . '</span>' . ($page < $pages ? $link($page + 1, 'Next') : '') . '</nav>';
}
