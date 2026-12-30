<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('finance.view');
$member = query_text('member');
$open = query_text('open') !== '0';
$page = page_number();
$result = list_obligations($actor, ['member' => $member, 'open' => $open], $page);
page_start($actor, 'Owed by members', 'treasury', 'obligations', ['intro' => 'What members owe under approved assessments and fines. These are not money held.']);
echo filter_bar('<div class="field"><label for="member">Member</label>' . field_input($actor, ['name' => 'member', 'type' => 'ref:member'], 'member', 'member', $member, false) . '</div>'
    . select_field('open', 'Show', ['1' => 'Outstanding only', '0' => 'All'], $open ? '1' : '0'), $member !== '' || !$open, '/treasury/obligations.php');
$money = ['assessed_amount', 'waived_amount', 'paid_amount', 'open_amount'];
$rows = array_map(fn ($o) => [e($o['member']['label']), e(show_date($o['due_date'])), e($o['description']), ...array_map(fn ($k) => e(show_money($o[$k])), $money)], $result['items']);
echo card('', ($rows ? data_table(['Member', ['Due', 'nowrap'], 'Description', ['Assessed', 'number'], ['Waived', 'number'], ['Paid', 'number'], ['Outstanding', 'number']], $rows, ['caption' => 'Owed by members'])
    : empty_state('Nothing owed', $member !== '' ? 'This member has nothing outstanding.' : 'Approved assessments and fines appear here until they are paid.', '', 'circle-check'))
    . pagination($page, $result['pages'], ['member' => $member, 'open' => $open ? '1' : '0']), '', 'card-table');
page_end($actor, 'treasury');
