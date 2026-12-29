<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor();
$reports = reports_for($actor);
if (!$reports) {
    throw new AppError(403, 'FORBIDDEN', 'Your role does not allow this.');
}
page_start($actor, 'Reports', 'reports', 'reports');
echo '<div class="cards">';
foreach ($reports as $key => [$title, , , $about]) {
    echo '<section class="card"><h2><a href="/reports/view.php?report=' . e($key) . '">' . e($title) . '</a></h2><p class="muted">' . e($about) . '</p></section>';
}
echo '</div>';
page_end($actor, 'reports');
