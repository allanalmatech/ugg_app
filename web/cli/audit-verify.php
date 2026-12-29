<?php
declare(strict_types=1);
require __DIR__ . '/_cli.php';

$audit = audit_verify();
echo $audit['ok'] ? "Audit history: {$audit['checked']} events are intact. " : "PROBLEM in the audit history: {$audit['problem']} ";
$ledger = ledger_verify();
echo $ledger ? 'PROBLEM in the journal: ' . implode(' ', $ledger) . "\n" : "Journal: every entry balances.\n";
exit($audit['ok'] && !$ledger ? 0 : 1);
