<?php
declare(strict_types=1);

final class GovernanceTest extends DatabaseTestCase
{
    private function policy(string $label, string $from, string $ordinary, string $nonreceiver): string
    {
        return $this->approved($this->officers()['s'], 'policy', ['version_label' => $label, 'effective_from' => $from, 'ordinary_amount' => $ordinary, 'receiver_amount' => '30,000', 'nonreceiver_amount' => $nonreceiver, 'membership_fee' => '10000', 'late_fine' => '2000', 'basis' => 'Test minutes']);
    }

    public function testPoliciesApplyFromTheirOwnDate(): void
    {
        $this->policy('Second', '2026-09-01', '60000', '20000');
        $this->policy('First', '2026-03-01', '50000', '10000');
        $this->assertNull(policy_on('2026-02-28'));
        $this->assertSame('50000.00', policy_on('2026-08-31')['ordinary_amount']);
        $this->assertSame('60000.00', policy_on('2026-09-01')['ordinary_amount']);
        // A meeting in August still gets August's rates after the change.
        $members = $this->members(3);
        $meeting = $this->meeting('2026-08-27');
        $draft = meeting_assessment_lines((int) load_record(null, 'meeting', $meeting)['id']);
        $this->assertSame(['10000.00', '10000.00', '10000.00'], array_column($draft['lines']['lines'], 'unit_amount'));
        $this->assertCount(3, $members);
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->policy('Clash', '2026-09-01', '1', '1'));
    }

    public function testMembershipNeedsApprovalAndKeepsHistory(): void
    {
        ['s' => $s, 'c' => $c] = $this->officers();
        $id = save_record($s, 'member', null, ['full_name' => 'Fictional Newcomer']);
        $number = (int) load_record(null, 'member', $id)['id'];
        $change = save_record($s, 'membership_change', null, ['member_id' => $id, 'change_type' => 'admit', 'effective_date' => '2026-03-01', 'shares' => 1, 'reason' => 'Resolution 4']);
        $this->act($s, 'membership_change', $change, 'submit');
        $this->assertSame('prospective', member_on($number, '2026-04-01')['member_status']);
        $this->assertAppError('FORBIDDEN', fn () => $this->act($s, 'membership_change', $change, 'approve'));
        $this->act($c, 'membership_change', $change, 'approve');
        $this->approved($s, 'membership_change', ['member_id' => $id, 'change_type' => 'shares', 'effective_date' => '2026-06-01', 'shares' => 3, 'reason' => 'Bought two']);
        $this->approved($s, 'membership_change', ['member_id' => $id, 'change_type' => 'leave', 'effective_date' => '2026-10-01', 'reason' => 'Moved away']);
        $on = fn ($d) => [member_on($number, $d)['member_status'], (int) member_on($number, $d)['shares']];
        $this->assertSame(['prospective', 0], $on('2026-02-28'));
        $this->assertSame(['active', 1], $on('2026-05-31'));
        $this->assertSame(['active', 3], $on('2026-06-01'));
        $this->assertSame(['former', 0], $on('2026-10-01'));
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->approved($s, 'membership_change', ['member_id' => $id, 'change_type' => 'shares', 'effective_date' => '2026-07-01', 'shares' => 2, 'reason' => 'Backdated']));
    }

    public function testNobodyDecidesOnTheirOwnWork(): void
    {
        $both = $this->person('both', ['secretary', 'chairman']);
        ['s' => $s, 'c' => $c] = $this->officers();
        $meeting = $this->meeting('2026-05-27');
        $minutes = save_record($both, 'minutes', null, ['meeting_id' => $meeting, 'title' => 'Minutes', 'discussion' => 'Text']);
        // Someone else edits and submits it afterwards; the first author still took part.
        save_record($s, 'minutes', $minutes, ['discussion' => 'Better text', 'row_version' => 1]);
        $this->act($s, 'minutes', $minutes, 'submit');
        $this->assertAppError('SELF_APPROVAL', fn () => $this->act($both, 'minutes', $minutes, 'approve'));
        $this->assertNotContains($minutes, array_column(review_queue($both), 'id'));
        $this->assertContains($minutes, array_column(review_queue($c), 'id'));
        $this->assertAppError('VALIDATION_ERROR', fn () => $this->act($c, 'minutes', $minutes, 'reject'));
        $this->act($c, 'minutes', $minutes, 'reject', 'Add the venue.');
        $this->assertSame('rejected', load_record(null, 'minutes', $minutes)['status']);
        save_record($s, 'minutes', $minutes, ['discussion' => 'Best text', 'row_version' => load_record(null, 'minutes', $minutes)['row_version']]);
        $this->act($s, 'minutes', $minutes, 'submit');
        $this->act($c, 'minutes', $minutes, 'approve');
        $this->assertSame(['submitted', 'rejected', 'submitted', 'approved'], array_column(record_history('minutes', load_record(null, 'minutes', $minutes)), 'decision'));
        $this->assertAppError('CONFLICT', fn () => save_record($s, 'minutes', $minutes, ['discussion' => 'Quiet change', 'row_version' => load_record(null, 'minutes', $minutes)['row_version']]));
        // Even a direct write cannot approve one's own record.
        $this->expectException(PDOException::class);
        q('UPDATE minutes SET approved_by = submitted_by WHERE public_id = ?', [$minutes]);
    }

    public function testMembersReadOnlyPublishedApprovedMinutes(): void
    {
        ['s' => $s, 'c' => $c] = $this->officers();
        $member = $this->person('plain', ['member']);
        $meeting = $this->meeting('2026-05-27');
        $first = $this->approved($s, 'minutes', ['meeting_id' => $meeting, 'title' => 'Minutes', 'discussion' => 'First']);
        $this->assertAppError('NOT_FOUND', fn () => load_record($member, 'minutes', $first));
        $this->act($c, 'minutes', $first, 'publish');
        $this->assertSame('First', present_record($member, 'minutes', load_record($member, 'minutes', $first))['discussion']);
        $second = $this->approved($s, 'minutes', ['meeting_id' => $meeting, 'title' => 'Minutes', 'discussion' => 'Corrected']);
        $this->assertSame(['superseded', 2], [load_record(null, 'minutes', $first)['status'], load_record(null, 'minutes', $second)['revision']]);
        $this->assertSame([], list_records($member, 'minutes')['items']);
        foreach (['receipt', 'membership_change', 'policy', 'expense', 'account'] as $type) {
            try {
                $this->assertSame([], list_records($member, $type)['items'], $type);
            } catch (AppError $e) {
                $this->assertSame('FORBIDDEN', $e->errorCode);
            }
        }
        // Officers' notes on a meeting stay with officers.
        $view = present_record($member, 'meeting', load_record($member, 'meeting', $meeting));
        $this->assertArrayNotHasKey('notes', $view);
        $this->assertArrayNotHasKey('attendance', $view['lines'] ?? []);
    }

    public function testAttendanceMustCoverActiveMembers(): void
    {
        [$a, $b, $late] = $this->members(3);
        $short = $this->meeting('2026-05-27', [$a => 'present', $b => 'absent']);
        $error = $this->assertAppError('VALIDATION_ERROR', fn () => $this->act($this->officers()['s'], 'meeting', $short, 'submit'));
        $this->assertArrayHasKey('lines.attendance', $error->fields);
        $meeting = $this->meeting('2026-06-27', [$a => 'present', $b => 'absent', $late => 'late'], true);
        $this->policy('Rates', '2026-01-01', '50000', '10000');
        $suggested = fine_suggestions();
        $this->assertCount(1, $suggested);
        $this->assertSame(0, (int) scalar('SELECT COUNT(*) FROM fines'), 'Lateness never makes a fine by itself.');
        $this->assertTrue(meeting_checklist(load_record(null, 'meeting', $meeting))[0]['done']);
    }

    public function testStaleEditAndRetry(): void
    {
        $s = $this->officers()['s'];
        $input = ['full_name' => 'Fictional Repeat', 'idempotency_key' => 'phone-draft-1'];
        $id = save_record($s, 'member', null, $input);
        $this->assertSame($id, save_record($s, 'member', null, $input));
        $this->assertSame(1, (int) scalar('SELECT COUNT(*) FROM members'));
        $this->assertAppError('CONFLICT', fn () => save_record($s, 'member', null, ['full_name' => 'Other'] + $input));
        save_record($s, 'member', $id, ['phone' => '0700 000000', 'row_version' => 1]);
        $this->assertAppError('CONFLICT', fn () => save_record($s, 'member', $id, ['phone' => '0711 111111', 'row_version' => 1]));
        $this->assertSame(['Fictional Repeat', '0700 000000'], [load_record(null, 'member', $id)['full_name'], load_record(null, 'member', $id)['phone']]);
        $this->assertTrue(audit_verify()['ok']);
    }

    public function testLinkedMemberSeesOnlyTheirOwnRecord(): void
    {
        [$a, $b] = $this->members(2);
        $admin = $this->person('admin', ['system_admin']);
        $user = $this->person('plain', ['member']);
        $form = ['name' => 'Plain', 'login_identifier' => 'plain', 'status' => 'active', 'roles' => ['member'], 'row_version' => $user['row_version'], 'member' => $a];
        update_user($admin, $user['public_id'], $form);
        $user = $this->reload($user['public_id']);
        $this->assertSame($a, load_record($user, 'member', $a)['public_id']);
        $this->assertAppError('NOT_FOUND', fn () => load_record($user, 'member', $b));
        $this->assertAppError('NOT_FOUND', fn () => member_statement($user, $b));
        $this->assertSame('0.00', member_statement($user, $a)['totals']['outstanding']);
        $this->assertArrayHasKey('own', dashboard_summary($user));
        $this->assertAppError('FORBIDDEN', fn () => update_user($admin, $admin['public_id'], ['name' => 'Admin', 'login_identifier' => 'admin', 'row_version' => $admin['row_version'], 'member' => $b]));
        $other = $this->person('other', ['member']);
        $this->assertArrayHasKey('member', $this->assertAppError('VALIDATION_ERROR', fn () => update_user($admin, $other['public_id'], ['login_identifier' => 'other', 'row_version' => $other['row_version']] + $form))->fields);
    }
}
