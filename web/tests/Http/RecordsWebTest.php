<?php
declare(strict_types=1);

/** The record pages and the API, with one fictional month of records behind them. */
final class RecordsWebTest extends HttpTestCase
{
    /** One record of almost every kind. @return array<string,string> type => public id */
    private function records(): array
    {
        $a = $this->accounts();
        ['t' => $t, 's' => $s, 'c' => $c] = $this->officers();
        [$m, $n] = $this->members(2);
        $id = ['member' => $m, 'membership_change' => (string) scalar('SELECT public_id FROM membership_changes LIMIT 1'), 'account' => $a['1000']];
        $id['policy'] = $this->approved($s, 'policy', ['version_label' => 'Rates', 'effective_from' => '2025-01-01', 'ordinary_amount' => '50000', 'receiver_amount' => '30000', 'nonreceiver_amount' => '10000', 'membership_fee' => '10000', 'late_fine' => '2000', 'basis' => 'Test']);
        $id['meeting'] = $this->meeting('2026-06-27', [$m => 'present', $n => 'late'], true);
        $id['minutes'] = $this->approved($s, 'minutes', ['meeting_id' => $id['meeting'], 'title' => 'June minutes', 'discussion' => '<script>alert("x")</script> Discussion']);
        $id['resolution'] = $this->approved($s, 'resolution', ['meeting_id' => $id['meeting'], 'title' => 'Rates', 'approved_text' => 'Exact words', 'effective_date' => '2026-06-27', 'decision' => 'passed']);
        $id['action'] = save_record($s, 'action', null, ['description' => 'Collect slips', 'assigned_user_id' => $t['public_id'], 'due_date' => '2026-07-01']);
        $id['activity'] = save_record($s, 'activity', null, ['title' => 'Visit', 'activity_type' => 'visit', 'activity_date' => '2026-05-01', 'visibility' => 'members']);
        $id['cycle'] = $this->approved($t, 'cycle', ['name' => 'Cycle', 'starts_on' => '2026-01-27', 'schedule_reference' => 'Sheet', 'lines' => ['members' => [['member_id' => $m, 'shares' => 1, 'share_value' => '50000'], ['member_id' => $n, 'shares' => 1, 'share_value' => '50000']]]]);
        $id['cash_round'] = $this->approved($t, 'cash_round', ['cycle_id' => $id['cycle'], 'meeting_id' => $id['meeting'], 'sitting_number' => 1, 'retained_account_id' => $a['1000'], 'evidence_id' => $this->evidence(), 'explanation' => 'Small test group',
            'lines' => ['contributions' => [['member_id' => $m, 'expected_amount' => '50000', 'paid_amount' => '50000']], 'recipients' => [['member_id' => $n, 'gross_payout' => '50000', 'retained_savings' => '10000']]]]);
        $id['assessment'] = $this->approved($t, 'assessment', ['title' => 'Other', 'assessment_type' => 'other', 'due_date' => '2026-06-27', 'source_rule' => 'Test', 'evidence_id' => $this->evidence(), 'lines' => ['lines' => [['member_id' => $m, 'category' => 'other', 'description' => 'Thing', 'quantity' => 1, 'unit_amount' => '9000']]]]);
        $id['fine'] = $this->approved($t, 'fine', ['member_id' => $n, 'meeting_id' => $id['meeting'], 'amount' => '2000', 'reason' => 'Late', 'rate_source' => 'Rates']);
        $id['waiver'] = save_record($t, 'waiver', null, ['obligation_id' => $this->obligationOf($n, 'fine'), 'amount' => '500', 'effective_date' => '2026-06-28', 'reason' => 'Test']);
        $id['receipt'] = $this->approved($t, 'receipt', ['received_on' => '2026-06-27', 'category' => 'member_payment', 'member_id' => $m, 'amount' => '20000', 'method' => 'cash', 'account_id' => $a['1000'], 'evidence_id' => $this->evidence()]);
        $id['allocation'] = save_record($t, 'allocation', null, ['receipt_id' => $id['receipt'], 'obligation_id' => $this->obligationOf($m, 'other'), 'amount' => '9000']);
        $id['expense'] = $this->approved($t, 'expense', ['paid_on' => '2026-06-27', 'category' => 'refreshments', 'description' => 'Tea', 'amount' => '1000', 'account_id' => $a['1000'], 'evidence_id' => $this->evidence()]);
        $id['transfer'] = $this->approved($t, 'transfer', ['sent_on' => '2026-06-28', 'from_account_id' => $a['1000'], 'to_account_id' => $a['1100'], 'amount' => '5000', 'evidence_id' => $this->evidence()]);
        $id['manual_journal'] = save_record($t, 'manual_journal', null, ['entry_kind' => 'opening', 'business_date' => '2026-01-01', 'description' => 'Opening']);
        $id['statement'] = $this->approved($t, 'statement', ['account_id' => $a['1100'], 'statement_from' => '2026-06-01', 'statement_to' => '2026-06-30', 'opening_value' => '0', 'closing_value' => '5000', 'source_quality' => 'official', 'evidence_id' => $this->evidence(), 'lines' => ['lines' => [['line_date' => '2026-06-28', 'description' => 'In', 'money_in' => '5000']]]]);
        $id['reconciliation'] = save_record($t, 'reconciliation', null, ['statement_id' => $id['statement']]);
        $id['valuation'] = $this->approved($t, 'valuation', ['account_id' => $a['1200'], 'valuation_date' => '2026-06-20', 'capital' => '100', 'earnings' => '1', 'closing_value' => '101', 'source_quality' => 'official', 'evidence_id' => $this->evidence()]);
        $id['reversal'] = request_reversal($t, 'expense', $id['expense'], ['reversal_date' => '2026-06-28', 'reason' => 'Test']);
        $id['import_batch'] = save_record($t, 'import_batch', null, ['title' => 'Old receipts', 'import_type' => 'receipts', 'source_document_id' => $this->evidence(null, 'officers')]);
        import_rows_from_csv($t, $id['import_batch'], "date,member,amount,method,account\n27/06/2026,Fictional Person 01,500,cash,1000\n");
        while (run_ocr_job()) {
        }
        return $id;
    }

