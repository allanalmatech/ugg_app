<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('health.view');
$checks = health_checks($actor);
$bad = count(array_filter($checks, fn ($c) => !$c['ok']));
page_start($actor, 'System status', 'settings', 'health', ['status' => $bad ? badge("$bad need" . ($bad === 1 ? 's' : '') . ' attention', 'warn') : badge('All in order', 'good')]);
echo card('', data_table(['Check', 'Result', 'Details'], array_map(fn ($c) => [e($c['label']), $c['ok'] ? badge('OK', 'good') : badge('Needs attention', 'warn'), e($c['detail'])], $checks), ['caption' => 'System checks']), '', 'card-table');
page_end($actor, 'settings');
