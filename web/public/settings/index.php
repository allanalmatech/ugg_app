<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('settings.view');
$error = null;
$values = group_settings();
$values['meeting_time'] = substr($values['meeting_time'], 0, 5);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        update_group_settings($actor, $_POST);
        flash('success', 'Group settings saved.');
        redirect('/settings/index.php');
    } catch (ValidationError | ConflictError $e) {
        $error = $e;
        http_response_code($e->status);
        $values = array_merge($values, array_filter(array_intersect_key($_POST, $values), 'is_string'));
    }
}
$fields = $error?->fields ?? [];
$lock = can($actor, 'settings.manage') ? [] : ['disabled' => true];
page_start($actor, 'Group details', 'settings', 'group', ['intro' => 'Contribution rates, membership fees and fines are not set here. They are kept as dated policies under Meetings, Policies.']);
error_summary($error);
?>
<section class="card">
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="row_version" value="<?= e($values['row_version']) ?>">
    <div class="form-grid">
    <?= field('group_name', 'Group name', $values['group_name'], $fields, ['required' => true, 'maxlength' => 120] + $lock) ?>
    <?= field('default_venue', 'Usual venue', $values['default_venue'], $fields, ['maxlength' => 160] + $lock) ?>
    <?= field('meeting_day', 'Usual meeting day of the month', $values['meeting_day'], $fields, ['type' => 'number', 'min' => 1, 'max' => 28, 'required' => true] + $lock) ?>
    <?= field('meeting_time', 'Usual meeting time', $values['meeting_time'], $fields, ['type' => 'time', 'required' => true] + $lock) ?>
    <?= field('timezone', 'Time zone', $values['timezone'], $fields, ['list' => 'zones', 'required' => true] + $lock) ?>
    <?= field('currency', 'Currency', $values['currency'], $fields, ['maxlength' => 3, 'required' => true] + $lock) ?>
    </div>
    <datalist id="zones"><?php foreach (DateTimeZone::listIdentifiers(DateTimeZone::AFRICA) as $zone): ?><option value="<?= e($zone) ?>"><?php endforeach ?></datalist>
    <?php if (!$lock): ?><div class="form-actions"><?= button('Save settings', '', 'check') ?></div><?php endif ?>
  </form>
</section>
<?php page_end($actor, 'settings');
