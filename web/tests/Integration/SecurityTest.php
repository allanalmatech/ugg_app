<?php
declare(strict_types=1);

final class SecurityTest extends DatabaseTestCase
{
    public function testSignInAndPlainTextIsNeverStored(): void
    {
        $user = $this->person('amina', ['member']);
        $this->assertSame($user['id'], authenticate('  AMINA ', self::PASSWORD, 'web'));
        $this->assertStringStartsWith('$argon2id$', scalar('SELECT password_hash FROM users WHERE id = ?', [$user['id']]));
        $this->assertAppError('INVALID_LOGIN', fn () => authenticate('nobody', self::PASSWORD, 'web'));
        $this->assertAppError('INVALID_LOGIN', fn () => authenticate(['x'], ['y'], 'web'));
        $this->assertStringNotContainsString('nobody', implode(q('SELECT details FROM audit_events')->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function testTooManyFailuresBlockEvenTheRightPassword(): void
    {
        $this->person('amina', ['member']);
        for ($i = 0; $i < LOGIN_MAX_PER_USER_AND_IP; $i++) {
            $this->assertAppError('INVALID_LOGIN', fn () => authenticate('amina', 'wrong', 'web'));
        }
        $this->assertAppError('RATE_LIMITED', fn () => authenticate('amina', self::PASSWORD, 'web'));
        $this->assertAppError('RATE_LIMITED', fn () => authenticate('amina', self::PASSWORD, 'web'));
        $this->assertCount(1, array_keys($this->actions(), 'auth.login_blocked', true));
        q('UPDATE login_attempts SET attempted_at = attempted_at - INTERVAL 16 MINUTE');
        $this->assertGreaterThan(0, authenticate('amina', self::PASSWORD, 'web'));
    }

    public function testTemporaryPasswordExpires(): void
    {
        $admin = $this->person('admin', ['system_admin']);
        $user = $this->person('amina', ['member']);
        $password = admin_reset_password($admin, $user['public_id']);
        $this->assertSame($user['id'], authenticate('amina', $password, 'web'));
        $this->assertAppError('INVALID_LOGIN', fn () => authenticate('amina', self::PASSWORD, 'web'));
        q('UPDATE users SET temp_password_expires_at = ? WHERE id = ?', [utc_now(-1), $user['id']]);
        $this->assertAppError('TEMP_PASSWORD_EXPIRED', fn () => authenticate('amina', $password, 'web'));
    }

    public function testChangingOwnPassword(): void
    {
        $user = $this->person('amina', ['member']);
        issue_tokens($user['id'], uuid(), 'Phone');
        $new = 'violet harbour 1987 kite';
        $this->assertArrayHasKey('current_password', $this->assertAppError('VALIDATION_ERROR', fn () => change_own_password($user, 'wrong', $new, $new))->fields);
        $this->assertArrayHasKey('confirm_password', $this->assertAppError('VALIDATION_ERROR', fn () => change_own_password($user, self::PASSWORD, $new, 'other'))->fields);
        $this->assertArrayHasKey('new_password', $this->assertAppError('VALIDATION_ERROR', fn () => change_own_password($user, self::PASSWORD, self::PASSWORD, self::PASSWORD))->fields);
        change_own_password($user, self::PASSWORD, $new, $new);
        $this->assertSame($user['auth_version'] + 1, $this->reload($user['public_id'])['auth_version']);
        $this->assertSame(0, (int) scalar('SELECT COUNT(*) FROM api_tokens WHERE revoked_at IS NULL'));
        $this->assertSame($user['id'], authenticate('amina', $new, 'web'));
    }

    public function testTokenRotationAndReuse(): void
    {
        $user = $this->person('amina', ['member']);
        $first = issue_tokens($user['id'], uuid(), 'Phone');
        $tablet = issue_tokens($user['id'], uuid(), 'Tablet');
        $this->assertFalse(scalar('SELECT 1 FROM api_tokens WHERE token_hash IN (?, ?)', [$first['access_token'], $first['refresh_token']]));
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $first['access_token'];
        $this->assertSame($user['id'], token_actor()[0]['id']);
        $second = refresh_tokens($first['refresh_token']);
        $this->assertAppError('UNAUTHENTICATED', fn () => token_actor());
        $this->assertAppError('INVALID_TOKEN', fn () => refresh_tokens($second['access_token']));
        // Reusing the old one signs out that device, and only that device.
        $this->assertAppError('INVALID_TOKEN', fn () => refresh_tokens($first['refresh_token']));
        $this->assertContains('auth.token_reuse', $this->actions());
        $this->assertAppError('INVALID_TOKEN', fn () => refresh_tokens($second['refresh_token']));
        $this->assertNotEmpty(refresh_tokens($tablet['refresh_token']));
        $third = issue_tokens($user['id'], uuid(), 'Old');
        q('UPDATE api_tokens SET expires_at = ?', [utc_now(-1)]);
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $third['access_token'];
        $this->assertAppError('UNAUTHENTICATED', fn () => token_actor());
        $this->assertAppError('INVALID_TOKEN', fn () => refresh_tokens($third['refresh_token']));
        unset($_SERVER['HTTP_AUTHORIZATION']);
    }

    public function testAuditHistoryCannotBeChangedAndTamperingShows(): void
    {
        $this->person('amina', ['member']);
        $this->person('brian', ['member']);
        audit('settings.updated', 'settings', 1, ['name' => 'Kyeyune é "x"']);
        $this->assertSame(['ok' => true, 'checked' => 3, 'problem' => null], audit_verify());
        foreach (["UPDATE audit_events SET details = '{}' WHERE id = 1", 'DELETE FROM audit_events WHERE id = 1'] as $sql) {
            try {
                db()->exec($sql);
                $this->fail('The database allowed: ' . $sql);
            } catch (PDOException $e) {
                $this->assertSame('45000', $e->getCode());
            }
        }
        // Someone with full database rights can remove the triggers. The check still notices.
        $triggers = array_filter(split_sql(file_get_contents(MIGRATIONS_DIR . '/0001_foundation.sql')), fn ($s) => str_starts_with($s, 'CREATE TRIGGER'));
        db()->exec('DROP TRIGGER audit_events_no_update');
        db()->exec('DROP TRIGGER audit_events_no_delete');
        try {
            $original = scalar('SELECT details FROM audit_events WHERE id = 2');
            q("UPDATE audit_events SET details = '{}' WHERE id = 2");
            $this->assertSame('Event 2 was altered.', audit_verify()['problem']);
            q('UPDATE audit_events SET details = ? WHERE id = 2', [$original]);
            $this->assertTrue(audit_verify()['ok']);
            q('DELETE FROM audit_events WHERE id = 3');
            $this->assertSame('The newest events are missing.', audit_verify()['problem']);
            q('DELETE FROM audit_events WHERE id = 1');
            $this->assertSame('Event 1 is missing.', audit_verify()['problem']);
        } finally {
            foreach ($triggers as $sql) {
                db()->exec($sql);
            }
        }
    }

    public function testMigrationsRunOnceAndNoticeEdits(): void
    {
        $this->assertSame([], run_migrations(db()));
        $this->assertSame([], pending_migrations(db()));
        $checksum = scalar("SELECT checksum FROM schema_migrations WHERE version = '0001_foundation'");
        foreach ([["checksum = REPEAT('0', 64)", 'was edited'], ["status = 'running'", 'stopped part-way']] as [$change, $message]) {
            db()->exec("UPDATE schema_migrations SET $change WHERE version = '0001_foundation'");
            try {
                run_migrations(db());
                $this->fail('The migration was accepted.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            } finally {
                q("UPDATE schema_migrations SET checksum = ?, status = 'applied' WHERE version = '0001_foundation'", [$checksum]);
            }
        }
    }
}
