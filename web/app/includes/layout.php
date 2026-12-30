<?php
declare(strict_types=1);

// The shell around every page. One menu, drawn three ways by the style sheet: a sidebar on a desktop,
// an icon rail on a tablet, a bottom bar and the Menu page on a phone. None of them needs a script.

/** Section => [label, icon]. An entry appears only when the person can open something in it. */
const SECTIONS = [
    'members' => ['Members', 'users'], 'meetings' => ['Meetings', 'calendar-days'], 'activities' => ['Activities', 'sprout'],
    'rounds' => ['Cash rounds', 'refresh-cw'], 'treasury' => ['Treasury', 'hand-coins'], 'accounts' => ['Bank and accounts', 'landmark'],
    'documents' => ['Documents', 'folder-open'], 'reports' => ['Reports', 'chart-column'], 'settings' => ['Settings', 'settings'],
];
const MENU_GROUPS = ['' => ['overview'], 'People and meetings' => ['members', 'meetings', 'activities'], 'Money' => ['rounds', 'treasury', 'accounts'], 'Records' => ['documents', 'reports'], 'Administration' => ['settings']];

/** Section => ['label', 'icon', 'url', 'pages' => page key => [label, url]]. */
function main_menu(array $actor): array
{
    if ($actor['must_change_password']) {
        return [];
    }
    $menu = can($actor, 'dashboard.view') ? ['overview' => ['label' => 'Overview', 'icon' => 'layout-dashboard', 'url' => '/dashboard.php', 'pages' => []]] : [];
    foreach (SECTIONS as $section => [$label, $icon]) {
        if ($pages = section_tabs($actor, $section)) {
            $menu[$section] = ['label' => $label, 'icon' => $icon, 'url' => reset($pages)[1], 'pages' => $pages];
        }
    }
    return $menu;
}

/** Group heading => the sections of $menu in it. Empty groups are left out. */
function menu_groups(array $menu): array
{
    return array_filter(array_map(fn ($keys) => array_intersect_key($menu, array_flip($keys)), MENU_GROUPS));
}

function section_tabs(array $actor, string $section): array
{
    $tabs = [];
    if ($section === 'settings') {
        $tabs = settings_tabs($actor);
    }
    if ($section === 'accounts' && can($actor, 'finance.view')) {
        $tabs['position'] = ['Money held', '/accounts/index.php'];
    }
    if ($section === 'documents' && (can($actor, 'documents.view') || can($actor, 'own.view') || can($actor, 'finance.view'))) {
        $tabs['library'] = ['Library', '/documents/index.php'];
        if (can($actor, 'documents.review')) {
            $tabs['review'] = ['Text to check', '/documents/index.php?ocr=needs_review'];
        }
    }
    if ($section === 'reports' && reports_for($actor)) {
        $tabs['reports'] = ['Reports', '/reports/index.php'];
    }
    foreach (RECORD_PAGES as $type => [$url, , $label]) {
        if (record_type($type)['section'] === $section && can_open_type($actor, $type)) {
            $tabs[$type] = [$label, $url];
        }
        if ($type === 'receipt' && $section === 'treasury' && can($actor, 'finance.view')) {
            $tabs['obligations'] = ['Owed by members', '/treasury/obligations.php'];
        }
    }
    return $tabs;
}

function settings_tabs(array $actor): array
{
    return array_filter([
        'group' => can($actor, 'settings.view') ? ['Group details', '/settings/index.php'] : null,
        'users' => can($actor, 'users.view') ? ['Sign-in accounts', '/settings/users.php'] : null,
        'roles' => can($actor, 'roles.view') ? ['Roles', '/settings/roles.php'] : null,
        'audit' => can($actor, 'audit.view') ? ['Audit history', '/settings/audit.php'] : null,
        'health' => can($actor, 'health.view') ? ['System status', '/settings/health.php'] : null,
    ]);
}

/** On a phone: up to four places and everything else under Menu. */
function phone_menu(array $menu): array
{
    $first = array_slice(array_intersect_key($menu, ['overview' => 1, 'meetings' => 1, 'treasury' => 1, 'documents' => 1]), 0, 4);
    return $first + ['more' => ['label' => 'Menu', 'icon' => 'menu', 'url' => '/more.php', 'pages' => []]];
}

/** Links to the pages of one section. */
function page_links(array $pages, string $active): string
{
    $html = '';
    foreach ($pages as $key => [$label, $url]) {
        $html .= '<li><a href="' . e($url) . '"' . ($key === $active ? ' aria-current="page"' : '') . '>' . e($label) . '</a></li>';
    }
    return "<ul>$html</ul>";
}

function sidebar(array $menu, string $section, string $tab): string
{
    $html = '';
    foreach (menu_groups($menu) as $group => $items) {
        $html .= '<div class="nav-group">' . ($group === '' ? '' : '<p class="nav-heading">' . e($group) . '</p>') . '<ul>';
        foreach ($items as $key => $item) {
            $here = $key === $section;
            $open = $here && count($item['pages']) > 1;
            // On a tablet the pages below are not shown here, so the section itself is marked too.
            $html .= '<li><a class="nav-link" href="' . e($item['url']) . '"' . ($here ? ' aria-current="' . ($open ? 'true' : 'page') . '"' : '') . '>' . icon($item['icon']) . '<span>' . e($item['label']) . '</span></a>'
                . ($open ? '<div class="nav-pages">' . page_links($item['pages'], $tab) . '</div>' : '') . '</li>';
        }
        $html .= '</ul></div>';
    }
    return '<nav class="sidebar" aria-label="Main">' . brand() . $html . '</nav>';
}

function brand(): string
{
    return '<a class="brand" href="/"><span class="brand-mark" aria-hidden="true">UGG</span><span class="brand-name">' . e(group_settings()['group_name']) . '</span></a>';
}

