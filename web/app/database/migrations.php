<?php
declare(strict_types=1);

const MIGRATIONS_DIR = __DIR__ . '/../../database/migrations';

/** @return array<string,string> version => file path, in order */
function migration_files(): array
{
    $files = [];
    foreach (glob(MIGRATIONS_DIR . '/*.sql') as $path) {
        $files[basename($path, '.sql')] = $path;
    }
    ksort($files, SORT_STRING);
    return $files;
}

/** Statements end with a semicolon at the end of a line. */
function split_sql(string $sql): array
{
    $parts = preg_split('/;[ \t]*(?:\R|$)/', $sql);
    return array_values(array_filter(array_map('trim', $parts), fn ($s) => $s !== ''));
}

function pending_migrations(PDO $pdo): array
{
    $exists = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'schema_migrations'")->fetchColumn();
    $applied = $exists ? $pdo->query("SELECT version FROM schema_migrations WHERE status = 'applied'")->fetchAll(PDO::FETCH_COLUMN) : [];
    return array_values(array_diff(array_keys(migration_files()), $applied));
}

/** Applies pending migrations and returns their versions. */
function run_migrations(PDO $pdo): array
{
    $lock = 'ugg_migrate_' . substr(hash('sha256', config('DB_NAME')), 0, 16);
    if ((int) $pdo->query("SELECT GET_LOCK('$lock', 5)")->fetchColumn() !== 1) {
        throw new RuntimeException('Another migration is running.');
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(100) NOT NULL PRIMARY KEY, checksum CHAR(64) NOT NULL,
            status ENUM('running','applied') NOT NULL, started_at DATETIME NOT NULL, applied_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
        $known = [];
        foreach ($pdo->query('SELECT * FROM schema_migrations') as $r) {
            $known[$r['version']] = $r;
        }
        $files = migration_files();
        foreach ($known as $version => $r) {
            if ($r['status'] === 'running') {
                throw new RuntimeException("Migration $version stopped part-way. MySQL cannot undo table changes, so restore the backup taken before the upgrade, then run it again.");
            }
            if (!isset($files[$version])) {
                throw new RuntimeException("Migration $version was applied but its file is missing.");
            }
            if (!hash_equals($r['checksum'], hash_file('sha256', $files[$version]))) {
                throw new RuntimeException("Migration $version was edited after it was applied. Restore the original file and add a new migration.");
            }
        }
        $done = [];
        foreach ($files as $version => $path) {
            if (isset($known[$version])) {
                continue;
            }
            $sql = file_get_contents($path);
            $pdo->prepare("INSERT INTO schema_migrations (version, checksum, status, started_at) VALUES (?, ?, 'running', UTC_TIMESTAMP())")
                ->execute([$version, hash('sha256', $sql)]);
            foreach (split_sql($sql) as $statement) {
                $pdo->exec($statement);
            }
            $pdo->prepare("UPDATE schema_migrations SET status = 'applied', applied_at = UTC_TIMESTAMP() WHERE version = ?")->execute([$version]);
            $done[] = $version;
        }
        return $done;
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('$lock')")->fetchColumn();
    }
}
