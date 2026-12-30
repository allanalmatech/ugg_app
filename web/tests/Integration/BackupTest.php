<?php
declare(strict_types=1);

final class BackupTest extends DatabaseTestCase
{
    public function testBackupRestoresIntoAnEmptyPlace(): void
    {
        file_put_contents(config('BACKUP_KEY_FILE'), str_repeat('5a', 32));
        ['t' => $t, 's' => $s] = $this->officers();
        $a = $this->accounts();
        [$m] = $this->members(1);
        $this->approved($t, 'receipt', ['received_on' => '2026-06-27', 'category' => 'member_payment', 'member_id' => $m, 'amount' => '20000', 'method' => 'cash', 'account_id' => $a['1000'], 'evidence_id' => $this->evidence()]);
        $file = make_backup();
        $this->assertStringNotContainsString('Fictional', file_get_contents($file));
        $this->assertSame(hash_file('sha256', $file), row("SELECT checksum FROM backup_runs WHERE outcome = 'ok'")['checksum']);

        $target = substr(config('DB_NAME'), 0, -5) . '_copy_test';
        db()->exec("DROP DATABASE IF EXISTS $target");
        db()->exec("CREATE DATABASE $target CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
        $place = UGG_STORAGE . '/restored';
        mkdir($place);
        try {
            $restore = fn (string $from, string $database, ?string $key = null) => restore_backup($from, $database, $place, config('DB_USER'), config('DB_PASSWORD'), $key);
            foreach (['wrong key' => [$file, $target, UGG_STORAGE . '/other-key'], 'live database' => [$file, config('DB_NAME'), null], 'cut short' => [UGG_STORAGE . '/cut', $target, null]] as $what => $args) {
                file_put_contents(UGG_STORAGE . '/other-key', str_repeat('11', 32));
                file_put_contents(UGG_STORAGE . '/cut', substr(file_get_contents($file), 0, -200));
                try {
                    $restore(...$args);
                    $this->fail("$what worked");
                } catch (RuntimeException) {
                    $this->addToAssertionCount(1);
                }
            }
            $done = $restore($file, $target);
            $this->assertStringContainsString('are intact', implode(' ', $done));
            $same = "SELECT COUNT(*) FROM $target.users n JOIN users o ON o.public_id = n.public_id AND o.password_hash = n.password_hash";
            $this->assertSame((int) scalar('SELECT COUNT(*) FROM users'), (int) scalar($same));
            $this->assertSame('20000.00', scalar("SELECT SUM(debit) FROM $target.journal_lines"));
            // The protections came back too.
            $this->expectException(PDOException::class);
            db()->exec("UPDATE $target.journal_lines SET debit = 1");
        } finally {
            db()->exec("DROP DATABASE $target");
        }
    }

    public function testOldBackupsAreThinnedOut(): void
    {
        $names = [];
        for ($d = 0; $d < 500; $d++) {
            $names[] = 'ugg-' . (new DateTimeImmutable('2026-12-31'))->modify("-$d days")->format('Ymd') . '-020000.uggb';
        }
        $keep = backups_to_keep([...$names, 'notes.txt']);
        $this->assertContains('ugg-20261231-020000.uggb', $keep);
        $this->assertContains('ugg-20261225-020000.uggb', $keep);
        $this->assertContains('ugg-20260131-020000.uggb', $keep);
        $this->assertNotContains('ugg-20251130-020000.uggb', $keep);
        $this->assertLessThanOrEqual(23, count($keep));
    }
}