function top_bar(array $actor, bool $full): string
{
    $words = preg_split('/\s+/', trim($actor['name']));
    $initials = mb_strtoupper(mb_substr($words[0], 0, 1) . (count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
    $unread = $full ? unread_count($actor) : 0;
    return '<header class="topbar">' . brand()
        . ($full ? '<form class="top-search" method="get" action="/search.php" role="search" aria-label="All records"><label class="visually-hidden" for="top-q">Search the records</label>' . icon('search') . '<input id="top-q" type="search" name="q" placeholder="Search the records"></form>' : '')
        . '<div class="tools">' . ($full ? '<a class="tool top-search-link" href="/search.php">' . icon('search', 'Search') . '</a>'
            . '<a class="tool" href="/notifications.php">' . icon('bell', 'Notices') . ($unread ? '<span class="count">' . ($unread > 99 ? '99+' : $unread) . '<span class="visually-hidden"> unread</span></span>' : '') . '</a>' : '')
        . '<details class="user-menu"><summary><span class="avatar" aria-hidden="true">' . e($initials) . '</span><span class="user-name">' . e($actor['name']) . '</span>' . icon('chevron-down') . '</summary><div class="menu-panel">'
        . ($full ? '<a href="/account/index.php">' . icon('user-round') . 'My account</a><a href="/account/password.php">' . icon('key-round') . 'Change password</a>' : '')
        . '<form method="post" action="/logout.php">' . csrf_field() . '<button>' . icon('log-out') . 'Sign out</button></form></div></details></div></header>';
}

function html_head(string $title, string $bodyClass = ''): void
{
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><meta name="theme-color" content="#0e3524"><title>' . e($title) . ' | UGG</title>'
        . '<link rel="icon" href="/assets/icon.svg" type="image/svg+xml"><link rel="preload" href="/assets/fonts/figtree-latin.woff2" as="font" type="font/woff2" crossorigin>'
        . '<link rel="stylesheet" href="' . asset('css/app.css') . '"><script src="' . asset('js/app.js') . '" defer></script></head><body class="' . e($bodyClass) . '">';
}

function render_notice(): void
{
    if (isset($_SESSION['notice'])) {
        [$type, $message] = $_SESSION['notice'];
        unset($_SESSION['notice']);
        echo notice($type, '<p>' . e($message) . '</p>');
    }
}

/** $more: further sentences, for example messages that belong to no visible field. */
function error_summary(?AppError $error, array $more = []): void
{
    if ($error) {
        echo notice('error', '<p>' . e($error->getMessage()) . '</p>' . ($more ? '<p>' . e(implode(' ', $more)) . '</p>' : ''));
    }
}

/**
 * Everything up to the content of a page.
 * $options: back [label, url]; intro (text); status and actions (trusted markup beside the title).
 */
function page_start(array $actor, string $title, string $section, string $tab = '', array $options = []): void
{
    html_head($title, 'app');
    $menu = main_menu($actor);
    echo '<a class="skip" href="#main">Skip to content</a>' . ($menu ? sidebar($menu, $section, $tab) : '') . '<div class="page">' . top_bar($actor, $menu !== []) . '<main id="main" tabindex="-1">';
    $pages = $menu[$section]['pages'] ?? [];
    if (count($pages) > 1) {
        echo '<details class="page-picker"><summary><span>' . e($menu[$section]['label']) . (isset($pages[$tab]) ? ': <strong>' . e($pages[$tab][0]) . '</strong>' : '') . '</span>' . icon('chevron-down') . '</summary><nav aria-label="' . e($menu[$section]['label']) . '">' . page_links($pages, $tab) . '</nav></details>';
    }
    render_notice();
    if (isset($options['back'])) {
        echo '<a class="back" href="' . e($options['back'][1]) . '">' . icon('arrow-left') . e($options['back'][0]) . '</a>';
    }
    echo '<div class="page-head"><div class="page-title"><div class="title-row"><h1>' . e($title) . '</h1>' . (($options['status'] ?? '') === '' ? '' : '<div class="page-status">' . $options['status'] . '</div>') . '</div>'
        . (($options['intro'] ?? '') === '' ? '' : '<p>' . e($options['intro']) . '</p>') . '</div>' . (($options['actions'] ?? '') === '' ? '' : '<div class="page-actions">' . $options['actions'] . '</div>') . '</div>';
}

function page_end(array $actor, string $section = ''): void
{
    echo '</main></div>';
    if ($menu = main_menu($actor)) {
        $places = phone_menu($menu);
        $active = isset($places[$section]) ? $section : 'more';
        echo '<nav class="bottomnav" aria-label="Main, short">';
        foreach ($places as $key => $item) {
            echo '<a href="' . e($item['url']) . '"' . ($key === $active ? ' aria-current="' . ($key === $section ? 'page' : 'true') . '"' : '') . '>' . icon($item['icon']) . '<span>' . e($item['label']) . '</span></a>';
        }
        echo '</nav>';
    }
    echo '</body></html>';
}

function render_error(AppError $e): void
{
    $title = [403 => 'Not allowed', 404 => 'Not found', 409 => 'Changed by someone else', 429 => 'Please wait'][$e->status] ?? 'Something went wrong';
    header('Content-Type: text/html; charset=utf-8');
    html_head($title, 'plain');
    echo '<main id="main" class="card message">' . icon('circle-alert') . '<h1>' . e($title) . '</h1><p>' . e($e->getMessage()) . '</p>'
        . ($e->status >= 500 ? '<p class="muted">Reference: ' . e(request_id()) . '</p>' : '') . link_button('Go to the start page', '/', '', 'arrow-left') . '</main></body></html>';
}
