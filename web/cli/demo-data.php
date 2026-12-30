<?php
declare(strict_types=1);
require __DIR__ . '/_cli.php';

// Fills an EMPTY development system with invented people and amounts, for training and screenshots.
// php web/cli/demo-data.php --password='a long pass phrase'
if (is_production() || scalar('SELECT 1 FROM members LIMIT 1')) {
    throw new RuntimeException('Demo data goes only into an empty system with APP_ENV="development".');
}
$password = getopt('', ['password:'])['password'] ?? '';
if ($problem = password_problem($password, 'demo')) {
    throw new RuntimeException($problem);
}
$person = function (string $name, string $login, string $role, ?int $memberId = null) use ($password): array {
    [$id] = insert_user($name, $login, [$role => $role === 'auditor' ? utc_now(90 * 86400) : null], null, $memberId);
    q('UPDATE users SET password_hash = ?, must_change_password = 0, temp_password_expires_at = NULL WHERE public_id = ?', [hash_password($password), $id]);
    return load_actor((int) scalar('SELECT id FROM users WHERE public_id = ?', [$id]));
};
$c = $person('Demo Chairman', 'demo.chairman', 'chairman');
$t = $person('Demo Treasurer', 'demo.treasurer', 'treasurer');
$s = $person('Demo Secretary', 'demo.secretary', 'secretary');
$person('Demo Auditor', 'demo.auditor', 'auditor');

$act = fn (array $who, string $type, string $id, string $action) => act_on_record($who, $type, $id, $action, (int) load_record(null, $type, $id)['row_version']);
$submit = function (array $who, string $type, array $input) use ($act): string {
    $id = save_record($who, $type, null, $input);
    $act($who, $type, $id, 'submit');
    return $id;
};
$approved = function (array $who, string $type, array $input) use ($submit, $act, $c): string {
    $id = $submit($who, $type, $input);
    $act($c, $type, $id, 'approve');
    return $id;
};
$paper = function (string $title, string $category, string $text, array $who, string $visibility = 'finance', array $more = []): string {
    $path = UGG_STORAGE . '/temp/demo-' . bin2hex(random_bytes(6));
    file_put_contents($path, "DEMO DATA, NOT A REAL RECORD\n\n$text\n");
    try {
        return store_document($who, null, $more + ['title' => $title, 'category' => $category, 'visibility' => $visibility], [[$path, preg_replace('/\W+/', '-', strtolower($title)) . '.txt']]);
    } finally {
        unlink($path);
    }
};
$ref = fn (string $kind, mixed $id) => reference_label($kind, $id)['id'];
$zone = new DateTimeZone(group_settings()['timezone']);
$month = fn (int $ago) => (new DateTimeImmutable('first day of this month', $zone))->modify("-$ago months")->format('Y-m') . '-27';
$months = [$month(4), $month(3), $month(2), $month(1)];
$begin = $month(12);

