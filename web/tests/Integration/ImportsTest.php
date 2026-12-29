<?php
declare(strict_types=1);

final class ImportsTest extends DatabaseTestCase
{
    private function batch(array $actor, string $kind): string
    {
        return save_record($actor, 'import_batch', null, ['title' => "Old $kind", 'import_type' => $kind, 'source_document_id' => $this->evidence(null, 'officers')]);
    }

    private function states(): array
    {
        return array_column(rows('SELECT source_row, row_state FROM import_rows ORDER BY source_row'), 'row_state', 'source_row');
    }

    public function testRowsAreCheckedByAPersonBeforeAnythingIsSaved(): void
    {
        ['t' => $t, 'c' => $c] = $this->officers();
        $this->accounts();
        $this->members(2);
        $batch = $this->batch($t, 'receipts');
        $before = [(int) scalar('SELECT COUNT(*) FROM receipts'), count($this->actions())];
        $csv = "date,member,amount,method,account,reference,notes,page,estimated\n27/03/2025,Fictional Person 01,\"20,000\",cash,1000,,Sheet,4,\n27/03/2025,Fictional Person 02,20000,cash,1000,,,4,yes\n27/03/2025,Nobody Known,20000,cash,1000,,,4,\n";
        $this->assertSame(3, import_rows_from_csv($t, $batch, $csv));
        $this->assertSame([2 => 'needs_review', 3 => 'needs_review', 4 => 'needs_review'], $this->states(), 'Nothing is trusted by itself.');
        $this->assertSame($before[0], (int) scalar('SELECT COUNT(*) FROM receipts'), 'The trial run left nothing behind.');
        $this->assertSame([], review_import_row($t, $batch, 2, 'verified', []));
        $this->assertNotSame([], review_import_row($t, $batch, 3, 'verified', []), 'An estimate cannot be verified.');
        $this->assertNotSame([], review_import_row($t, $batch, 4, 'verified', []));
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->act($t, 'import_batch', $batch, 'submit'));
        review_import_row($t, $batch, 3, 'verified', ['estimated' => '', 'amount' => '15000']);
        review_import_row($t, $batch, 4, 'excluded', []);
        $this->act($t, 'import_batch', $batch, 'submit');
        $this->assertAppError('FORBIDDEN', fn () => $this->act($t, 'import_batch', $batch, 'approve'));
        $this->act($c, 'import_batch', $batch, 'approve');
        $this->assertSame(['20000.00', '15000.00'], q("SELECT amount FROM receipts WHERE status = 'approved' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
        $this->assertStringContainsString('20000', scalar('SELECT raw_data FROM import_rows WHERE source_row = 3'), 'The original text is kept.');
        $this->assertSame([], ledger_verify());
        $this->assertTrue(audit_verify()['ok']);
    }

    public function testMembersAndMeetings(): void
    {
        ['s' => $s, 'c' => $c] = $this->officers();
        $finish = function (string $batch, array $rows) use ($s, $c) {
            foreach ($rows as $n) {
                $this->assertSame([], review_import_row($s, $batch, $n, 'verified', []));
            }
            $this->act($s, 'import_batch', $batch, 'submit');
            $this->act($c, 'import_batch', $batch, 'approve');
        };
        $people = $this->batch($s, 'members');
        import_rows_from_csv($s, $people, "name,phone,email,admitted,shares,reason\nFictional Ann,,,2025-01-27,1,Sheet 1\nFictional Ben,,,2025-01-27,2,Sheet 1\n");
        $finish($people, [2, 3]);
        $this->assertSame(3, array_sum(array_column(members_on('2025-02-01', 'active'), 'shares')));
        $meetings = $this->batch($s, 'meetings');
        import_rows_from_csv($s, $meetings, "date,present,absent\n27/02/2025,Fictional Ann,Fictional Ben\n");
        $finish($meetings, [2]);
        $this->assertSame(['held', 'approved'], array_values(row('SELECT state, status FROM meetings')));
        $this->assertAppError('FORBIDDEN', fn () => import_rows_from_csv($s, $this->batch($s, 'receipts'), "date,member\n1,2\n"));
        $this->assertAppError('VALIDATION_ERROR', fn () => import_rows_from_csv($s, $this->batch($s, 'members'), "name,salary\nX,1\n"));
    }
}
