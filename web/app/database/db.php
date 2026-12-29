<?php
declare(strict_types=1);

function db_connect(string $user, string $password): PDO
{
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', config('DB_HOST'), (int) config('DB_PORT', '3306'), config('DB_NAME'));
    $init = "SET time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,ONLY_FULL_GROUP_BY,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'";
    $mysqlOptions = class_exists(\Pdo\Mysql::class)
        ? [\Pdo\Mysql::ATTR_MULTI_STATEMENTS => false, \Pdo\Mysql::ATTR_INIT_COMMAND => $init]
        : [PDO::MYSQL_ATTR_MULTI_STATEMENTS => false, PDO::MYSQL_ATTR_INIT_COMMAND => $init];
    return new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ] + $mysqlOptions);
}

function db(): PDO
{
    static $pdo = null;
    return $pdo ??= db_connect(config('DB_USER'), config('DB_PASSWORD', ''));
}

function q(string $sql, array $params = []): PDOStatement
{
    $statement = db()->prepare($sql);
    foreach ($params as $key => $value) {
        $type = is_int($value) ? PDO::PARAM_INT : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(is_int($key) ? $key + 1 : $key, is_bool($value) ? (int) $value : $value, is_bool($value) ? PDO::PARAM_INT : $type);
    }
    $statement->execute();
    return $statement;
}

function row(string $sql, array $params = []): ?array
{
    return q($sql, $params)->fetch() ?: null;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function scalar(string $sql, array $params = []): mixed
{
    return q($sql, $params)->fetchColumn();
}

/** Runs the work in one transaction. A call inside another joins the outer one. */
function transaction(callable $work): mixed
{
    if (db()->inTransaction()) {
        return $work();
    }
    db()->beginTransaction();
    try {
        $result = $work();
        db()->commit();
        return $result;
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $e;
    }
}

function is_duplicate_key(PDOException $e): bool
{
    return ($e->errorInfo[1] ?? null) === 1062;
}

function uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
    $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function utc_now(int $offsetSeconds = 0): string
{
    return gmdate('Y-m-d H:i:s', time() + $offsetSeconds);
}