    public function testEveryPageForEveryRole(): void
    {
        $ids = $this->records();
        $document = $this->evidence(null, 'officers');
        $this->person('admin', ['system_admin']);
        $this->person('auditor', ['auditor'], utc_now(86400));
        $plain = $this->person('plain', ['member']);
        q('UPDATE users SET member_id = (SELECT id FROM members WHERE public_id = ?) WHERE id = ?', [$ids['member'], $plain['id']]);
        $pages = ['/dashboard.php', '/more.php', '/notifications.php', '/search.php?q=June', '/reports/index.php', '/treasury/index.php', '/treasury/obligations.php', '/documents/index.php', '/documents/upload.php', "/documents/document.php?id=$document", "/documents/review.php?id=$document", "/documents/file.php?id=$document&version=1&page=1",
            '/accounts/index.php', '/settings/health.php', '/settings/audit.php'];
        foreach (RECORD_PAGES as $type => [$list, $one]) {
            array_push($pages, $list, $one, "$one?id={$ids[$type]}", "$one?id={$ids[$type]}&edit=1");
        }
        foreach (array_keys(report_list()) as $r) {
            $pages[] = "/reports/view.php?report=$r&member={$ids['member']}&round={$ids['cash_round']}";
        }
        $roles = ['chair', 'treasurer', 'secretary', 'admin', 'auditor', 'plain'];
        $seen = [];
        foreach ($roles as $login) {
            $cookie = $this->signIn($login)[0];
            foreach (array_chunk($pages, 6) as $chunk) {
                $handles = array_map(fn ($p) => $this->curl('GET', $p, null, ["Cookie: $cookie"]), $chunk);
                foreach ($this->parallel($handles) as $i => $status) {
                    $seen[$login][$chunk[$i]] = $status;
                    $this->assertContains($status, [200, 403, 404, 409], "$login {$chunk[$i]}");
                    $this->assertStringNotContainsString('<script>alert', (string) curl_multi_getcontent($handles[$i]));
                }
            }
        }
        $ok = fn (string $login) => array_keys($seen[$login], 200);
        // A member reaches these and nothing else.
        $this->assertSame([], array_values(array_diff($ok('plain'), ['/dashboard.php', '/more.php', '/notifications.php', '/search.php?q=June', '/reports/index.php', '/treasury/obligations.php', '/documents/index.php', '/members/index.php', "/members/member.php?id={$ids['member']}",
            '/meetings/index.php', "/meetings/meeting.php?id={$ids['meeting']}", '/meetings/minutes-list.php', '/meetings/resolutions.php', '/meetings/actions.php', '/activities/index.php', "/activities/activity.php?id={$ids['activity']}", '/treasury/fines.php', '/treasury/waivers.php',
            '/treasury/index.php', "/treasury/receipt.php?id={$ids['receipt']}", "/reports/view.php?report=member_statement&member={$ids['member']}&round={$ids['cash_round']}"])));
        foreach (['/treasury/receipt.php', '/accounts/index.php', '/meetings/minutes.php'] as $p) {
            $this->assertSame(403, $seen['plain'][$p], $p);
            $this->assertSame(403, $seen['admin'][$p], $p);
        }
        foreach ($ok('auditor') as $p) {
            $this->assertStringNotContainsString('edit=1', $p, 'An auditor only reads.');
        }
        $this->assertSame(200, $seen['treasurer']['/treasury/receipt.php']);
        $this->assertSame(200, $seen['chair']["/treasury/receipt.php?id={$ids['receipt']}"]);
        $this->assertSame(200, $seen['treasurer']["/accounts/reconciliation.php?id={$ids['reconciliation']}"]);
        $this->assertSame(200, $seen['secretary']["/documents/review.php?id=$document"]);
    }

