<?php
declare(strict_types=1);

/** Drives the real pages and API through a web server. */
final class WebTest extends DatabaseTestCase
{
    private static mixed $server;
    private static string $base;

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        self::$base = "http://$address";
        self::$server = proc_open([PHP_BINARY, '-S', $address, '-t', __DIR__ . '/../../public'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes,
            null, ['UGG_ENV_FILE' => env_file_path(), 'PHP_CLI_SERVER_WORKERS' => '6', 'PATH' => getenv('PATH')]);
        for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', (int) substr(strrchr($address, ':'), 1)); $i++) {
            usleep(50000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        proc_close(self::$server);
    }

    private function curl(string $method, string $path, ?string $body, array $headers): CurlHandle
    {
        $c = curl_init(self::$base . $path);
        curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 20]);
        if ($body !== null) {
            curl_setopt($c, CURLOPT_POSTFIELDS, $body);
        }
        return $c;
    }

    private function parse(CurlHandle $c, string $raw): array
    {
        $size = curl_getinfo($c, CURLINFO_HEADER_SIZE);
        $head = substr($raw, 0, $size);
        preg_match('/^Location: (.*?)\r$/mi', $head, $location);
        preg_match_all('/^Set-Cookie: (ugg_session=[^;]+)/mi', $head, $cookies);
        return ['status' => curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'head' => $head, 'body' => substr($raw, $size), 'location' => $location[1] ?? null, 'cookie' => end($cookies[1]) ?: null];
    }

    private function send(string $method, string $path, ?string $body = null, array $headers = []): array
    {
        $c = $this->curl($method, $path, $body, $headers);
        return $this->parse($c, curl_exec($c));
    }

    private function csrf(string $body): string
    {
        $this->assertSame(1, preg_match('/name="csrf" value="([0-9a-f]{64})"/', $body, $m), 'The page has no form token.');
        return $m[1];
    }

    /** Signs in through the form. Returns [cookie, csrf]. */
    private function signIn(string $login, string $password = self::PASSWORD): array
    {
        $page = $this->send('GET', '/login.php');
        $result = $this->send('POST', '/login.php', http_build_query(['csrf' => $this->csrf($page['body']), 'login_identifier' => $login, 'password' => $password]), ["Cookie: {$page['cookie']}"]);
        $this->assertSame(303, $result['status'], strip_tags($result['body']));
        $this->assertNotSame($page['cookie'], $result['cookie'], 'The session id must change at sign-in.');
        $account = $this->send('GET', '/account/password.php', null, ["Cookie: {$result['cookie']}"]);
        return [$result['cookie'], $this->csrf($account['body'])];
    }

    private function api(string $method, string $path, ?array $body = null, string $token = ''): array
    {
        $r = $this->send($method, "/api/v1$path", $body === null ? null : json_encode((object) $body), array_filter(['Content-Type: application/json', $token ? "Authorization: Bearer $token" : '']));
        return ['status' => $r['status'], 'head' => $r['head']] + json_decode($r['body'], true, flags: JSON_THROW_ON_ERROR);
    }

    public function testPagePermissions(): void
    {
        $admin = $this->person('admin', ['system_admin']);
        $this->person('member', ['member']);
        $this->person('chair', ['chairman']);
        $pages = ['/dashboard.php' => 'mca', '/account/index.php' => 'mca', '/settings/index.php' => 'ca', '/settings/users.php' => 'ca', "/settings/user.php?id={$admin['public_id']}" => 'ca',
            '/settings/user.php' => 'a', '/settings/roles.php' => 'ca', '/settings/audit.php' => 'ca', '/settings/health.php' => 'a'];
        $cookies = ['m' => $this->signIn('member')[0], 'c' => $this->signIn('chair')[0], 'a' => $this->signIn('admin')[0]];
        foreach ($pages as $path => $allowed) {
            $anonymous = $this->send('GET', $path);
            $this->assertSame([303, '/login.php'], [$anonymous['status'], $anonymous['location']], $path);
            foreach ($cookies as $who => $cookie) {
                $r = $this->send('GET', $path, null, ["Cookie: $cookie"]);
                $this->assertSame(str_contains($allowed, $who) ? 200 : 403, $r['status'], "$who $path");
            }
        }
        $overview = $this->send('GET', '/dashboard.php', null, ["Cookie: {$cookies['m']}"]);
        $this->assertStringNotContainsString('User accounts', $overview['body']);
        $this->assertStringNotContainsString('/settings/', $overview['body']);
        $this->assertStringContainsString("default-src 'none'", $overview['head']);
        $this->assertStringContainsString('no-store', $overview['head']);
        $this->assertStringNotContainsString('X-Powered-By', $overview['head']);
    }

    public function testFormsNeedTheirToken(): void
    {
        $this->person('admin', ['system_admin']);
        [$cookie, $csrf] = $this->signIn('admin');
        $form = ['group_name' => 'Changed', 'timezone' => 'Africa/Kampala', 'currency' => 'UGX', 'meeting_day' => 1, 'meeting_time' => '18:00', 'default_venue' => '', 'row_version' => 1];
        $this->assertSame(403, $this->send('POST', '/settings/index.php', http_build_query($form), ["Cookie: $cookie"])['status']);
        $this->assertSame(403, $this->send('POST', '/settings/index.php', http_build_query($form + ['csrf' => str_repeat('0', 64)]), ["Cookie: $cookie"])['status']);
        $this->assertSame('Unity Growth Group', group_settings()['group_name']);
        $this->assertSame(303, $this->send('POST', '/settings/index.php', http_build_query($form + ['csrf' => $csrf]), ["Cookie: $cookie"])['status']);
        $stale = $this->send('POST', '/settings/index.php', http_build_query(['group_name' => 'Mine'] + $form + ['csrf' => $csrf]), ["Cookie: $cookie"]);
        $this->assertSame(409, $stale['status']);
        $this->assertSame('Changed', group_settings()['group_name']);
    }

    public function testNewAccountJourney(): void
    {
        $this->person('admin', ['system_admin']);
        [$cookie, $csrf] = $this->signIn('admin');
        $r = $this->send('POST', '/settings/user.php', http_build_query(['csrf' => $csrf, 'name' => '<b>Joy</b>', 'login_identifier' => 'joy', 'roles' => ['member'], 'row_version' => 1]), ["Cookie: $cookie"]);
        $this->assertSame(303, $r['status'], strip_tags($r['body']));
        $page = $this->send('GET', $r['location'], null, ["Cookie: $cookie"]);
        $this->assertStringNotContainsString('<b>Joy</b>', $page['body']);
        $this->assertSame(1, preg_match('/class="secret">([a-z0-9-]+)</', $page['body'], $m));
        $this->assertStringNotContainsString($m[1], $this->send('GET', $r['location'], null, ["Cookie: $cookie"])['body'], 'Shown only once.');

        [$joy, $joyCsrf] = $this->signIn('joy', $m[1]);
        $this->assertSame('/account/password.php', $this->send('GET', '/dashboard.php', null, ["Cookie: $joy"])['location']);
        $this->assertSame('PASSWORD_CHANGE_REQUIRED', $this->api('GET', '/dashboard', null, $this->api('POST', '/auth/login', ['login_identifier' => 'joy', 'password' => $m[1]])['data']['access_token'])['error']['code']);
        $new = 'violet harbour 1987 kite';
        $r = $this->send('POST', '/account/password.php', http_build_query(['csrf' => $joyCsrf, 'current_password' => $m[1], 'new_password' => $new, 'confirm_password' => $new]), ["Cookie: $joy"]);
        $this->assertSame(303, $r['status'], strip_tags($r['body']));
        $this->assertSame(200, $this->send('GET', '/dashboard.php', null, ["Cookie: {$r['cookie']}"])['status']);
        $this->assertSame('/login.php', $this->send('GET', '/dashboard.php', null, ["Cookie: $joy"])['location'], 'The old session has ended.');
    }

    public function testDisabledUserLosesOpenSession(): void
    {
        $this->person('member', ['member']);
        [$cookie, $csrf] = $this->signIn('member');
        q("UPDATE users SET status = 'disabled' WHERE login_identifier = 'member'");
        $this->assertSame('/login.php', $this->send('GET', '/dashboard.php', null, ["Cookie: $cookie"])['location']);
        q("UPDATE users SET status = 'active' WHERE login_identifier = 'member'");
        [$cookie, $csrf] = $this->signIn('member');
        $this->assertSame('/login.php', $this->send('POST', '/logout.php', "csrf=$csrf", ["Cookie: $cookie"])['location']);
        $this->assertSame('/login.php', $this->send('GET', '/dashboard.php', null, ["Cookie: $cookie"])['location']);
    }

    public function testApiContract(): void
    {
        $this->person('member', ['member']);
        $login = $this->api('POST', '/auth/login', ['login_identifier' => 'member', 'password' => self::PASSWORD, 'device_label' => 'Test phone']);
        $this->assertSame([200, true], [$login['status'], $login['ok']]);
        $this->assertArrayNotHasKey('login_identifier', $login['data']['user']);
        $token = $login['data']['access_token'];
        $this->assertSame(['dashboard.view'], $this->api('GET', '/auth/me', null, $token)['data']['user']['permissions']);
        $this->assertArrayNotHasKey('accounts', $this->api('GET', '/dashboard', null, $token)['data']);
        foreach ([['GET', '/dashboard', null, '', 401, 'UNAUTHENTICATED'], ['GET', '/nothing', null, $token, 404, 'NOT_FOUND'], ['GET', '/auth/login', null, '', 405, 'METHOD_NOT_ALLOWED'],
            ['POST', '/auth/login', ['login_identifier' => 'member', 'password' => 'no'], '', 401, 'INVALID_LOGIN'],
            ['POST', '/auth/login', ['device_label' => str_repeat('x', 81)], '', 422, 'VALIDATION_ERROR']] as [$method, $path, $body, $with, $status, $code]) {
            $r = $this->api($method, $path, $body, $with);
            $this->assertSame([$status, false, $code], [$r['status'], $r['ok'], $r['error']['code']], "$method $path");
            $this->assertNotEmpty($r['request_id']);
        }
        $this->assertSame(400, $this->send('POST', '/api/v1/auth/login', '{bad', ['Content-Type: application/json'])['status']);
        $this->assertSame(413, $this->send('POST', '/api/v1/auth/login', '{"a":"' . str_repeat('x', 70000) . '"}', ['Content-Type: application/json'])['status']);
        // The browser session is not accepted by the API.
        $this->assertSame(401, $this->send('GET', '/api/v1/dashboard', null, ['Cookie: ' . $this->signIn('member')[0]])['status']);
        $new = $this->api('POST', '/auth/refresh', ['refresh_token' => $login['data']['refresh_token']])['data']['access_token'];
        $this->assertSame(200, $this->api('POST', '/auth/logout', [], $new)['status']);
        $this->assertSame(401, $this->api('GET', '/auth/me', null, $new)['status']);
    }

    public function testErrorsRevealNothing(): void
    {
        $this->person('admin', ['system_admin']);
        [$cookie] = $this->signIn('admin');
        db()->exec('RENAME TABLE audit_events TO audit_events_away');
        try {
            $r = $this->send('GET', '/dashboard.php', null, ["Cookie: $cookie"]);
        } finally {
            db()->exec('RENAME TABLE audit_events_away TO audit_events');
        }
        $this->assertSame(500, $r['status']);
        $this->assertDoesNotMatchRegularExpression('/SQL|audit_events|\.php:|\/home/', $r['body']);
        $this->assertStringContainsString('Reference:', $r['body']);
        $this->assertSame(404, $this->send('GET', '/no-such-page', null)['status']);
    }

    public function testParallelGuessesAndEditsStaySafe(): void
    {
        $this->person('victim', ['member']);
        $a = $this->person('admina', ['system_admin']);
        $b = $this->person('adminb', ['system_admin']);
        $guess = json_encode(['login_identifier' => 'victim', 'password' => 'wrong']);
        $statuses = $this->parallel(array_map(fn () => $this->curl('POST', '/api/v1/auth/login', $guess, ['Content-Type: application/json']), range(1, 12)));
        $this->assertLessThanOrEqual(LOGIN_MAX_PER_USER_AND_IP, count(array_keys($statuses, 401)), implode(',', $statuses));
        $this->assertSame([], array_diff($statuses, [401, 429]));

        // Two administrators disable each other at the same moment.
        $requests = [];
        foreach ([[$a, $b], [$b, $a]] as [$actor, $target]) {
            [$cookie, $csrf] = $this->signIn($actor['login_identifier']);
            $requests[] = $this->curl('POST', "/settings/user.php?id={$target['public_id']}", http_build_query(['csrf' => $csrf, 'name' => 'X', 'login_identifier' => $target['login_identifier'],
                'status' => 'disabled', 'roles' => ['system_admin'], 'row_version' => $target['row_version']]), ["Cookie: $cookie"]);
        }
        $this->parallel($requests);
        $this->assertSame(1, (int) scalar("SELECT COUNT(*) FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.code = 'system_admin' AND u.status = 'active'"));
        $this->assertTrue(audit_verify()['ok']);
    }

    /** @return list<int> status codes */
    private function parallel(array $handles): array
    {
        $multi = curl_multi_init();
        foreach ($handles as $h) {
            curl_multi_add_handle($multi, $h);
        }
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.2);
        } while ($running);
        return array_map(fn ($h) => curl_getinfo($h, CURLINFO_RESPONSE_CODE), $handles);
    }
}
