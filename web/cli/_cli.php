<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/bootstrap.php';

set_exception_handler(function (Throwable $e): void {
    fwrite(STDERR, 'Failed: ' . $e->getMessage() . "\n");
    foreach ($e instanceof AppError ? $e->fields : [] as $message) {
        fwrite(STDERR, "  $message\n");
    }
    exit(1);
});

function ask(string $question, ?string $default = null): string
{
    fwrite(STDOUT, $question . ($default !== null ? " [$default]" : '') . ': ');
    $answer = fgets(STDIN);
    if ($answer === false) {
        throw new RuntimeException('No answer was given.');
    }
    $answer = trim($answer);
    return $answer === '' && $default !== null ? $default : $answer;
}

function ask_secret(string $question): string
{
    $terminal = stream_isatty(STDIN);
    if ($terminal) {
        shell_exec('stty -echo');
    }
    try {
        return ask($question, '');
    } finally {
        if ($terminal) {
            shell_exec('stty echo');
            fwrite(STDOUT, "\n");
        }
    }
}