    public function testReceiptThroughTheForm(): void
    {
        $a = $this->accounts();
        [$m] = $this->members(1);
        [$cookie, $csrf] = $this->signIn('treasurer');
        $form = ['csrf' => $csrf, 'received_on' => '2026-06-27', 'category' => 'member_payment', 'member_id' => $m, 'amount' => '20,000', 'method' => 'cash', 'account_id' => $a['1000']];
        $page = $this->send('GET', '/treasury/receipt.php', null, ["Cookie: $cookie"]);
        $this->assertStringContainsString('name="idempotency_key"', $page['body']);
        $wrong = $this->send('POST', '/treasury/receipt.php', http_build_query(['amount' => 'lots', 'notes' => '"><b>'] + $form), ["Cookie: $cookie"]);
        $this->assertSame(422, $wrong['status']);
        $this->assertStringContainsString('value="lots"', $wrong['body'], 'Typed values stay.');
        $this->assertStringNotContainsString('"><b>', $wrong['body']);
        $slip = UGG_STORAGE . '/temp/slip.txt';
        file_put_contents($slip, 'Slip');
        $c = $this->curl('POST', '/treasury/receipt.php', null, ["Cookie: $cookie"]);
        curl_setopt($c, CURLOPT_POSTFIELDS, $form + ['idempotency_key' => 'form-key-1', 'evidence_id__file' => new CURLFile($slip, 'text/plain', 'slip.txt')]);
        $saved = $this->parse($c, curl_exec($c));
        $this->assertSame(303, $saved['status'], strip_tags($saved['body']));
        $receipt = row('SELECT * FROM receipts');
        $this->assertNotNull($receipt['evidence_id'], 'The slip was uploaded with the form.');
        $submit = $this->send('POST', $saved['location'], http_build_query(['csrf' => $csrf, 'action' => 'submit', 'row_version' => $receipt['row_version']]), ["Cookie: $cookie"]);
        $this->assertSame(303, $submit['status'], strip_tags($submit['body']));
        [$chair, $chairCsrf] = $this->signIn('chair');
        $stale = $this->send('POST', $saved['location'], http_build_query(['csrf' => $chairCsrf, 'action' => 'approve', 'row_version' => 1]), ["Cookie: $chair"]);
        $this->assertSame(409, $stale['status']);
        $this->assertSame(303, $this->send('POST', $saved['location'], http_build_query(['csrf' => $chairCsrf, 'action' => 'approve', 'row_version' => 2]), ["Cookie: $chair"])['status']);
        $this->assertSame('20000.00', $this->balance($a['1000']));
    }