$members = [];
foreach (['Amina Birungi', 'Brian Kato', 'Catherine Auma', 'Daniel Okello', 'Esther Namuli', 'Francis Mugisha', 'Grace Adong', 'Henry Ssali', 'Irene Akello', 'Joseph Wasswa'] as $i => $name) {
    $members[] = $id = save_record($s, 'member', null, ['full_name' => "$name (demo)", 'phone' => sprintf('0700 000 %03d', $i + 1)]);
    $approved($s, 'membership_change', ['member_id' => $id, 'change_type' => 'admit', 'effective_date' => $begin, 'shares' => 1, 'reason' => 'Demo register']);
}
$person('Demo Member', 'demo.member', 'member', (int) scalar('SELECT id FROM members WHERE public_id = ?', [$members[0]]));
$rates = ['receiver_amount' => '30000', 'membership_fee' => '10000', 'late_fine' => '2000', 'basis' => 'Demo minutes'];
$approved($s, 'policy', $rates + ['version_label' => 'Earlier rates (demo)', 'effective_from' => $begin, 'ordinary_amount' => '50000', 'nonreceiver_amount' => '10000']);
$approved($s, 'policy', $rates + ['version_label' => 'Current rates (demo)', 'effective_from' => $months[2], 'ordinary_amount' => '50000', 'nonreceiver_amount' => '20000']);
add_suggested_accounts($t);
$a = [];
foreach (rows('SELECT code, public_id FROM accounts') as $account) {
    $act($t, 'account', $account['public_id'], 'submit');
    $act($c, 'account', $account['public_id'], 'approve');
    $a[$account['code']] = $account['public_id'];
}
$approved($t, 'manual_journal', ['entry_kind' => 'opening', 'business_date' => (new DateTimeImmutable($months[0]))->modify('-20 days')->format('Y-m-d'), 'description' => 'Opening bank balance (demo)', 'evidence_id' => $paper('Opening bank balance', 'bank_statement', 'Balance 412,000', $t), 'lines' => ['lines' => [['account_id' => $a['1100'], 'debit' => '412000'], ['account_id' => $a['3000'], 'credit' => '412000']]]]);
$cycle = $approved($t, 'cycle', ['name' => 'Demo cycle', 'starts_on' => $months[0], 'schedule_reference' => 'Demo order sheet', 'lines' => ['members' => array_map(fn ($m, $i) => ['member_id' => $m, 'shares' => 1, 'share_value' => '50000', 'recipient_order' => $i + 1], $members, array_keys($members))]]);
foreach ($months as $n => $day) {
    $last = $n === count($months) - 1;
    $meeting = save_record($s, 'meeting', null, ['meeting_date' => $day, 'planned_time' => '18:00', 'started_at' => '18:20', 'state' => 'held', 'venue' => 'Demo hall', 'agenda' => "1. Opening\n2. Cash round\n3. Treasury\n4. Any other business", 'lines' => ['attendance' => array_map(fn ($m, $i) => ['member_id' => $m, 'attendance_status' => $i === $n + 5 ? 'late' : ($i === 9 && $n === 1 ? 'apology' : 'present')], $members, array_keys($members))]]);
    $act($s, 'meeting', $meeting, 'submit');
    $minutes = $submit($s, 'minutes', ['meeting_id' => $meeting, 'title' => 'Minutes of ' . show_date($day), 'discussion' => "The chairman opened the meeting at 6:20 pm.\n\nThe cash round took place and both recipients signed.\n\nThe treasurer presented the treasury record.", 'next_meeting' => 'The 27th of next month, 6:00 pm']);
    $recipients = array_map(fn ($i) => ['member_id' => $members[$i], 'gross_payout' => '250000', 'retained_savings' => '30000', 'recipient_ack' => $day, 'treasurer_ack' => $day, 'chairman_ack' => $day], [2 * $n, 2 * $n + 1]);
    $sheet = $paper('Signed contribution sheet ' . $day, 'contribution_sheet', "Sitting of $day\nTen contributions of 50,000\nTwo payouts of 250,000, 30,000 kept from each", $t, 'finance', ['meeting_id' => $meeting]);
    $round = save_record($t, 'cash_round', null, ['cycle_id' => $cycle, 'meeting_id' => $meeting, 'sitting_number' => $n + 1, 'retained_account_id' => $a['1000'], 'evidence_id' => $sheet, 'lines' => ['contributions' => array_map(fn ($m) => ['member_id' => $m, 'expected_amount' => '50000', 'paid_amount' => '50000'], $members), 'recipients' => $recipients]]);
    $draft = meeting_assessment_lines((int) load_record(null, 'meeting', $meeting)['id']);
    $assessment = $submit($t, 'assessment', ['title' => $draft['title'], 'assessment_type' => 'meeting', 'meeting_id' => $meeting, 'due_date' => $day, 'policy_version_id' => $ref('policy', $draft['policy_version_id']), 'source_rule' => $draft['source_rule'], 'lines' => ['lines' => array_map(fn ($l) => ['member_id' => $ref('member', $l['member_id'])] + $l, $draft['lines']['lines'])]]);
    $act($t, 'cash_round', $round, 'submit');
    if ($last) {
        continue; // The latest month is left waiting, so the review queue has something in it.
    }
    foreach ([['meeting', $meeting], ['minutes', $minutes], ['assessment', $assessment], ['cash_round', $round]] as [$type, $id]) {
        $act($c, $type, $id, 'approve');
    }
    $act($c, 'minutes', $minutes, 'publish');
    foreach (rows("SELECT o.public_id, m.public_id AS member, o.assessed_amount FROM obligations o JOIN members m ON m.id = o.member_id JOIN meetings g ON g.id = o.meeting_id WHERE g.public_id = ? AND o.category = 'treasury_nonreceiving' ORDER BY o.id", [$meeting]) as $k => $o) {
        if ($n === 2 && $k > 5) {
            continue;
        }
        $approved($t, 'receipt', ['received_on' => $day, 'category' => 'member_payment', 'member_id' => $o['member'], 'amount' => $o['assessed_amount'], 'method' => 'cash', 'account_id' => $a['1000'], 'meeting_id' => $meeting, 'evidence_id' => $sheet, 'lines' => ['allocations' => [['obligation_id' => $o['public_id'], 'amount' => $o['assessed_amount']]]]]);
    }
    $approved($t, 'expense', ['paid_on' => $day, 'category' => 'refreshments', 'description' => 'Refreshments', 'amount' => '15000', 'account_id' => $a['1000'], 'meeting_id' => $meeting, 'evidence_id' => $sheet]);
}
$approved($t, 'fine', ['member_id' => $members[5], 'meeting_id' => (string) scalar('SELECT public_id FROM meetings ORDER BY id LIMIT 1'), 'amount' => '2000', 'reason' => 'Late attendance', 'rate_source' => 'Demo policy']);
$banked = (new DateTimeImmutable($months[1]))->modify('+1 day')->format('Y-m-d');
$approved($t, 'transfer', ['sent_on' => $banked, 'from_account_id' => $a['1000'], 'to_account_id' => $a['1100'], 'amount' => '200000', 'external_reference' => 'DEMO-1', 'evidence_id' => $paper('Bank deposit slip', 'receipt', 'Deposit 200,000', $t)]);
$approved($t, 'valuation', ['account_id' => $a['1200'], 'valuation_date' => $months[2], 'capital' => '1200000', 'earnings' => '31500.50', 'closing_value' => '1231500.50', 'source_quality' => 'official', 'evidence_id' => $paper('Unit trust statement', 'unit_trust_statement', "Capital 1,200,000\nNet earnings 31,500.50", $t)]);
save_record($s, 'activity', null, ['title' => 'Hospital visit (demo)', 'activity_type' => 'visit', 'activity_date' => $banked, 'location' => 'Demo hospital', 'visibility' => 'members']);
save_record($s, 'action', null, ['description' => 'Collect the missing deposit slip', 'assigned_user_id' => $t['public_id'], 'due_date' => $months[3]]);
save_record($s, 'meeting', null, ['meeting_date' => next_usual_sitting(group_settings())->format('Y-m-d'), 'planned_time' => '18:00', 'state' => 'scheduled', 'venue' => 'Demo hall']);
$paper('Constitution', 'constitution', 'Demo constitution for training.', $c, 'members');
while (run_ocr_job()) {
}
echo "Demo data added. Sign in as demo.chairman, demo.treasurer, demo.secretary, demo.auditor or demo.member.\n";
