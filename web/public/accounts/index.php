<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('finance.view');
$day = valid_date(query_text('to')) ?? today();
$p = consolidated_position($actor, $day);
page_start($actor, 'Money held', 'accounts', 'position', ['intro' => 'One balance per account. Collections, cash-round turnover and earlier valuations are not added.']);
echo filter_bar(filter_field('to', 'As at', $day), false, '', 'Show');
echo '<div class="stats">' . stat_card('Verified against official statements', $p['currency'] . ' ' . show_money($p['verified_total']), '', 'shield-check')
    . stat_card('Identified but not verified', $p['currency'] . ' ' . show_money($p['unverified_total']), '', 'clock') . '</div>';
$rows = array_map(fn ($a) => ['<a href="' . e(record_url('account', $a['id'])) . '">' . e($a['name']) . '</a>', e(show_date($a['as_of'])), e(show_money($a['balance'])), e($a['source'] === 'statement' ? SOURCE_QUALITY[$a['source_quality']] . ' statement' : 'Group records'),
    $a['verified'] ? badge('Verified', 'good') : badge('Not verified', 'warn'), e(trim(($a['capital'] !== null ? 'Capital ' . show_money($a['capital']) . ', net earnings ' . show_money($a['earnings']) . '. ' : '') . $a['note']))], $p['accounts']);
echo card('', $rows ? data_table(['Account', ['As at', 'nowrap'], ['Balance', 'number'], 'Source', 'Checked', 'Note'], $rows, ['caption' => 'Balance of each account', 'total' => ['Identified funds', '', e(show_money($p['identified_total'])), '', '', '']])
    : empty_state('No account has an approved balance yet', 'Balances appear once an opening balance, a record or a statement is approved.', '', 'landmark'), '', 'card-table');
page_end($actor, 'accounts');
