<?php
declare(strict_types=1);

const UGG_ROOT = __DIR__ . '/../../..';
define('UGG_STORAGE', getenv('UGG_STORAGE_DIR') ?: __DIR__ . '/../../storage');

function env_file_path(): string
{
    return getenv('UGG_ENV_FILE') ?: UGG_ROOT . '/.env';
}

/** Reads KEY="value" lines. Inside quotes, \" and \\ are escapes. */
function parse_env(string $text): array
{
    $values = [];
    foreach (preg_split('/\R/', $text) as $line) {
        if (!preg_match('/^\s*([A-Z][A-Z0-9_]*)\s*=\s*(.*?)\s*$/', $line, $m)) {
            continue;
        }
        $value = $m[2];
        if (strlen($value) >= 2 && $value[0] === '"' && str_ends_with($value, '"')) {
            $value = preg_replace('/\\\\(["\\\\])/', '$1', substr($value, 1, -1));
        }
        $values[$m[1]] = $value;
    }
    return $values;
}

function env_line(string $key, string $value): string
{
    if (preg_match('/[\r\n]/', $value)) {
        throw new InvalidArgumentException("$key cannot contain a line break.");
    }
    return $key . '="' . addcslashes($value, '"\\') . "\"\n";
}

function config(string $key, ?string $default = null): string
{
    static $values = null;
    if ($values === null) {
        $path = env_file_path();
        $text = is_readable($path) ? file_get_contents($path) : false;
        if ($text === false) {
            throw new RuntimeException('Configuration file is missing or unreadable. Run web/cli/install.php.');
        }
        $values = parse_env($text);
        if (!preg_match('/^[0-9a-f]{64}$/', $values['APP_KEY'] ?? '')) {
            throw new RuntimeException('APP_KEY must be 64 hexadecimal characters.');
        }
    }
    $value = $values[$key] ?? '';
    if ($value === '' && $default === null) {
        throw new RuntimeException("Configuration value $key is missing.");
    }
    return $value !== '' ? $value : (string) $default;
}

/** Anything not clearly marked as development is treated as production. */
function is_production(): bool
{
    return config('APP_ENV', 'production') !== 'development';
}

/** Derives a separate key for each purpose from APP_KEY. */
function purpose_key(string $purpose): string
{
    return hash_hmac('sha256', $purpose, hex2bin(config('APP_KEY')), true);
}
