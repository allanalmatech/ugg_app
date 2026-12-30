<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

$actor = page_actor();
page_start($actor, 'Menu', 'more');
$menu = main_menu($actor);
echo '<nav class="menu-page" aria-label="All pages">';
foreach (menu_groups($menu) as $group => $items) {
    echo '<div>' . ($group === '' ? '' : '<h2>' . e($group) . '</h2>');
    foreach ($items as $item) {
        echo '<section class="card"><a class="menu-section" href="' . e($item['url']) . '">' . icon($item['icon']) . '<span>' . e($item['label']) . '</span></a>' . (count($item['pages']) > 1 ? page_links($item['pages'], '') : '') . '</section>';
    }
    echo '</div>';
}
echo '</nav>';
page_end($actor, 'more');
