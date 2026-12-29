<?php
declare(strict_types=1);

const BACKUP_MAGIC = "UGGBACKUP1\n";
const BACKUP_CHUNK = 1048576;

function backup_directory(): string
{
    $directory = config('BACKUP_DIR');
    if (!is_dir($directory) || !is_writable($directory)) {
        throw new RuntimeException('BACKUP_DIR does not exist or is not writable.');
    }
    if (str_starts_with(realpath($directory) . '/', realpath(UGG_ROOT . '/web/public') . '/')) {
        throw new RuntimeException('BACKUP_DIR must not be inside the public web folder.');
    }
    return realpath($directory);
}

function backup_key(?string $file = null): string
{
    $text = @file_get_contents($file ?? config('BACKUP_KEY_FILE'));
    if ($text === false || !preg_match('/^[0-9a-f]{64}$/', trim($text))) {
        throw new RuntimeException('The backup key file is missing or invalid. Make one with: php web/cli/backup.php --new-key=/path/outside/the/server/folder');
    }
    return hex2bin(trim($text));
}

/** Runs a program and stops on failure. $stdin and $stdout are streams or null. */
function run_checked(array $command, mixed $stdin = null, mixed $stdout = null, ?string $directory = null): void
{
    $process = proc_open($command, [$stdin ?? ['file', '/dev/null', 'r'], $stdout ?? ['file', '/dev/null', 'w'], ['pipe', 'w']], $pipes, $directory);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException(basename($command[0]) . ' failed: ' . mb_strimwidth(trim((string) $error), 0, 300));
    }
}

/** Keeps the password off the command line, where other users could read it. */
function mysql_options_file(string $directory, string $user, string $password): string
{
    $path = "$directory/client.cnf";
    file_put_contents($path, "[client]\nhost=" . config('DB_HOST') . "\nport=" . (int) config('DB_PORT', '3306') . "\nuser=$user\npassword=\"" . addcslashes($password, '"\\') . "\"\n");
    chmod($path, 0600);
    return $path;
}

function encrypt_stream(mixed $in, mixed $out, string $key): void
{
    [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
    fwrite($out, BACKUP_MAGIC . $header);
    do {
        $chunk = (string) stream_get_contents($in, BACKUP_CHUNK);
        $last = feof($in) || strlen($chunk) < BACKUP_CHUNK;
        fwrite($out, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE));
    } while (!$last);
}

