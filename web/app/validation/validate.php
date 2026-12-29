<?php
declare(strict_types=1);

const COMMON_PASSWORDS = ['password', 'qwerty', '123456', 'welcome', 'letmein', 'unitygrowth', 'admin123', 'iloveyou', 'abc123', '111111'];

/** Trimmed single-line text, or an entry in $errors. */
function clean_text(array $input, string $field, string $label, int $max, array &$errors, bool $required = true): string
{
    $value = $input[$field] ?? '';
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        $errors[$field] = "$label is not valid text.";
        return '';
    }
    $value = trim(preg_replace('/\s+/u', ' ', $value));
    if ($value === '' && $required) {
        $errors[$field] = "Enter $label.";
    } elseif (mb_strlen($value) > $max) {
        $errors[$field] = "Use at most $max characters.";
    } elseif (preg_match('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $value)) {
        $errors[$field] = 'Remove the hidden characters.';
    }
    return $value;
}

function clean_version(array $input): int
{
    $value = filter_var($input['row_version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($value === false) {
        throw new AppError(400, 'INVALID_REQUEST', 'The form was incomplete. Reload the page and try again.');
    }
    return $value;
}

function valid_date(mixed $value): ?string
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }
    [$y, $m, $d] = array_map('intval', explode('-', $value));
    return $y >= 1900 && checkdate($m, $d, $y) ? $value : null;
}

function normalize_login(mixed $value): string
{
    return is_string($value) ? strtolower(trim($value)) : '';
}

function password_problem(mixed $password, string $login, string $name = ''): ?string
{
    if (!is_string($password) || !mb_check_encoding($password, 'UTF-8') || mb_strlen($password) < 12) {
        return 'Use at least 12 characters. A few unrelated words work well.';
    }
    if (strlen($password) > 512) {
        return 'Use a shorter password.';
    }
    $lower = mb_strtolower($password);
    if (count(array_unique(mb_str_split($lower))) < 5) {
        return 'Use more varied characters.';
    }
    foreach (COMMON_PASSWORDS as $common) {
        if (str_contains($lower, $common) && mb_strlen($lower) - strlen($common) < 8) {
            return 'This is too close to a common password.';
        }
    }
    foreach ([$login, strstr($login, '@', true) ?: '', mb_strtolower(str_replace(' ', '', $name))] as $own) {
        if (mb_strlen($own) >= 4 && str_contains(str_replace(' ', '', $lower), $own)) {
            return 'Do not include your name or sign-in name.';
        }
    }
    return null;
}
