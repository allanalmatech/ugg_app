<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Every test starts from an empty system with the standard roles. All people are fictional. */
abstract class DatabaseTestCase extends TestCase
{
    protected const PASSWORD = 'copper lantern orbit 42';

    protected function setUp(): void
    {
        db()->exec('SET foreign_key_checks = 0');
        foreach (['user_roles', 'api_tokens', 'login_attempts', 'audit_events', 'audit_chain_head', 'group_settings', 'role_permissions', 'roles', 'permissions', 'users'] as $table) {
            db()->exec("TRUNCATE TABLE $table");
        }
        db()->exec('SET foreign_key_checks = 1');
        foreach (split_sql(file_get_contents(MIGRATIONS_DIR . '/0002_reference_data.sql')) as $statement) {
            db()->exec($statement);
        }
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
}