function decrypt_stream(mixed $in, mixed $out, string $key): void
{
    if (fread($in, strlen(BACKUP_MAGIC)) !== BACKUP_MAGIC) {
        throw new RuntimeException('This is not a UGG backup file.');
    }
    $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull((string) fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $key);
    do {
        $chunk = (string) stream_get_contents($in, BACKUP_CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
        $result = $chunk === '' ? false : sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);
        if ($result === false) {
            throw new RuntimeException('The backup is damaged, cut short, or was made with another key.');
        }
        fwrite($out, $result[0]);
    } while ($result[1] !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
}

function table_counts(PDO $pdo): array
{
    $counts = [];
    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        if (!in_array($table, ['backup_runs', 'login_attempts', 'api_tokens', 'idempotency_keys', 'ocr_jobs', 'notifications'], true)) {
            $counts[$table] = (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
        }
    }
    return $counts;
}

function temporary_directory(string $prefix): string
{
    $directory = UGG_STORAGE . "/temp/$prefix-" . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    return $directory;
}

/** @return list<string> names of the triggers in a mysqldump file */
function dumped_triggers(string $path): array
{
    $names = [];
    $file = fopen($path, 'r');
    while (($line = fgets($file)) !== false) {
        if (!str_starts_with($line, 'INSERT INTO') && preg_match('/\bTRIGGER `(\w+)`/', $line, $m)) {
            $names[] = $m[1];
        }
    }
    fclose($file);
    return $names;
}

/** The triggers that keep the audit history and journal unchangeable must be in every copy. */
function require_triggers(array $present, string $help): void
{
    preg_match_all('/CREATE TRIGGER (\w+)/', implode("\n", array_map('file_get_contents', migration_files())), $m);
    if ($missing = array_diff($m[1], $present)) {
        throw new RuntimeException('Missing protection: ' . implode(', ', $missing) . ". $help");
    }
}

/** Database and documents in one encrypted file. Returns its path. */
function make_backup(): string
{
    $target = backup_directory();
    $key = backup_key();
    $work = temporary_directory('backup');
    $name = 'ugg-' . gmdate('Ymd-His') . '.uggb';
    try {
        $options = mysql_options_file($work, config('BACKUP_DB_USER', config('DB_USER')), config('BACKUP_DB_PASSWORD', config('DB_PASSWORD', '')));
        // Audit events are only ever added, so counts taken before and after bracket the copy.
        $before = table_counts(db());
        $dump = fopen("$work/database.sql", 'w');
        run_checked(['mysqldump', "--defaults-extra-file=$options", '--single-transaction', '--quick', '--no-tablespaces', '--triggers', '--hex-blob', '--default-character-set=utf8mb4', '--set-gtid-purged=OFF', config('DB_NAME')], null, $dump);
        fclose($dump);
        unlink($options);
        // Without the TRIGGER right mysqldump leaves the triggers out and says nothing.
        require_triggers(dumped_triggers("$work/database.sql"), 'The backup account needs the TRIGGER right on the database.');
        $files = [];
        foreach (rows('SELECT storage_key, sha256 FROM document_files ORDER BY id') as $f) {
            $path = document_path($f['storage_key']);
            if (!is_file($path) || hash_file('sha256', $path) !== $f['sha256']) {
                throw new RuntimeException("Stored document {$f['storage_key']} is missing or damaged. The backup was not made.");
            }
            $files[$f['storage_key']] = $f['sha256'];
        }
        $head = row('SELECT last_event_id, last_hash FROM audit_chain_head WHERE id = 1');
        file_put_contents("$work/manifest.json", json_encode(['made_at' => gmdate('c'), 'database_sha256' => hash_file('sha256', "$work/database.sql"), 'counts' => $before, 'audit_head' => $head, 'documents' => (object) $files, 'migrations' => array_keys(migration_files())], JSON_THROW_ON_ERROR));
        $documents = UGG_STORAGE . '/private/documents';
        if (!is_dir($documents)) {
            mkdir($documents, 02770, true);
        }
        $tar = proc_open(['tar', '-cf', '-', '-C', $work, 'manifest.json', 'database.sql', '-C', dirname($documents), 'documents'], [['file', '/dev/null', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes);
        umask(0077);
        $out = fopen("$target/$name.part", 'w');
        encrypt_stream($pipes[1], $out, $key);
        fclose($pipes[1]);
        fclose($out);
        if (proc_close($tar) !== 0) {
            throw new RuntimeException('tar failed.');
        }
        rename("$target/$name.part", "$target/$name");
        $checksum = hash_file('sha256', "$target/$name");
        file_put_contents("$target/$name.sha256", "$checksum  $name\n");
        q("INSERT INTO backup_runs (kind, file_name, checksum, byte_size, outcome, finished_at) VALUES ('backup', ?, ?, ?, 'ok', UTC_TIMESTAMP())", [$name, $checksum, filesize("$target/$name")]);
        audit('backup.made', 'backup', $name, ['documents' => count($files)]);
        return "$target/$name";
    } catch (Throwable $e) {
        @unlink("$target/$name.part");
        q("INSERT INTO backup_runs (kind, file_name, checksum, byte_size, outcome, details, finished_at) VALUES ('backup', ?, '', 0, 'failed', ?, UTC_TIMESTAMP())", [$name, mb_substr($e->getMessage(), 0, 500)]);
        throw $e;
    } finally {
        run_checked(['rm', '-r', '--', $work]);
    }
}

/** Which backups to keep: the newest of each of the last 7 days, 4 weeks and 12 months that have one. */
function backups_to_keep(array $names): array
{
    rsort($names, SORT_STRING);
    $keep = [];
    foreach (['Ymd' => 7, 'oW' => 4, 'Ym' => 12] as $format => $limit) {
        $periods = [];
        foreach ($names as $name) {
            if (!preg_match('/^ugg-(\d{8}-\d{6})\.uggb$/', $name, $m)) {
                continue;
            }
            $period = DateTimeImmutable::createFromFormat('Ymd-His', $m[1], new DateTimeZone('UTC'))->format($format);
            if (!isset($periods[$period]) && count($periods) < $limit) {
                $periods[$period] = true;
                $keep[$name] = true;
            }
        }
    }
    return array_keys($keep);
}

function prune_backups(): int
{
    $directory = backup_directory();
    $names = array_map('basename', glob("$directory/ugg-*.uggb") ?: []);
    $removed = 0;
    foreach (array_diff(array_filter($names, fn ($n) => preg_match('/^ugg-\d{8}-\d{6}\.uggb$/', $n)), backups_to_keep($names)) as $name) {
        unlink("$directory/$name");
        @unlink("$directory/$name.sha256");
        $removed++;
    }
    return $removed;
}

/**
 * Restores into an EMPTY database and an EMPTY folder and checks the result. It never touches the live ones.
 * @return list<string> what was checked
 */
function restore_backup(string $file, string $database, string $storage, string $user, string $password, ?string $keyFile): array
{
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $database) || $database === config('DB_NAME')) {
        throw new RuntimeException('Restore into a new, empty database, not the live one.');
    }
    if (!is_dir($storage) || count(scandir($storage)) > 2) {
        throw new RuntimeException('The storage folder for the restore must exist and be empty.');
    }
    $pdo = new PDO('mysql:host=' . config('DB_HOST') . ';port=' . (int) config('DB_PORT', '3306') . ";dbname=$database;charset=utf8mb4", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
    if ($pdo->query('SHOW TABLES')->fetch()) {
        throw new RuntimeException('The database for the restore must be empty.');
    }
    $work = temporary_directory('restore');
    $done = [];
    try {
        $in = fopen($file, 'r') ?: throw new RuntimeException('The backup file cannot be opened.');
        $out = fopen("$work/all.tar", 'w');
        decrypt_stream($in, $out, backup_key($keyFile));
        fclose($out);
        mkdir("$work/out");
        run_checked(['tar', '-xf', "$work/all.tar", '-C', "$work/out", '--no-same-owner', '--no-same-permissions']);
        $manifest = json_decode((string) file_get_contents("$work/out/manifest.json"), true, flags: JSON_THROW_ON_ERROR);
        if (hash_file('sha256', "$work/out/database.sql") !== $manifest['database_sha256']) {
            throw new RuntimeException('The database copy does not match its checksum.');
        }
        // Triggers and views are recreated for the account doing the restore.
        $source = fopen("$work/out/database.sql", 'r');
        $sql = fopen("$work/restore.sql", 'w');
        while (($line = fgets($source)) !== false) {
            fwrite($sql, str_starts_with($line, 'INSERT INTO') ? $line : preg_replace('/\/\*!\d{5} DEFINER=`[^`]*`@`[^`]*`( SQL SECURITY \w+)? ?\*\/|DEFINER=`[^`]*`@`[^`]*`/', '', $line));
        }
        fclose($sql);
        $options = mysql_options_file($work, $user, $password);
        run_checked(['mysql', "--defaults-extra-file=$options", '--default-character-set=utf8mb4', $database], fopen("$work/restore.sql", 'r'));
        foreach ($manifest['counts'] as $table => $count) {
            $now = (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
            if ($now < $count) {
                throw new RuntimeException("Table $table has $now rows instead of $count.");
            }
        }
        require_triggers($pdo->query('SELECT trigger_name FROM information_schema.triggers WHERE trigger_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN), 'The restore account needs the TRIGGER right.');
        $done[] = array_sum($manifest['counts']) . ' rows in ' . count($manifest['counts']) . ' tables';
        mkdir("$storage/private", 02770);
        foreach (['quarantine', 'temp', 'logs'] as $d) {
            mkdir("$storage/$d", 02770);
        }
        run_checked(['cp', '-R', "$work/out/documents", "$storage/private/documents"]);
        foreach ($pdo->query('SELECT storage_key, sha256 FROM document_files') as $f) {
            $path = "$storage/private/documents/" . substr($f['storage_key'], 0, 2) . "/{$f['storage_key']}";
            if (!is_file($path) || hash_file('sha256', $path) !== $f['sha256']) {
                throw new RuntimeException("Document {$f['storage_key']} is missing or damaged.");
            }
        }
        $done[] = count($manifest['documents']) . ' documents match their checksums';
        // The audit chain and journal are checked by the program itself, pointed at the restored copy.
        $settings = array_merge(parse_env((string) file_get_contents(env_file_path())), ['DB_NAME' => $database, 'DB_USER' => $user, 'DB_PASSWORD' => $password]);
        $text = '';
        foreach ($settings as $k => $v) {
            $text .= env_line($k, $v);
        }
        file_put_contents("$work/env", $text);
        chmod("$work/env", 0600);
        $check = proc_open([PHP_BINARY, __DIR__ . '/../../cli/audit-verify.php'], [['file', '/dev/null', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']], $pipes, null, ['UGG_ENV_FILE' => "$work/env", 'UGG_STORAGE_DIR' => $storage, 'PATH' => (string) getenv('PATH')]);
        $result = trim((string) stream_get_contents($pipes[1]));
        if (proc_close($check) !== 0) {
            throw new RuntimeException("The restored records failed their check. $result");
        }
        $done[] = $result;
        return $done;
    } finally {
        run_checked(['rm', '-r', '--', $work]);
    }
}
