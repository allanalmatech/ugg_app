<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Every test starts from an empty system with the standard roles. All people are fictional. */
abstract class DatabaseTestCase extends TestCase
{
    protected const PASSWORD = 'copper lantern orbit 42';

    private static array $tables;
    private static array $start;

    /** Keeps the rows the migrations created, so each test can begin from them. */
    public static function rememberStart(): void
    {
        self::$tables = array_diff(db()->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN), ['schema_migrations']);
        foreach (self::$tables as $table) {
            self::$start[$table] = rows("SELECT * FROM `$table`");
        }
    }

    protected function setUp(): void
    {
        db()->exec('SET foreign_key_checks = 0');
        foreach (self::$tables as $table) {
            if (scalar("SELECT 1 FROM `$table` LIMIT 1")) {
                db()->exec("TRUNCATE TABLE `$table`");
            }
            foreach (self::$start[$table] as $r) {
                q("INSERT INTO `$table` (`" . implode('`, `', array_keys($r)) . '`) VALUES (' . implode(', ', array_fill(0, count($r), '?')) . ')', array_values($r));
            }
        }
        db()->exec('SET foreign_key_checks = 1');
    }

    /** Creates a user whose own password is self::PASSWORD and returns them as an actor. */
    protected function person(string $login, array $roles, ?string $expires = null): array
    {
        static $hash = null;
        $hash ??= hash_password(self::PASSWORD);
        [$publicId] = insert_user('Test ' . ucfirst($login), $login, array_fill_keys($roles, $expires), null);
        q('UPDATE users SET password_hash = ?, must_change_password = 0, temp_password_expires_at = NULL WHERE public_id = ?', [$hash, $publicId]);
        return $this->reload($publicId);
    }

    protected function reload(string $publicId): ?array
    {
        return load_actor((int) scalar('SELECT id FROM users WHERE public_id = ?', [$publicId]));
    }

    protected function assertAppError(string $code, callable $work): AppError
    {
        try {
            $work();
        } catch (AppError $e) {
            $this->assertSame($code, $e->errorCode, $e->getMessage() . json_encode($e->fields));
            return $e;
        }
        $this->fail("Expected $code.");
    }

    protected function actions(): array
    {
        return q('SELECT action FROM audit_events ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }

    // ------------------------------------------------------------ building blocks for records

    protected array $officers;

    /** Chairman, treasurer, secretary and administrator, with their usual roles. */
    protected function officers(): array
    {
        return $this->officers ??= ['c' => $this->person('chair', ['chairman']), 't' => $this->person('treasurer', ['treasurer']), 's' => $this->person('secretary', ['secretary'])];
    }

    protected function act(array $actor, string $type, string $id, string $action, string $reason = ''): void
    {
        act_on_record($actor, $type, $id, $action, (int) load_record(null, $type, $id)['row_version'], $reason);
    }

    /** Creates a record, submits it, and has the chairman approve it. */
    protected function approved(array $preparer, string $type, array $input): string
    {
        $id = save_record($preparer, $type, null, $input);
        $this->act($preparer, $type, $id, 'submit');
        $this->act($this->officers()['c'], $type, $id, 'approve');
        return $id;
    }

    /** An uploaded document made of plain text. */
    protected function evidence(?array $actor = null, string $visibility = 'finance'): string
    {
        static $n = 0;
        $path = UGG_STORAGE . '/temp/evidence-' . ++$n;
        file_put_contents($path, "Fictional slip number $n " . uuid());
        return store_document($actor ?? $this->officers()['t'], null, ['title' => "Slip $n", 'category' => 'receipt', 'visibility' => $visibility], [[$path, "slip-$n.txt"]]);
    }

    /** Active fictional members with one share each. @return list<string> public ids */
    protected function members(int $count, string $from = '2025-01-01'): array
    {
        $s = $this->officers()['s'];
        $ids = [];
        for ($i = 1; $i <= $count; $i++) {
            $ids[] = $id = save_record($s, 'member', null, ['full_name' => sprintf('Fictional Person %02d', $i)]);
            $this->approved($s, 'membership_change', ['member_id' => $id, 'change_type' => 'admit', 'effective_date' => $from, 'shares' => 1, 'reason' => 'Test register']);
        }
        return $ids;
    }

    protected function meeting(string $day, array $attendance = [], bool $approve = false): string
    {
        $s = $this->officers()['s'];
        $input = ['meeting_date' => $day, 'planned_time' => '18:00', 'state' => 'held', 'lines' => ['attendance' => array_map(fn ($m, $how) => ['member_id' => $m, 'attendance_status' => $how], array_keys($attendance), $attendance)]];
        return $approve ? $this->approved($s, 'meeting', $input) : save_record($s, 'meeting', null, $input);
    }

    /** The suggested accounts, approved. @return array<string,string> code => public id */
    protected function accounts(): array
    {
        $o = $this->officers();
        add_suggested_accounts($o['t']);
        foreach (rows('SELECT code, public_id FROM accounts') as $a) {
            $this->act($o['t'], 'account', $a['public_id'], 'submit');
            $this->act($o['c'], 'account', $a['public_id'], 'approve');
            $codes[$a['code']] = $a['public_id'];
        }
        return $codes;
    }

    protected function balance(string $account): string
    {
        return ledger_balance((int) scalar('SELECT id FROM accounts WHERE public_id = ?', [$account]), '2099-12-31');
    }

    protected function obligationOf(string $member, string $category): string
    {
        return (string) scalar('SELECT o.public_id FROM obligations o JOIN members m ON m.id = o.member_id WHERE m.public_id = ? AND o.category = ? AND o.cancelled = 0', [$member, $category]);
    }
}
