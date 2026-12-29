<?php
declare(strict_types=1);

function group_settings(): array
{
    return row('SELECT * FROM group_settings WHERE id = 1') ?? throw new RuntimeException('Group settings are missing.');
}

function update_group_settings(array $actor, array $input): void
{
    require_permission($actor, 'settings.manage');
    $version = clean_version($input);
    $errors = [];
    $new = [
        'group_name' => clean_text($input, 'group_name', 'the group name', 120, $errors),
        'timezone' => clean_text($input, 'timezone', 'a time zone', 64, $errors),
        'currency' => strtoupper(clean_text($input, 'currency', 'a currency code', 3, $errors)),
        'meeting_day' => filter_var($input['meeting_day'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 28]]),
        'meeting_time' => is_string($input['meeting_time'] ?? null) ? $input['meeting_time'] : '',
        'default_venue' => clean_text($input, 'default_venue', 'the usual venue', 160, $errors, false),
    ];
    if (!in_array($new['timezone'], DateTimeZone::listIdentifiers(), true)) {
        $errors['timezone'] ??= 'Choose a time zone from the list.';
    }
    if (!preg_match('/^[A-Z]{3}$/', $new['currency'])) {
        $errors['currency'] ??= 'Use a three-letter code such as UGX.';
    }
    if ($new['meeting_day'] === false) {
        $errors['meeting_day'] = 'Choose a day from 1 to 28.';
    }
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $new['meeting_time'])) {
        $errors['meeting_time'] = 'Enter a time such as 18:00.';
    }
    if ($errors) {
        throw new ValidationError($errors);
    }
    $new['meeting_time'] .= ':00';
    transaction(function () use ($actor, $new, $version) {
        $old = row('SELECT * FROM group_settings WHERE id = 1 FOR UPDATE');
        if ((int) $old['row_version'] !== $version) {
            throw new ConflictError();
        }
        $changes = [];
        foreach ($new as $field => $value) {
            if ((string) $old[$field] !== (string) $value) {
                $changes[$field] = ['from' => $old[$field], 'to' => $value];
            }
        }
        if (!$changes) {
            return;
        }
        q('UPDATE group_settings SET group_name = :group_name, timezone = :timezone, currency = :currency, meeting_day = :meeting_day,
            meeting_time = :meeting_time, default_venue = :default_venue, updated_by = :actor, row_version = row_version + 1 WHERE id = 1',
            $new + ['actor' => (int) $actor['id']]);
        audit('settings.updated', 'settings', 1, ['changes' => $changes], (int) $actor['id']);
    });
}

/** The next usual sitting by the group's rule. It is not a scheduled meeting record. */
function next_usual_sitting(array $settings, ?DateTimeImmutable $now = null): DateTimeImmutable
{
    $zone = new DateTimeZone($settings['timezone']);
    $now = ($now ?? new DateTimeImmutable())->setTimezone($zone);
    $sitting = new DateTimeImmutable(sprintf('%s-%02d %s', $now->format('Y-m'), $settings['meeting_day'], $settings['meeting_time']), $zone);
    return $sitting >= $now ? $sitting : $sitting->modify('+1 month');
}
