<?php
declare(strict_types=1);

/** Menu entries exist only for modules that work. Each phase adds its own. */
function main_menu(array $actor): array
{
    $menu = [];
    if (can($actor, 'dashboard.view')) {
        $menu['overview'] = ['Overview', '/dashboard.php'];
    }
    if ($tabs = settings_tabs($actor)) {
        $menu['settings'] = ['Settings', reset($tabs)[1]];
    }
    $menu['account'] = ['My account', '/account/index.php'];
    return $menu;
}

function settings_tabs(array $actor): array
{
    return array_filter([
        'group' => can($actor, 'settings.view') ? ['Group', '/settings/index.php'] : null,
        'users' => can($actor, 'users.view') ? ['Accounts', '/settings/users.php'] : null,
        'roles' => can($actor, 'roles.view') ? ['Roles', '/settings/roles.php'] : null,
        'audit' => can($actor, 'audit.view') ? ['Audit history', '/settings/audit.php'] : null,
        'health' => can($actor, 'health.view') ? ['System status', '/settings/health.php'] : null,
    ]);
}

function menu_links(array $items, string $active): string
{
    $html = '';
    foreach ($items as $key => [$label, $url]) {
        $html .= '<a href="' . e($url) . '"' . ($key === $active ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
    }
    return $html;
}

function html_head(string $title, string $bodyClass = ''): void
{
    $version = substr(hash('sha256', (string) filemtime(__DIR__ . '/../../public/assets/css/app.css')), 0, 8);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><meta name="theme-color" content="#12402b"><title>' . e($title) . ' | UGG</title>'
        . '<link rel="icon" href="/assets/icon.svg" type="image/svg+xml">'
        . '<link rel="stylesheet" href="/assets/css/app.css?v=' . $version . '"><script src="/assets/js/app.js?v=' . $version . '" defer></script></head><body class="' . e($bodyClass) . '">';
}

function render_notice(): void
{
    if (isset($_SESSION['notice'])) {
        [$type, $message] = $_SESSION['notice'];
        unset($_SESSION['notice']);
        echo '<div class="notice notice-' . e($type) . '" role="status">' . e($message) . '</div>';
    }
}

function error_summary(?AppError $error): void
{
    if ($error) {
        echo '<div class="notice notice-error" role="alert">' . e($error->getMessage()) . '</div>';
    }
}

function page_start(array $actor, string $title, string $section, string $tab = ''): void
{
    html_head($title);
    $menu = main_menu($actor);
    echo '<a class="skip" href="#main">Skip to content</a><header class="topbar"><div class="topbar-inner"><a class="brand" href="/dashboard.php"><span class="brand-mark" aria-hidden="true">UGG</span><span class="brand-name">'
        . e(group_settings()['group_name']) . '</span></a><nav class="mainnav" aria-label="Main">' . menu_links($menu, $section) . '</nav>'
        . '<form method="post" action="/logout.php">' . csrf_field() . '<button class="button button-onheader">Sign out</button></form></div></header>'
        . '<main id="main" tabindex="-1">';
    if ($section === 'settings') {
        echo '<nav class="tabs" aria-label="Settings">' . menu_links(settings_tabs($actor), $tab) . '</nav>';
    }
    render_notice();
    echo '<h1>' . e($title) . '</h1>';
}

function page_end(?array $actor = null, string $section = ''): void
{
    echo '</main>';
    if ($actor) {
        echo '<nav class="bottomnav" aria-label="Main">' . menu_links(main_menu($actor), $section) . '</nav>';
    }
    echo '</body></html>';
}

function render_error(AppError $e): void
{
    $titles = [403 => 'Not allowed', 404 => 'Not found', 409 => 'Changed by someone else', 429 => 'Please wait'];
    header('Content-Type: text/html; charset=utf-8');
    html_head($titles[$e->status] ?? 'Something went wrong', 'plain');
    echo '<main id="main" class="card narrow"><h1>' . e($titles[$e->status] ?? 'Something went wrong') . '</h1><p>' . e($e->getMessage()) . '</p>'
        . ($e->status >= 500 ? '<p class="muted">Reference: ' . e(request_id()) . '</p>' : '') . '<p><a class="button" href="/">Go to the overview</a></p>';
    page_end();
}
