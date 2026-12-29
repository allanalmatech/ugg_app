<?php
declare(strict_types=1);

/** Section 15 of the specification: every amount here is made up. */
final class FinanceTest extends DatabaseTestCase
{
    private array $a;

    private function receipt(string $member, string $amount, array $more = []): array
    {
        return $more + ['received_on' => '2026-06-27', 'category' => 'member_payment', 'member_id' => $member, 'amount' => $amount, 'method' => 'cash', 'account_id' => $this->a['1000'], 'evidence_id' => $this->evidence()];
    }

    private function assessment(array $lines, array $more = []): string
    {
        return $this->approved($this->officers()['t'], 'assessment', $more + ['title' => 'Test assessment', 'assessment_type' => 'other', 'due_date' => '2026-06-27', 'source_rule' => 'Test rule', 'evidence_id' => $this->evidence(), 'lines' => ['lines' => $lines]]);
    }

    public function testAdmissionAssessmentIsOwedNotPaid(): void
    {
        [$m] = $this->members(1);
        $line = fn ($category, $times, $each) => ['member_id' => $m, 'category' => $category, 'description' => $category, 'quantity' => $times, 'unit_amount' => $each];
        // 10,000 once + 11 x 60,000 + 1 x 10,000 = 680,000.
        $lines = [$line('membership_fee', 1, '10,000'), $line('ordinary_arrears', 11, '60000'), $line('catch_up', 1, '10000')];
        $this->assessment($lines, ['assessment_type' => 'catch_up']);
        $s = member_statement($this->officers()['t'], $m);
        $this->assertSame(['680000.00', '0.00', '680000.00', '0.00'], [$s['totals']['assessed'], $s['totals']['applied'], $s['totals']['outstanding'], $s['totals']['received']]);
        $this->assertSame(0, (int) scalar('SELECT COUNT(*) FROM journal_entries'));
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->assessment([$lines[0]]));
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->assessment([$line('catch_up', 1, '5')], ['evidence_id' => '']));
    }

    /** @return array{0:string,1:array} the round input for ten members at 50,000 with two recipients */
    private function round(array $members, string $meeting, array $recipients, int $sitting = 1, array $more = []): array
    {
        $cycle = (string) scalar('SELECT public_id FROM cycles LIMIT 1') ?: $this->approved($this->officers()['t'], 'cycle', ['name' => 'Test cycle', 'starts_on' => '2026-01-27', 'schedule_reference' => 'Test sheet',
            'lines' => ['members' => array_map(fn ($m) => ['member_id' => $m, 'shares' => 1, 'share_value' => '50000'], $members)]]);
        return $more + ['cycle_id' => $cycle, 'meeting_id' => $meeting, 'sitting_number' => $sitting, 'retained_account_id' => $this->a['1000'], 'evidence_id' => $this->evidence(),
            'lines' => ['contributions' => array_map(fn ($m) => ['member_id' => $m, 'expected_amount' => '50000', 'paid_amount' => '50000'], $members), 'recipients' => $recipients]];
    }

    public function testMonthlyRoundPostsOnlyRetainedSavings(): void
    {
        $this->a = $this->accounts();
        ['t' => $t, 's' => $s, 'c' => $c] = $this->officers();
        $members = $this->members(10);
        $this->approved($s, 'policy', ['version_label' => 'Rates', 'effective_from' => '2026-01-01', 'ordinary_amount' => '50000', 'receiver_amount' => '30000', 'nonreceiver_amount' => '10000', 'membership_fee' => '10000', 'late_fine' => '2000', 'basis' => 'Test']);
        $meeting = $this->meeting('2026-06-27');
        $recipients = [['member_id' => $members[0], 'gross_payout' => '250000', 'retained_savings' => '30000'], ['member_id' => $members[1], 'gross_payout' => '250000', 'retained_savings' => '30000']];
        $round = save_record($t, 'cash_round', null, $this->round($members, $meeting, $recipients));
        // The treasury obligations are worked out from the recorded recipients.
        $draft = meeting_assessment_lines((int) load_record(null, 'meeting', $meeting)['id']);
        $this->assertSame('140000.00', sum_money(array_column($draft['lines']['lines'], 'unit_amount')));
        $this->assessment(array_map(fn ($l) => ['member_id' => reference_label('member', $l['member_id'])['id']] + $l, $draft['lines']['lines']), ['assessment_type' => 'meeting', 'meeting_id' => $meeting]);
        $this->act($t, 'cash_round', $round, 'submit');
        $this->act($c, 'cash_round', $round, 'approve');
        $this->assertSame('60000.00', $this->balance($this->a['1000']), 'Only the two retained amounts are group money.');
        $this->assertSame(['60000.00', '60000.00'], [scalar('SELECT SUM(amount) FROM receipts'), scalar("SELECT SUM(amount) FROM receipt_allocations WHERE status = 'approved'")]);
        $this->assertSame('220000.00', load_record(null, 'cash_round', $round)['lines']['recipients'][0]['net_payout']);
        // The same savings cannot be typed in again as a receipt, nor the meeting recorded twice.
        $this->assertAppError('VALIDATION_ERROR', fn () => save_record($t, 'receipt', null, $this->receipt($members[0], '30000', ['method' => 'retained'])));
        $again = save_record($t, 'cash_round', null, $this->round($members, $meeting, $recipients, 2, ['explanation' => 'Test']));
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->act($t, 'cash_round', $again, 'submit'));
        // Reversing the round takes back its receipts and frees the obligations.
        $r = request_reversal($t, 'cash_round', $round, ['reversal_date' => '2026-07-01', 'reason' => 'Wrong sheet']);
        $this->act($c, 'reversal', $r, 'approve');
        $this->assertSame('0.00', $this->balance($this->a['1000']));
        $this->assertSame('140000.00', (string) scalar('SELECT SUM(open_amount) FROM obligation_balances'));
        $this->assertSame([], ledger_verify());
    }

    public function testOddFinalSittingNeedsAnExplanation(): void
    {
        $this->a = $this->accounts();
        $t = $this->officers()['t'];
        $members = $this->members(5);
        $input = $this->round($members, $this->meeting('2026-06-27'), [['member_id' => $members[4], 'gross_payout' => '250000', 'retained_savings' => '0']]);
        $id = save_record($t, 'cash_round', null, $input);
        $this->assertStringContainsString('One recipient', load_record(null, 'cash_round', $id)['review_flags']);
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->act($t, 'cash_round', $id, 'submit'));
        save_record($t, 'cash_round', $id, ['explanation' => 'Last sitting with one member left, resolution 9.', 'row_version' => 1]);
        $this->act($t, 'cash_round', $id, 'submit');
        $this->act($this->officers()['c'], 'cash_round', $id, 'approve');
        $this->assertSame('250000.00', load_record(null, 'cash_round', $id)['lines']['recipients'][0]['gross_payout']);
        $this->assertSame(0, (int) scalar('SELECT COUNT(*) FROM journal_entries'), 'Nothing was kept back.');
        $bad = $input;
        $bad['lines']['recipients'][0] = ['member_id' => $members[4], 'gross_payout' => '250000', 'retained_savings' => '30000', 'net_payout' => '250000'];
        $this->assertAppError('VALIDATION_ERROR', fn () => save_record($t, 'cash_round', null, $bad));
    }

    public function testOneReceiptSettlesSeveralThings(): void
    {
        $this->a = $this->accounts();
        ['t' => $t, 'c' => $c] = $this->officers();
        [$m, $other] = $this->members(2);
        $this->assessment([['member_id' => $m, 'category' => 'catch_up', 'description' => 'One', 'quantity' => 1, 'unit_amount' => '40000'], ['member_id' => $m, 'category' => 'other', 'description' => 'Two', 'quantity' => 1, 'unit_amount' => '30000'], ['member_id' => $other, 'category' => 'other', 'description' => 'Theirs', 'quantity' => 1, 'unit_amount' => '5000']]);
        [$one, $two, $theirs] = [$this->obligationOf($m, 'catch_up'), $this->obligationOf($m, 'other'), $this->obligationOf($other, 'other')];
        $pay = fn (array $rows) => ['lines' => ['allocations' => array_map(fn ($o, $x) => ['obligation_id' => $o, 'amount' => $x], array_keys($rows), $rows)]];
        $this->assertAppError('VALIDATION_ERROR', fn () => save_record($t, 'receipt', null, $this->receipt($m, '60000', $pay([$one => '40000', $two => '30000']))));
        $this->assertAppError('VALIDATION_ERROR', fn () => save_record($t, 'receipt', null, $this->receipt($m, '60000', $pay([$theirs => '5000']))));
        $receipt = $this->approved($t, 'receipt', $this->receipt($m, '60000', $pay([$one => '40000', $two => '10000'])));
        $s = member_statement($t, $m);
        $this->assertSame(['60000.00', '50000.00', '20000.00', '10000.00'], [$s['totals']['received'], $s['totals']['applied'], $s['totals']['outstanding'], $s['totals']['credit']]);
        // The rest is used later without a second receipt or journal entry.
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->approved($t, 'allocation', ['receipt_id' => $receipt, 'obligation_id' => $two, 'amount' => '10001']));
        // A receipt can settle one obligation once, so the remainder goes to another.
        $this->assessment([['member_id' => $m, 'category' => 'ordinary_arrears', 'description' => 'Three', 'quantity' => 1, 'unit_amount' => '10000']]);
        $this->approved($t, 'allocation', ['receipt_id' => $receipt, 'obligation_id' => $this->obligationOf($m, 'ordinary_arrears'), 'amount' => '10000']);
        $this->assertSame('0.00', member_statement($t, $m)['totals']['credit']);
        $this->assertSame(1, (int) scalar('SELECT COUNT(*) FROM journal_entries'));
        // An assessment with payments on it cannot be reversed from under them.
        $r = request_reversal($t, 'assessment', (string) scalar("SELECT a.public_id FROM assessments a ORDER BY id LIMIT 1"), ['reversal_date' => '2026-07-01', 'reason' => 'Test']);
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->act($c, 'reversal', $r, 'approve'));
    }

    public function testDuplicateReferenceAndRetry(): void
    {
        $this->a = $this->accounts();
        $t = $this->officers()['t'];
        [$m] = $this->members(1);
        $input = $this->receipt($m, '20000', ['method' => 'mobile_money', 'external_reference' => 'TEST-REF-1', 'idempotency_key' => 'retry-key-1']);
        $id = $this->approved($t, 'receipt', $input);
        $this->assertSame($id, save_record($t, 'receipt', null, $input));
        $this->assertArrayHasKey('external_reference', $this->assertAppError('VALIDATION_ERROR', fn () => save_record($t, 'receipt', null, ['idempotency_key' => 'retry-key-2'] + $input))->fields);
        $this->assertSame([1, 1], [(int) scalar('SELECT COUNT(*) FROM receipts'), (int) scalar('SELECT COUNT(*) FROM journal_entries')]);
        // Approving again does nothing.
        $this->assertAppError('CONFLICT', fn () => $this->act($this->officers()['c'], 'receipt', $id, 'approve'));
        $this->assertSame('20000.00', $this->balance($this->a['1000']));
    }

    public function testFineAndItsPaymentAreSeparate(): void
    {
        $this->a = $this->accounts();
        ['t' => $t, 'c' => $c] = $this->officers();
        [$m] = $this->members(1);
        $meeting = $this->meeting('2026-06-27', [$m => 'late'], true);
        $fine = ['member_id' => $m, 'meeting_id' => $meeting, 'amount' => '2000', 'reason' => 'Late', 'rate_source' => 'Test policy'];
        $this->approved($t, 'fine', $fine);
        $this->assertSame('0.00', $this->balance($this->a['1000']));
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->approved($t, 'fine', $fine));
        $o = $this->obligationOf($m, 'fine');
        $this->approved($t, 'waiver', ['obligation_id' => $o, 'amount' => '500', 'effective_date' => '2026-06-28', 'reason' => 'Test']);
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->approved($t, 'waiver', ['obligation_id' => $o, 'amount' => '1501', 'effective_date' => '2026-06-28', 'reason' => 'Test']));
        $this->approved($t, 'receipt', $this->receipt($m, '1500', ['lines' => ['allocations' => [['obligation_id' => $o, 'amount' => '1500']]]]));
        $this->assertSame('0.00', member_statement($t, $m)['totals']['outstanding']);
        // Refreshments are an expense, not a smaller deposit.
        $this->approved($t, 'expense', ['paid_on' => '2026-06-27', 'category' => 'refreshments', 'description' => 'Tea', 'amount' => '1000', 'account_id' => $this->a['1000'], 'evidence_id' => $this->evidence()]);
        $report = build_report($c, 'receipts_expenses', ['from' => '2026-06-01', 'to' => '2026-06-30']);
        $this->assertSame(['1500.00', '1000.00'], [$report['sections'][0]['totals'][1], $report['sections'][1]['totals'][1]]);
        $this->assertSame('500.00', $this->balance($this->a['1000']));
    }

    public function testJournalIsBalancedAndPermanent(): void
    {
        $this->a = $this->accounts();
        ['t' => $t, 'c' => $c] = $this->officers();
        [$m] = $this->members(1);
        $id = $this->approved($t, 'receipt', $this->receipt($m, '1234.50', ['external_reference' => 'R-1']));
        $uneven = save_record($t, 'manual_journal', null, ['entry_kind' => 'adjustment', 'business_date' => '2026-06-27', 'description' => 'Uneven', 'evidence_id' => $this->evidence(), 'lines' => ['lines' => [['account_id' => $this->a['1000'], 'debit' => '10'], ['account_id' => $this->a['4000'], 'credit' => '9']]]]);
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->act($t, 'manual_journal', $uneven, 'submit'));
        foreach (['UPDATE journal_lines SET debit = 1', 'DELETE FROM journal_entries', "UPDATE journal_entries SET total = 1"] as $sql) {
            try {
                q($sql);
                $this->fail("$sql was accepted.");
            } catch (PDOException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertAppError('CONFLICT', fn () => save_record($t, 'receipt', $id, ['amount' => '1', 'row_version' => load_record(null, 'receipt', $id)['row_version']]));
        $r = request_reversal($t, 'receipt', $id, ['reversal_date' => '2026-06-28', 'reason' => 'Wrong member']);
        $this->assertAppError('CONFLICT', fn () => request_reversal($t, 'receipt', $id, ['reversal_date' => '2026-06-28', 'reason' => 'Twice']));
        $this->assertAppError('FORBIDDEN', fn () => $this->act($t, 'reversal', $r, 'approve'));
        $this->act($c, 'reversal', $r, 'approve');
        $entries = rows('SELECT id, reversal_of, total FROM journal_entries ORDER BY id');
        $this->assertSame([[null, '1234.50'], [$entries[0]['id'], '1234.50']], array_map(fn ($e) => [$e['reversal_of'], $e['total']], $entries));
        $this->assertSame('0.00', $this->balance($this->a['1000']));
        // The corrected record can use the same slip reference.
        $this->approved($t, 'receipt', $this->receipt($m, '1000', ['external_reference' => 'R-1']));
        $this->assertSame([], ledger_verify());
        $this->assertAppError('NOT_FOUND', fn () => save_record($t, 'reversal', null, []));
    }

    /** Opening balances, a transfer, a unit trust value and a bank reconciliation. */
    public function testPositionCountsEverythingOnce(): void
    {
        $this->a = $this->accounts();
        ['t' => $t, 'c' => $c] = $this->officers();
        [$m] = $this->members(1);
        $opening = fn (string $account, string $amount) => ['entry_kind' => 'opening', 'business_date' => '2026-05-31', 'description' => 'Opening', 'evidence_id' => $this->evidence(), 'lines' => ['lines' => [['account_id' => $account, 'debit' => $amount], ['account_id' => $this->a['3000'], 'credit' => $amount]]]];
        $this->approved($t, 'manual_journal', $opening($this->a['1000'], '330000'));
        $this->approved($t, 'manual_journal', $opening($this->a['1100'], '100000'));
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->approved($t, 'manual_journal', $opening($this->a['1000'], '5')));
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->approved($t, 'receipt', $this->receipt($m, '10', ['received_on' => '2026-05-01'])));
        $valuation = ['account_id' => $this->a['1200'], 'valuation_date' => '2026-06-20', 'capital' => '1,700,000', 'earnings' => '39,007.27', 'closing_value' => '1,739,007.27', 'source_quality' => 'official', 'evidence_id' => $this->evidence()];
        $this->approved($t, 'valuation', ['valuation_date' => '2026-05-20', 'closing_value' => '1705000', 'earnings' => '5000'] + $valuation);
        $this->approved($t, 'valuation', $valuation);
        $this->assertAppError('VALIDATION_ERROR', fn () => save_record($t, 'valuation', null, ['closing_value' => '1'] + $valuation));
        $before = consolidated_position($c, '2026-06-30');
        $this->assertSame('2169007.27', $before['identified_total']);
        $this->approved($t, 'transfer', ['sent_on' => '2026-06-10', 'from_account_id' => $this->a['1000'], 'to_account_id' => $this->a['1100'], 'amount' => '50000', 'evidence_id' => $this->evidence()]);
        $after = consolidated_position($c, '2026-06-30');
        $this->assertSame([$before['identified_total'], '0.00'], [$after['identified_total'], $this->balance($this->a['4000'])]);
        $this->assertSame(['1739007.27', '430000.00'], [$after['verified_total'], $after['unverified_total']]);
        $trust = array_values(array_filter($after['accounts'], fn ($a) => $a['kind'] === 'unit_trust'))[0];
        $this->assertSame(['1700000.00', '39007.27', '1739007.27'], [$trust['capital'], $trust['earnings'], $trust['balance']]);

        // The bank statement agrees except for a charge that nobody recorded.
        $statement = $this->approved($t, 'statement', ['account_id' => $this->a['1100'], 'statement_from' => '2026-06-01', 'statement_to' => '2026-06-30', 'opening_value' => '100000', 'closing_value' => '149000', 'source_quality' => 'official', 'evidence_id' => $this->evidence(),
            'lines' => ['lines' => [['line_date' => '2026-06-11', 'description' => 'Deposit', 'money_in' => '50000'], ['line_date' => '2026-06-30', 'description' => 'Charge', 'money_out' => '1000']]]]);
        $rec = save_record($t, 'reconciliation', null, ['statement_id' => $statement]);
        $this->assertSame(1, change_reconciliation($t, $rec, 'auto', []));
        $state = reconciliation_state(load_record(null, 'reconciliation', $rec));
        $this->assertSame(['0.00', '-1000.00', 1], [$state['difference'], $state['not_in_ledger'], $state['unexplained']]);
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->act($t, 'reconciliation', $rec, 'submit'));
        $this->approved($t, 'expense', ['paid_on' => '2026-06-30', 'category' => 'bank_charges', 'description' => 'Charge', 'amount' => '1000', 'account_id' => $this->a['1100'], 'evidence_id' => $this->evidence()]);
        change_reconciliation($t, $rec, 'auto', []);
        $this->act($t, 'reconciliation', $rec, 'submit');
        $this->act($c, 'reconciliation', $rec, 'approve');
        $position = consolidated_position($c, '2026-06-30');
        $this->assertSame('1888007.27', $position['verified_total']);
        // A reconciled period is closed.
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->approved($t, 'receipt', $this->receipt($m, '10', ['received_on' => '2026-06-15', 'account_id' => $this->a['1100']])));
        $this->assertSame([], ledger_verify());
        $table = build_report($c, 'treasury', ['from' => '2026-06-01', 'to' => '2026-06-30'])['sections'][0];
        $this->assertSame('429000.00', $table['totals'][6]);
    }

    public function testTheReferenceFigures(): void
    {
        $this->a = $this->accounts();
        $t = $this->officers()['t'];
        $this->approved($t, 'valuation', ['account_id' => $this->a['1200'], 'valuation_date' => '2026-06-20', 'capital' => '1700000', 'earnings' => '39007.27', 'closing_value' => '1739007.27', 'source_quality' => 'official', 'evidence_id' => $this->evidence()]);
        $this->approved($t, 'manual_journal', ['entry_kind' => 'opening', 'business_date' => '2026-06-27', 'description' => 'Reported by the bank mandate holder', 'evidence_id' => $this->evidence(), 'lines' => ['lines' => [['account_id' => $this->a['1100'], 'debit' => '330000'], ['account_id' => $this->a['3000'], 'credit' => '330000']]]]);
        $p = consolidated_position($t, '2026-06-30');
        $this->assertSame(['2069007.27', '1739007.27', '330000.00'], [$p['identified_total'], $p['verified_total'], $p['unverified_total']]);
        $this->assertStringContainsString('Centenary Bank', implode(' ', build_report($t, 'position', ['to' => '2026-06-30'])['notes']));
    }

    public function testSpendingCannotBeApprovedByItsAuthor(): void
    {
        $this->a = $this->accounts();
        $both = $this->person('both', ['treasurer', 'chairman']);
        $id = save_record($both, 'expense', null, ['paid_on' => '2026-06-27', 'category' => 'other', 'description' => 'Test', 'amount' => '5', 'account_id' => $this->a['1000'], 'evidence_id' => $this->evidence()]);
        $this->act($both, 'expense', $id, 'submit');
        $this->assertAppError('SELF_APPROVAL', fn () => $this->act($both, 'expense', $id, 'approve'));
        $this->assertSame(0, (int) scalar('SELECT COUNT(*) FROM journal_entries'));
        $admin = $this->person('admin', ['system_admin']);
        $this->assertAppError('FORBIDDEN', fn () => consolidated_position($admin, today()));
    }
}
