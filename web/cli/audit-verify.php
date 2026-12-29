<?php
declare(strict_types=1);
require __DIR__ . '/_cli.php';

$result = audit_verify();
echo $result['ok'] ? "OK: {$result['checked']} events are intact.\n" : "PROBLEM: {$result['problem']} {$result['checked']} earlier events are intact.\n";
exit($result['ok'] ? 0 : 1);
