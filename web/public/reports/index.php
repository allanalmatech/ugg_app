<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor();
$reports = reports_for($actor);
if (!$reports) {
    throw new AppError(403, 'FORBIDDEN', 'Your role does not allow this.');
}
page_start($actor, 'Reports', 'reports', 'reports', ['intro' => 'Open a report to choose its dates, then read it here or save it as PDF, CSV or Word.']);
echo '<ul class="link-cards">';
foreach ($reports as $key => [$title, , , $about]) {
    echo '<li><a class="link-card" href="/reports/view.php?report=' . e($key) . '"><strong>' . e($title) . icon('chevron-right') . '</strong><span>' . e($about) . '</span></a></li>';
}
echo '</ul>';
page_end($actor, 'reports');
