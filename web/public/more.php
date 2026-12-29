<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

$actor = page_actor();
page_start($actor, 'More', 'more');
echo '<ul class="big-links">' . implode('', array_map(fn ($m) => '<li><a href="' . e($m[1]) . '">' . e($m[0]) . '</a></li>', [...array_values(main_menu($actor)), ['Search', '/search.php'], ['Notices', '/notifications.php'], ['My account', '/account/index.php']])) . '</ul>';
page_end($actor, 'more');
