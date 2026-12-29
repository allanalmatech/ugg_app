<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('health.view');
$checks = health_checks($actor);
page_start($actor, 'System status', 'settings', 'health');
?>
<section class="card"><div class="table-wrap"><table>
  <thead><tr><th scope="col">Check</th><th scope="col">Result</th><th scope="col">Details</th></tr></thead>
  <tbody><?php foreach ($checks as $check): ?>
    <tr><th scope="row"><?= e($check['label']) ?></th><td><?= $check['ok'] ? badge('OK', 'good') : badge('Needs attention', 'warn') ?></td><td><?= e($check['detail']) ?></td></tr>
  <?php endforeach ?></tbody></table></div></section>
<?php page_end($actor, 'settings');