    public function testApiForOfficersAndMembers(): void
    {
        $ids = $this->records();
        $plain = $this->person('plain', ['member']);
        q('UPDATE users SET member_id = (SELECT id FROM members WHERE public_id = ?) WHERE id = ?', [$ids['member'], $plain['id']]);
        $token = fn ($login) => $this->api('POST', '/auth/login', ['login_identifier' => $login, 'password' => self::PASSWORD])['data']['access_token'];
        ['t' => $t, 'c' => $c, 's' => $s, 'p' => $p] = ['t' => $token('treasurer'), 'c' => $token('chair'), 's' => $token('secretary'), 'p' => $token('plain')];
        foreach (API_RESOURCES as $path => $type) {
            $list = $this->api('GET', "/$path?page_size=2", null, $c);
            $this->assertSame(200, $list['status'], $path . json_encode($list['error'] ?? ''));
            $this->assertSame(['items', 'page', 'page_size', 'total', 'pages'], array_keys($list['data']));
            $one = $this->api('GET', "/$path/{$ids[$type]}", null, $c);
            $this->assertSame([200, $ids[$type]], [$one['status'], $one['data']['id'] ?? null], $path);
            $this->assertDoesNotMatchRegularExpression('/"(created_by|approved_by|storage_key|password_hash)"/', json_encode($one));
        }
        foreach (['/dashboard', '/definitions', '/approvals', '/notifications', '/search?q=June', '/position', '/obligations', '/recipient-records', '/reports', '/reports/position', '/audit', '/settings', '/documents', "/meetings/{$ids['meeting']}/attendance", "/members/{$ids['member']}/statement", "/reconciliations/{$ids['reconciliation']}/comparison", "/imports/{$ids['import_batch']}/rows"] as $path) {
            $r = $this->api('GET', $path, null, $c);
            $this->assertSame(200, $r['status'], $path . json_encode($r['error'] ?? ''));
        }
        foreach (['members', 'receipts', 'meetings', 'expenses', 'statements', 'imports'] as $path) {
            $form = $this->api('GET', '/forms/' . API_RESOURCES[$path], null, $path === 'members' || $path === 'meetings' ? $s : $t);
            $this->assertSame(200, $form['status'], $path);
            $this->assertNotEmpty($form['data']['fields']);
        }
        $this->assertSame(404, $this->api('GET', '/forms/reversal', null, $t)['status']);
        $this->assertSame([400, 400], [$this->api('GET', '/receipts?sort=password', null, $t)['status'], $this->api('GET', '/receipts?page_size=9999', null, $t)['status']]);
        // A member: own record and statement, nothing private of anyone else.
        $this->assertSame($ids['member'], $this->api('GET', '/members/me', null, $p)['data']['id']);
        $this->assertSame(1, $this->api('GET', '/members', null, $p)['data']['total']);
        $other = (string) scalar('SELECT public_id FROM members WHERE public_id <> ?', [$ids['member']]);
        $this->assertSame([404, 404, 403, 403, 403], array_map(fn ($x) => $this->api('GET', $x, null, $p)['status'], ["/members/$other", "/members/$other/statement", '/position', '/expenses', '/reports/position']));
        $this->assertSame([], $this->api('GET', '/fines', null, $p)['data']['items']);
        $kinds = array_column($this->api('GET', '/definitions', null, $p)['data']['items'], null, 'type');
        $this->assertSame([], array_intersect(array_keys($kinds), ['expense', 'account', 'policy', 'membership_change', 'cash_round']));
        $this->assertNotContains('notes', array_column($kinds['member']['fields'], 'name'));
        // Entry, retry, decision and conflict.
        $body = ['full_name' => 'Fictional Api', 'idempotency_key' => 'api-key-0001'];
        $made = $this->api('POST', '/members', $body, $s)['data'];
        $this->assertSame($made['id'], $this->api('POST', '/members', $body, $s)['data']['id']);
        $this->assertSame(403, $this->api('POST', '/members', $body, $t)['status']);
        $changed = $this->api('PATCH', "/members/{$made['id']}", ['phone' => '0700', 'row_version' => 1], $s);
        $this->assertSame(['0700', 2], [$changed['data']['phone'], $changed['data']['row_version']]);
        $this->assertSame(409, $this->api('PATCH', "/members/{$made['id']}", ['phone' => '0711', 'row_version' => 1], $s)['status']);
        $this->assertSame(422, $this->api('POST', '/receipts', ['amount' => 5.5], $t)['status']);
        $w = $ids['waiver'];
        $this->assertSame('submitted', $this->api('POST', "/waivers/$w/decisions", ['action' => 'submit', 'row_version' => 1], $t)['data']['status']);
        $this->assertSame(403, $this->api('POST', "/waivers/$w/decisions", ['action' => 'approve', 'row_version' => 2], $t)['status']);
        $this->assertSame('approved', $this->api('POST', "/waivers/$w/decisions", ['action' => 'approve', 'row_version' => 2], $c)['data']['status']);
        $this->assertSame(404, $this->api('POST', '/reversals', [], $t)['status'] === 405 ? 404 : 0);
        $this->assertSame('submitted', $this->api('POST', "/transfers/{$ids['transfer']}/reversal", ['reversal_date' => '2026-07-01', 'reason' => 'Test'], $t)['data']['status']);
    }

