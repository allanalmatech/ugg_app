<?php
declare(strict_types=1);

final class AccountsTest extends DatabaseTestCase
{
    private function form(array $actor, string $publicId, array $changes = []): array
    {
        $u = find_user($actor, $publicId);
        return $changes + ['name' => $u['name'], 'login_identifier' => $u['login_identifier'], 'status' => $u['status'], 'row_version' => $u['row_version'],
            'roles' => array_keys($u['role_grants']), 'expires' => array_map('expiry_day', $u['role_grants'])];
    }

    public function testEveryRoleGetsExactlyItsPermissions(): void
    {
        $expected = [
            'system_admin' => ['audit.view', 'dashboard.view', 'health.view', 'roles.manage', 'roles.view', 'settings.manage', 'settings.view', 'users.manage', 'users.view'],
            'chairman' => ['audit.view', 'dashboard.view', 'documents.upload', 'documents.view', 'finance.approve', 'finance.view', 'governance.approve', 'governance.publish', 'governance.view', 'imports.approve', 'imports.view', 'members.view', 'own.view', 'roles.view', 'settings.view', 'users.view'],
            'treasurer' => ['dashboard.view', 'documents.upload', 'documents.view', 'finance.prepare', 'finance.view', 'governance.view', 'imports.prepare', 'imports.view', 'members.view', 'own.view', 'settings.view'],
            'secretary' => ['dashboard.view', 'documents.review', 'documents.upload', 'documents.view', 'governance.prepare', 'governance.view', 'imports.prepare', 'imports.view', 'members.prepare', 'members.view', 'own.view', 'settings.view'],
            'member' => ['dashboard.view', 'own.view'],
            'auditor' => ['audit.view', 'dashboard.view', 'documents.view', 'finance.view', 'governance.view', 'imports.view', 'members.view', 'roles.view', 'settings.view', 'users.view'],
        ];
        foreach ($expected as $role => $permissions) {
            $this->assertSame($permissions, $this->person($role, [$role])['permissions'], $role);
        }
    }

    public function testEveryFunctionRefusesAMember(): void
    {
        $member = $this->person('member', ['member']);
        $id = $member['public_id'];
        foreach ([
            fn () => list_users($member, '', '', 1), fn () => find_user($member, $id), fn () => create_user($member, []), fn () => update_user($member, $id, []),
            fn () => admin_reset_password($member, $id), fn () => role_matrix($member), fn () => update_role_permissions($member, 'member', []),
            fn () => update_group_settings($member, []), fn () => audit_list($member, [], 1), fn () => health_checks($member),
        ] as $call) {
            $this->assertAppError('FORBIDDEN', $call);
        }
        $this->assertSame(['as_of', 'group_name', 'next_usual_sitting', 'unread_notices'], array_keys(dashboard_summary($member)));
    }

    public function testRolesOverlapAndExpire(): void
    {
        $both = $this->person('both', ['treasurer', 'member']);
        $this->assertSame(['treasurer', 'member'], array_column($both['roles'], 'code'));
        $auditor = $this->person('auditor', ['auditor'], utc_now(3600));
        $this->assertTrue(can($auditor, 'audit.view'));
        q('UPDATE user_roles SET expires_at = ? WHERE user_id = ?', [utc_now(-1), $auditor['id']]);
        $this->assertSame([], $this->reload($auditor['public_id'])['permissions']);
    }

    public function testCreateAccount(): void
    {
        $admin = $this->person('admin', ['system_admin']);
        $input = ['name' => 'Fictional Auditor', 'login_identifier' => ' Audit.One ', 'roles' => ['auditor']];
        $this->assertArrayHasKey('roles', $this->assertAppError('VALIDATION_ERROR', fn () => create_user($admin, $input))->fields);
        [$id] = create_user($admin, $input + ['expires' => ['auditor' => '2027-06-30']]);
        $user = find_user($admin, $id);
        $this->assertSame('audit.one', $user['login_identifier']);
        $this->assertSame(1, $user['must_change_password']);
        // The end of 30 June in Kampala is 21:00 UTC.
        $this->assertSame('2027-06-30 21:00:00', $user['role_grants']['auditor']);
        $this->assertSame('2027-06-30', expiry_day($user['role_grants']['auditor']));
        $error = $this->assertAppError('VALIDATION_ERROR', fn () => create_user($admin, ['roles' => ['member'], 'login_identifier' => 'AUDIT.ONE', 'name' => 'Other']));
        $this->assertArrayHasKey('login_identifier', $error->fields);
        foreach ([['roles' => []], ['roles' => ['owner']], ['roles' => ['system_admin'], 'expires' => ['system_admin' => '2027-01-01']], ['roles' => 'member'], ['login_identifier' => 'a b'], ['name' => '']] as $bad) {
            $this->assertAppError('VALIDATION_ERROR', fn () => create_user($admin, $bad + ['name' => 'X', 'login_identifier' => 'xyz', 'roles' => ['member']]));
        }
    }

