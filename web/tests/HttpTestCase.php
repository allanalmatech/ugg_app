<?php
declare(strict_types=1);

/** Starts the real site on a spare port and talks to it over HTTP. */
abstract class HttpTestCase extends DatabaseTestCase
{
    private static mixed $server;
    private static string $base;

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        self::$base = "http://$address";
        self::$server = proc_open([PHP_BINARY, '-d', 'upload_max_filesize=21M', '-d', 'post_max_size=105M', '-d', 'max_file_uploads=30', '-S', $address, '-t', __DIR__ . '/../public'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes,
            null, ['UGG_ENV_FILE' => env_file_path(), 'UGG_STORAGE_DIR' => UGG_STORAGE, 'PHP_CLI_SERVER_WORKERS' => '6', 'PATH' => getenv('PATH')]);
        for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', (int) substr(strrchr($address, ':'), 1)); $i++) {
            usleep(50000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        proc_close(self::$server);
    }

    protected function curl(string $method, string $path, ?string $body, array $headers): CurlHandle
    {
        $c = curl_init(self::$base . $path);
        curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 20]);
        if ($body !== null) {
            curl_setopt($c, CURLOPT_POSTFIELDS, $body);
        }
        return $c;
    }

    protected function parse(CurlHandle $c, string $raw): array
    {
        $size = curl_getinfo($c, CURLINFO_HEADER_SIZE);
        $head = substr($raw, 0, $size);
        preg_match('/^Location: (.*?)\r$/mi', $head, $location);
        preg_match_all('/^Set-Cookie: (ugg_session=[^;]+)/mi', $head, $cookies);
        return ['status' => curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'head' => $head, 'body' => substr($raw, $size), 'location' => $location[1] ?? null, 'cookie' => end($cookies[1]) ?: null];
    }

    protected function send(string $method, string $path, ?string $body = null, array $headers = []): array
    {
        $c = $this->curl($method, $path, $body, $headers);
        return $this->parse($c, curl_exec($c));
    }

    protected function csrf(string $body): string
    {
        $this->assertSame(1, preg_match('/name="csrf" value="([0-9a-f]{64})"/', $body, $m), 'The page has no form token.');
        return $m[1];
    }

    /** Signs in through the form. Returns [cookie, csrf]. */
    protected function signIn(string $login, string $password = self::PASSWORD): array
    {
        $page = $this->send('GET', '/login.php');
        $result = $this->send('POST', '/login.php', http_build_query(['csrf' => $this->csrf($page['body']), 'login_identifier' => $login, 'password' => $password]), ["Cookie: {$page['cookie']}"]);
        $this->assertSame(303, $result['status'], strip_tags($result['body']));
        $this->assertNotSame($page['cookie'], $result['cookie'], 'The session id must change at sign-in.');
        $account = $this->send('GET', '/account/password.php', null, ["Cookie: {$result['cookie']}"]);
        return [$result['cookie'], $this->csrf($account['body'])];
    }

    protected function api(string $method, string $path, ?array $body = null, string $token = ''): array
    {
        $r = $this->send($method, "/api/v1$path", $body === null ? null : json_encode((object) $body), array_filter(['Content-Type: application/json', $token ? "Authorization: Bearer $token" : '']));
        return ['status' => $r['status'], 'head' => $r['head']] + json_decode($r['body'], true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<int> status codes */
    protected function parallel(array $handles): array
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
