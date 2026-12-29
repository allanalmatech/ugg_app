<?php
declare(strict_types=1);

final class ReportsTest extends DatabaseTestCase
{
    /** A month of fictional records. */
    private function month(): array
    {
        $a = $this->accounts();
        ['t' => $t, 's' => $s] = $this->officers();
        $members = $this->members(12);
        $meeting = $this->meeting('2026-06-27', array_fill_keys($members, 'present'), true);
        $this->approved($s, 'minutes', ['meeting_id' => $meeting, 'title' => 'Minutes', 'discussion' => 'Text']);
        $this->approved($t, 'assessment', ['title' => 'June', 'assessment_type' => 'meeting', 'meeting_id' => $meeting, 'due_date' => '2026-06-27', 'source_rule' => 'Test', 'lines' => ['lines' => array_map(fn ($m) => ['member_id' => $m, 'category' => 'treasury_nonreceiving', 'description' => 'June', 'quantity' => 1, 'unit_amount' => '20000'], $members)]]);
        foreach (array_slice($members, 0, 3) as $m) {
            $this->approved($t, 'receipt', ['received_on' => '2026-06-27', 'category' => 'member_payment', 'member_id' => $m, 'amount' => '20000', 'method' => 'cash', 'account_id' => $a['1000'], 'evidence_id' => $this->evidence(), 'lines' => ['allocations' => [['obligation_id' => $this->obligationOf($m, 'treasury_nonreceiving'), 'amount' => '20000']]]]);
        }
        save_record($t, 'receipt', null, ['received_on' => '2026-06-28', 'category' => 'member_payment', 'member_id' => $members[3], 'amount' => '99999', 'method' => 'cash', 'account_id' => $a['1000']]);
        $this->approved($t, 'transfer', ['sent_on' => '2026-06-29', 'from_account_id' => $a['1000'], 'to_account_id' => $a['1100'], 'amount' => '50000', 'evidence_id' => $this->evidence()]);
        return $members;
    }

    public function testEveryReportInEveryFormat(): void
    {
        $members = $this->month();
        $c = $this->officers()['c'];
        $input = ['from' => '2026-06-01', 'to' => '2026-06-30', 'member' => $members[0]];
        foreach (array_keys(report_list()) as $key) {
            if ($key === 'acknowledgment') {
                continue;
            }
            $report = build_report($c, $key, $input);
            foreach ($report['sections'] as $section) {
                foreach ([...$section['rows'], ...($section['totals'] ? [$section['totals']] : [])] as $row) {
                    $this->assertCount(count($section['columns']), $row, "$key: {$section['heading']}");
                }
            }
            foreach (['csv' => "\xEF\xBB\xBF", 'pdf' => '%PDF', 'docx' => 'PK'] as $format => $start) {
                [$content] = export_report($c, $key, $input, $format);
                $this->assertStringStartsWith($start, $content, "$key $format");
            }
        }
        $received = build_report($c, 'receipts_expenses', $input);
        $this->assertSame('60000.00', $received['sections'][0]['totals'][1], 'Neither the draft nor the transfer is income.');
        $this->assertStringContainsString('1 financial record is not approved yet', implode(' ', $received['notes']));
        $this->assertSame('180000.00', build_report($c, 'outstanding', $input)['sections'][0]['totals'][4]);
        $this->assertSame('60000.00', consolidated_position($c, '2026-06-30')['identified_total']);
        $this->assertSame('0.00', consolidated_position($c, '2026-06-26')['identified_total'], 'The cutoff is respected.');
    }

    public function testPdfHasPagesAndTheSameFigures(): void
    {
        $this->month();
        [$pdf] = export_report($this->officers()['c'], 'receipts_expenses', ['from' => '2026-06-01', 'to' => '2026-06-30'], 'pdf');
        $path = UGG_STORAGE . '/temp/report.pdf';
        file_put_contents($path, $pdf);
        $text = (string) shell_exec('pdftotext -layout ' . escapeshellarg($path) . ' -');
        $this->assertStringContainsString('60,000', $text);
        $this->assertMatchesRegularExpression('/Page 1 of \d+/', $text);
        $this->assertStringContainsString('595', (string) shell_exec('pdfinfo ' . escapeshellarg($path) . ' | grep "Page size"'));
    }

    public function testCsvCannotRunFormulas(): void
    {
        $s = $this->officers()['s'];
        save_record($s, 'member', null, ['full_name' => '=HYPERLINK("http://x","y")']);
        [$csv] = export_report($s, 'member_register', [], 'csv');
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertDoesNotMatchRegularExpression('/(^|,|")=HYPER/m', $csv);
    }

    public function testMembersExportOnlyTheirOwnStatement(): void
    {
        [$mine, $theirs] = $this->members(2);
        $p = $this->person('plain', ['member']);
        q('UPDATE users SET member_id = (SELECT id FROM members WHERE public_id = ?) WHERE id = ?', [$mine, $p['id']]);
        $p = $this->reload($p['public_id']);
        $this->assertSame(['member_statement'], array_keys(reports_for($p)));
        // Asking for someone else's gives one's own.
        $this->assertStringContainsString('Person 01', build_report($p, 'member_statement', ['member' => $theirs])['title']);
        $this->assertAppError('FORBIDDEN', fn () => export_report($p, 'position', [], 'pdf'));
        export_report($p, 'member_statement', [], 'csv');
        $this->assertContains('report.exported', $this->actions());
    }
}