    public function testNobodyChangesTheirOwnAccess(): void
    {
        $admin = $this->person('admin', ['system_admin']);
        $this->assertAppError('FORBIDDEN', fn () => update_user($admin, $admin['public_id'], $this->form($admin, $admin['public_id'], ['roles' => ['system_admin', 'treasurer']])));
        $this->assertAppError('FORBIDDEN', fn () => admin_reset_password($admin, $admin['public_id']));
        $form = $this->form($admin, $admin['public_id'], ['name' => 'New Name']);
        unset($form['roles'], $form['status']);
        update_user($admin, $admin['public_id'], $form);
        $after = $this->reload($admin['public_id']);
        $this->assertSame('New Name', $after['name']);
        $this->assertSame(['system_admin'], array_column($after['roles'], 'code'));
    }

    public function testLastAdministratorStays(): void
    {
        $admin = $this->person('admin', ['system_admin']);
        $other = $this->person('other', ['system_admin']);
        update_user($admin, $other['public_id'], $this->form($admin, $other['public_id'], ['roles' => ['member']]));
        // A stale actor still holding the permission cannot remove the only one left.
        $this->assertAppError('VALIDATION_ERROR', fn () => update_user($other, $admin['public_id'], $this->form($admin, $admin['public_id'], ['status' => 'disabled'])));
        $this->assertNotNull($this->reload($admin['public_id']));
    }

    public function testStaleEditIsRefused(): void
    {
        $admin = $this->person('admin', ['system_admin']);
        $user = $this->person('user', ['member']);
        $form = $this->form($admin, $user['public_id'], ['name' => 'First']);
        update_user($admin, $user['public_id'], $form);
        $this->assertAppError('CONFLICT', fn () => update_user($admin, $user['public_id'], ['name' => 'Second'] + $form));
        $this->assertSame('First', $this->reload($user['public_id'])['name']);
    }

    public function testDisablingEndsAccess(): void
    {
        $admin = $this->person('admin', ['system_admin']);
        $user = $this->person('user', ['member']);
        issue_tokens($user['id'], uuid(), 'Phone');
        update_user($admin, $user['public_id'], $this->form($admin, $user['public_id'], ['status' => 'disabled']));
        $this->assertNull($this->reload($user['public_id']));
        $this->assertSame(0, (int) scalar('SELECT COUNT(*) FROM api_tokens WHERE revoked_at IS NULL'));
        $this->assertAppError('INVALID_LOGIN', fn () => authenticate('user', self::PASSWORD, 'web'));
        $this->assertAppError('CONFLICT', fn () => admin_reset_password($admin, $user['public_id']));
    }

    public function testRolePermissionGuards(): void
    {
        $admin = $this->person('admin', ['system_admin', 'member']);
        $version = fn (string $role) => (int) scalar('SELECT row_version FROM roles WHERE code = ?', [$role]);
        $this->assertAppError('FORBIDDEN', fn () => update_role_permissions($admin, 'system_admin', ['row_version' => 1, 'permissions' => []]));
        $this->assertAppError('FORBIDDEN', fn () => update_role_permissions($admin, 'member', ['row_version' => 1, 'permissions' => ['dashboard.view', 'audit.view']]));
        $this->assertAppError('VALIDATION_ERROR', fn () => update_role_permissions($admin, 'secretary', ['row_version' => 1, 'permissions' => ['money.send']]));
        $secretary = $this->person('sec', ['secretary']);
        update_role_permissions($admin, 'secretary', ['row_version' => $version('secretary'), 'permissions' => ['dashboard.view', 'users.view']]);
        $this->assertSame(['dashboard.view', 'users.view'], $this->reload($secretary['public_id'])['permissions']);
        $this->assertAppError('CONFLICT', fn () => update_role_permissions($admin, 'secretary', ['row_version' => 1, 'permissions' => []]));
    }

    public function testGroupSettings(): void
    {
        $admin = $this->person('admin', ['system_admin']);
        $input = ['group_name' => 'Test Group', 'timezone' => 'Africa/Kampala', 'currency' => 'ugx', 'meeting_day' => '1', 'meeting_time' => '17:30', 'default_venue' => 'Hall', 'row_version' => '1'];
        update_group_settings($admin, $input);
        $this->assertSame('17:30:00', group_settings()['meeting_time']);
        $this->assertAppError('CONFLICT', fn () => update_group_settings($admin, $input));
        $bad = $this->assertAppError('VALIDATION_ERROR', fn () => update_group_settings($admin, ['row_version' => 2, 'meeting_day' => 31, 'meeting_time' => '25:00', 'timezone' => 'Mars/One', 'currency' => 'U1X', 'group_name' => '']));
        $this->assertSame(['group_name', 'timezone', 'currency', 'meeting_day', 'meeting_time'], array_values(array_intersect(['group_name', 'timezone', 'currency', 'meeting_day', 'meeting_time'], array_keys($bad->fields))));
        // Saving with no change leaves no audit entry.
        update_group_settings($admin, ['row_version' => 2] + $input);
        $this->assertCount(1, array_keys($this->actions(), 'settings.updated', true));
    }

    public function testFailureHalfwaySavesNothing(): void
    {
        $before = $this->actions();
        try {
            transaction(function () {
                insert_user('Half Saved', 'half', ['member' => null], null);
                throw new RuntimeException('stop');
            });
        } catch (RuntimeException) {
        }
        $this->assertFalse(scalar("SELECT 1 FROM users WHERE login_identifier = 'half'"));
        $this->assertSame($before, $this->actions());
        $this->assertTrue(audit_verify()['ok']);
    }
}