    public function testApiUploadIsStoredOnceAndDownloadsArePrivate(): void
    {
        $this->officers();
        $this->person('plain', ['member']);
        $token = fn ($login) => $this->api('POST', '/auth/login', ['login_identifier' => $login, 'password' => self::PASSWORD])['data']['access_token'];
        [$s, $p] = [$token('secretary'), $token('plain')];
        $path = UGG_STORAGE . '/temp/capture.png';
        $image = imagecreatetruecolor(300, 200);
        imagepng($image, $path);
        $upload = function (string $key) use ($path, $s): array {
            $c = $this->curl('POST', '/api/v1/documents', null, ["Authorization: Bearer $s"]);
            curl_setopt($c, CURLOPT_POSTFIELDS, ['title' => 'Capture', 'category' => 'minutes', 'visibility' => 'officers', 'idempotency_key' => $key, 'files[0]' => new CURLFile($path, 'image/png', 'page.png')]);
            $r = $this->parse($c, curl_exec($c));
            return [$r['status'], json_decode($r['body'], true)];
        };
        [$status, $first] = $upload('capture-0001');
        $this->assertSame(200, $status, json_encode($first));
        $this->assertSame($first['data']['id'], $upload('capture-0001')[1]['data']['id']);
        $this->assertSame([409, 'DUPLICATE_FILE'], [($again = $upload('capture-0002'))[0], $again[1]['error']['code']]);
        $id = $first['data']['id'];
        $file = $this->send('GET', "/api/v1/documents/$id/download", null, ["Authorization: Bearer $s"]);
        $this->assertSame([200, hash_file('sha256', $path)], [$file['status'], hash('sha256', $file['body'])]);
        $this->assertStringContainsString('attachment', $file['head']);
        $this->assertSame(404, $this->send('GET', "/api/v1/documents/$id/download", null, ["Authorization: Bearer $p"])['status']);
        $this->assertSame('queued', $first['data']['ocr_state']);
    }

    public function testApiDocumentIsCurrent(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../cli/openapi.php') . ' --check', $output, $code);
        $this->assertSame(0, $code, implode(' ', $output));
    }

    public function testParallelApprovalsPostOnce(): void
    {
        $a = $this->accounts();
        $t = $this->officers()['t'];
        $second = $this->person('chair2', ['chairman']);
        [$m] = $this->members(1);
        $id = save_record($t, 'receipt', null, ['received_on' => '2026-06-27', 'category' => 'member_payment', 'member_id' => $m, 'amount' => '700', 'method' => 'cash', 'account_id' => $a['1000'], 'evidence_id' => $this->evidence()]);
        $this->act($t, 'receipt', $id, 'submit');
        $tokens = array_map(fn ($login) => $this->api('POST', '/auth/login', ['login_identifier' => $login, 'password' => self::PASSWORD])['data']['access_token'], ['chair', 'chair2']);
        $body = json_encode(['action' => 'approve', 'row_version' => 2]);
        $statuses = $this->parallel(array_map(fn ($i) => $this->curl('POST', "/api/v1/receipts/$id/decisions", $body, ['Content-Type: application/json', "Authorization: Bearer {$tokens[$i % 2]}"]), range(0, 7)));
        sort($statuses);
        $this->assertSame([200, 409], array_values(array_unique($statuses)));
        $this->assertSame(1, count(array_keys($statuses, 200)));
        $this->assertSame('700.00', $this->balance($a['1000']));
        $this->assertSame([[], true], [ledger_verify(), audit_verify()['ok']]);
        $this->assertNotNull($second);
    }
}
