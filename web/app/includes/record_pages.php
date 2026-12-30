<?php
declare(strict_types=1);

/** Record type => [list page, single page, tab label]. */
const RECORD_PAGES = [
    'member' => ['/members/index.php', '/members/member.php', 'Members'],
    'membership_change' => ['/members/changes.php', '/members/change.php', 'Membership changes'],
    'meeting' => ['/meetings/index.php', '/meetings/meeting.php', 'Meetings'],
    'minutes' => ['/meetings/minutes-list.php', '/meetings/minutes.php', 'Minutes'],
    'resolution' => ['/meetings/resolutions.php', '/meetings/resolution.php', 'Resolutions'],
    'action' => ['/meetings/actions.php', '/meetings/action.php', 'Actions'],
    'policy' => ['/meetings/policies.php', '/meetings/policy.php', 'Policies'],
    'activity' => ['/activities/index.php', '/activities/activity.php', 'Activities'],
    'cash_round' => ['/cash-rounds/index.php', '/cash-rounds/round.php', 'Cash rounds'],
    'cycle' => ['/cash-rounds/cycles.php', '/cash-rounds/cycle.php', 'Cycles'],
    'receipt' => ['/treasury/index.php', '/treasury/receipt.php', 'Receipts'],
    'expense' => ['/treasury/expenses.php', '/treasury/expense.php', 'Expenses'],
    'assessment' => ['/treasury/assessments.php', '/treasury/assessment.php', 'Assessments'],
    'fine' => ['/treasury/fines.php', '/treasury/fine.php', 'Fines'],
    'waiver' => ['/treasury/waivers.php', '/treasury/waiver.php', 'Waivers'],
    'allocation' => ['/treasury/allocations.php', '/treasury/allocation.php', 'Use of credit'],
    'reversal' => ['/treasury/reversals.php', '/treasury/reversal.php', 'Reversals'],
    'account' => ['/accounts/list.php', '/accounts/account.php', 'All accounts'],
    'transfer' => ['/accounts/transfers.php', '/accounts/transfer.php', 'Transfers'],
    'statement' => ['/accounts/statements.php', '/accounts/statement.php', 'Statements'],
    'reconciliation' => ['/accounts/reconciliations.php', '/accounts/reconciliation.php', 'Reconciliations'],
    'valuation' => ['/accounts/valuations.php', '/accounts/valuation.php', 'Unit trust'],
    'manual_journal' => ['/accounts/journals.php', '/accounts/journal.php', 'Opening and adjustments'],
    'import_batch' => ['/settings/imports.php', '/settings/import.php', 'Imports'],
];

function record_url(string $type, string $publicId): string
{
    return ($type === 'document' ? '/documents/document.php' : RECORD_PAGES[$type][1]) . '?id=' . rawurlencode($publicId);
}

function status_badge(string $status): string
{
    return badge(STATUS_LABELS[$status], ['draft' => 'neutral', 'submitted' => 'warn', 'approved' => 'good', 'rejected' => 'bad', 'reversed' => 'bad', 'superseded' => 'neutral'][$status]);
}

/** Readable value of a stored field. */
function show_field(array $field, mixed $value): string
{
    return match (true) {
        str_starts_with($field['type'], 'ref:') => reference_label(substr($field['type'], 4), $value)['label'] ?? '',
        $field['type'] === 'money' => $value === null ? '' : show_money($value), $field['type'] === 'date' => show_date($value), $field['type'] === 'time' => substr((string) $value, 0, 5),
        $field['type'] === 'bool' => $value ? 'Yes' : 'No', $field['type'] === 'select' => $field['options'][(string) $value] ?? '', default => (string) $value,
    };
}

function show_column(array $def, string $column, array $record): string
{
    foreach ($def['fields'] as $f) {
        if ($f['name'] === $column) {
            return show_field($f, $record[$column]);
        }
    }
    return match ($column) {
        'published' => $record[$column] ? 'Published' : 'Not published', 'active' => $record[$column] ? 'Open' : 'Closed', 'difference' => $record[$column] === null ? '' : show_money($record[$column]), default => (string) $record[$column],
    };
}

function column_label(array $def, string $column): string
{
    foreach ($def['fields'] as $f) {
        if ($f['name'] === $column) {
            return $f['label'];
        }
    }
    return ucfirst(str_replace('_', ' ', $column));
}

function is_money_column(array $def, string $column): bool
{
    return in_array($column, ['difference'], true) || in_array($column, array_column(array_filter($def['fields'], fn ($f) => $f['type'] === 'money'), 'name'), true);
}

function is_date_column(array $def, string $column): bool
{
    return in_array($column, array_column(array_filter($def['fields'], fn ($f) => $f['type'] === 'date'), 'name'), true);
}

// ---------------------------------------------------------------- list

function record_list_page(string $type, ?callable $before = null): void
{
    $actor = page_actor();
    $def = record_type($type);
    $filters = ['q' => query_text('q'), 'status' => query_text('status'), 'date_from' => query_text('date_from'), 'date_to' => query_text('date_to'), 'sort' => query_text('sort')];
    foreach ($def['filters'] ?? [] as $column => $_) {
        $filters[$column] = query_text($column);
    }
    $page = page_number();
    $list = list_records($actor, $type, $filters, $page);
    $list_url = RECORD_PAGES[$type][0];
    $add = can($actor, $def['prepare']) && empty($def['internal']) ? link_button('Add ' . lcfirst($def['label']), RECORD_PAGES[$type][1], '', 'plus') : '';
    page_start($actor, $def['plural'], $def['section'], $type, ['intro' => can($actor, $def['view']) ? $def['intro'] ?? '' : '', 'actions' => $add]);
    if ($before) {
        $before($actor);
    }
    $filtered = array_filter(array_diff_key($filters, ['sort' => 1]), fn ($v) => $v !== '') !== [];
    if ($list['items'] || $filtered || $page > 1) {
        $workflow = has_workflow($def) && can($actor, $def['view']);
        $sorts = ['' => 'Usual order'];
        foreach ($def['columns'] as $c) {
            $sorts += [$c => column_label($def, $c) . ', ascending', "-$c" => column_label($def, $c) . ', descending'];
        }
        // Column headings sort on a wide screen; cards on a phone have none, so the choice is repeated here.
        echo filter_bar((empty($def['search']) ? '' : filter_field('q', 'Search', $filters['q'], 'search'))
            . ($workflow ? select_field('status', 'Status', ['' => 'All'] + STATUS_LABELS, $filters['status']) : '')
            . (isset($def['date']) ? filter_field('date_from', 'From', $filters['date_from']) . filter_field('date_to', 'To', $filters['date_to']) : '')
            . select_field('sort', 'Sort by', $sorts, $filters['sort'], 'narrow-only')
            . implode('', array_map(fn ($c) => $filters[$c] === '' ? '' : '<input type="hidden" name="' . e($c) . '" value="' . e($filters[$c]) . '">', array_keys($def['filters'] ?? []))), $filtered, $list_url);
    }
    echo '<section class="card card-table">';
    if (!$list['items']) {
        echo $filtered ? empty_state('Nothing matches', 'Change the filters or clear them.', link_button('Clear the filters', $list_url, 'quiet'), 'search')
            : empty_state('Nothing here yet', $add === '' ? '' : 'What you add appears here.');
    } else {
        echo data_table(record_table_columns($def, $filters), array_map(fn ($r) => record_table_row($type, $def, $r), $list['items']), ['caption' => $def['plural']]);
    }
    echo pagination($page, $list['pages'], $filters) . '</section>';
    page_end($actor, $def['section']);
}

function record_table_columns(array $def, array $filters): array
{
    $columns = [$def['label']];
    foreach ($def['columns'] as $c) {
        $sorted = ltrim($filters['sort'], '-') === $c ? ($filters['sort'][0] === '-' ? 'descending' : 'ascending') : '';
        $link = '?' . http_build_query(array_filter(['sort' => $sorted === 'ascending' ? "-$c" : $c] + $filters, fn ($v) => $v !== ''));
        $columns[] = [column_label($def, $c), is_money_column($def, $c) ? 'number' : (is_date_column($def, $c) ? 'nowrap' : ''), $link, $sorted];
    }
    return has_workflow($def) ? [...$columns, 'Status'] : $columns;
}

/** @return list<string> cells of trusted markup */
function record_table_row(string $type, array $def, array $record): array
{
    $cells = ['<a href="' . e(record_url($type, $record['public_id'])) . '">' . e(mb_strimwidth(record_title($type, $record), 0, 90, '…')) . '</a>'];
    foreach ($def['columns'] as $c) {
        $cells[] = e(show_column($def, $c, $record));
    }
    return has_workflow($def) ? [...$cells, status_badge($record['status'])] : $cells;
}

// ---------------------------------------------------------------- form

function field_input(array $actor, array $field, string $name, string $id, mixed $value, bool $error, string $describedBy = ''): string
{
    $attributes = ' id="' . e($id) . '" name="' . e($name) . '"' . ($error ? ' aria-invalid="true"' : '') . ($describedBy !== '' ? ' aria-describedby="' . e($describedBy) . '"' : '');
    $value = is_scalar($value) ? (string) $value : '';
    if (str_starts_with($field['type'], 'ref:') || $field['type'] === 'select') {
        static $options = [];
        $kind = $field['type'] === 'select' ? null : substr($field['type'], 4);
        $choices = $kind === null ? $field['options'] : ($options[$kind] ??= reference_options($actor, $kind));
        if ($field['name'] === 'method' && $value !== 'retained') {
            unset($choices['retained']);
        }
        if ($kind !== null && $value !== '' && !isset($choices[$value]) && ($old = reference_any_id($kind, $value))) {
            $choices[$value] = reference_label($kind, $old)['label'];
        }
        $html = "<select$attributes><option value=\"\"></option>";
        foreach ($choices as $v => $label) {
            $html .= '<option value="' . e($v) . '"' . ((string) $v === $value ? ' selected' : '') . '>' . e($label) . '</option>';
        }
        return $html . '</select>';
    }
    return match ($field['type']) {
        'textarea' => "<textarea$attributes rows=\"" . ($field['rows'] ?? 4) . '">' . e($value) . '</textarea>',
        'bool' => '<input type="hidden" name="' . e($name) . '" value="0"><input type="checkbox"' . $attributes . ' value="1"' . ($value === '1' ? ' checked' : '') . '>',
        'money' => "<input$attributes inputmode=\"decimal\" autocomplete=\"off\" class=\"number\" value=\"" . e(preg_match('/^-?\d+(\.\d+)?$/', $value) ? show_money($value) : $value) . '">',
        'int' => "<input$attributes inputmode=\"numeric\" class=\"number\" value=\"" . e($value) . '">',
        'date', 'time' => "<input$attributes type=\"{$field['type']}\" value=\"" . e($field['type'] === 'time' ? substr($value, 0, 5) : $value) . '">',
        default => "<input$attributes maxlength=\"" . ($field['max'] ?? 200) . '" value="' . e($value) . '">',
    };
}

/** Stored row => the values a form would send. */
function form_values(array $fields, array $record): array
{
    $values = [];
    foreach ($fields as $f) {
        $v = $record[$f['name']] ?? null;
        $values[$f['name']] = str_starts_with($f['type'], 'ref:') ? (reference_label(substr($f['type'], 4), $v)['id'] ?? '') : (string) $v;
    }
    return $values;
}

function render_fields(array $actor, array $fields, array $values, array $errors): void
{
    echo '<div class="form-grid">';
    foreach ($fields as $f) {
        $name = $f['name'];
        $wide = in_array($f['type'], ['textarea'], true) || ($f['max'] ?? 0) >= 300;
        $described = trim((isset($f['hint']) ? "f-$name-hint " : '') . (isset($errors[$name]) ? "f-$name-error" : ''));
        echo '<div class="field' . ($wide ? ' wide' : '') . ($f['type'] === 'bool' ? ' field-bool' : '') . '"><label for="f-' . e($name) . '">' . e($f['label']) . (empty($f['required']) ? ' <span class="optional">(' . (isset($f['upload']) ? 'can wait until you submit' : 'optional') . ')</span>' : '') . '</label>'
            . (isset($f['hint']) ? '<p class="hint" id="f-' . e($name) . '-hint">' . e($f['hint']) . '</p>' : '')
            . field_input($actor, $f, $name, "f-$name", $values[$name] ?? $f['default'] ?? '', isset($errors[$name]), $described);
        if (isset($f['upload']) && can($actor, 'documents.upload')) {
            echo '<label class="or-file" for="u-' . e($name) . '">or add a new file (PDF, DOCX, JPG, PNG, WEBP, TXT)</label><input id="u-' . e($name) . '" type="file" name="' . e($name) . '__file" accept=".pdf,.docx,.jpg,.jpeg,.png,.webp,.txt">';
        }
        echo field_error($name, $errors) . '</div>';
    }
    echo '</div>';
}

function render_line_inputs(array $actor, string $name, array $line, array $rows, array $errors): void
{
    $row = function (string $index, array $values) use ($actor, $name, $line): string {
        $html = '<tr>';
        foreach ($line['fields'] as $f) {
            $html .= '<td data-label="' . e($f['label']) . '">' . field_input($actor, $f, "lines[$name][$index][{$f['name']}]", "l-$name-$index-{$f['name']}", $values[$f['name']] ?? $f['default'] ?? '', false) . '</td>';
        }
        // Each cell is named for screen readers by its column.
        return preg_replace_callback('/<td data-label="([^"]*)">(.*?)(<select|<textarea|<input(?! type="hidden"))/s', fn ($m) => "<td data-label=\"$m[1]\">$m[2]$m[3] aria-label=\"$m[1]\"", $html . '</tr>');
    };
    echo '<fieldset><legend>' . e($line['label']) . '</legend>' . field_error("lines.$name", $errors) . '<div class="table-wrap table-' . (count($line['fields']) <= 3 ? 'few' : (count($line['fields']) <= 5 ? 'some' : 'lots')) . '"><table class="lines"><thead><tr>';
    foreach ($line['fields'] as $f) {
        echo '<th scope="col">' . e($f['label']) . '</th>';
    }
    echo '</tr></thead><tbody data-lines="' . e($name) . '">';
    $rows = array_values($rows);
    $blank = empty($line['prefilled']) ? max(1, 3 - count($rows)) : 0;
    foreach ([...$rows, ...array_fill(0, $blank, [])] as $i => $values) {
        echo $row((string) $i, $values);
    }
    echo '</tbody></table></div>';
    if (empty($line['prefilled'])) {
        echo '<template>' . $row('__i__', []) . '</template>' . button('Add a row', 'quiet', 'plus', ['type' => 'button', 'data-add-row' => $name, 'hidden' => true]) . ' <span class="hint">Rows left empty are ignored.</span>';
    }
    echo '</fieldset>';
}

/** Files chosen on the form become documents first, then the record points to them. */
function take_inline_uploads(array $actor, array $def, array $input): array
{
    foreach ($def['fields'] as $f) {
        $files = isset($f['upload']) ? uploaded_files($f['name'] . '__file') : [];
        if ($files) {
            $finance = $def['view'] === 'finance.view';
            $input[$f['name']] = store_document($actor, null, ['title' => $def['label'] . ' evidence: ' . safe_filename($files[0][1]), 'category' => $def['label'] === 'Expense' ? 'expense' : $f['upload'], 'visibility' => $finance ? 'finance' : 'officers', 'source_quality' => 'member_supplied',
                'meeting_id' => is_string($input['meeting_id'] ?? null) ? $input['meeting_id'] : ''], $files);
        }
    }
    return $input;
}

function render_record_form(array $actor, string $type, ?array $record, array $values, array $lines, ?AppError $error, string $key): void
{
    $def = record_type($type);
    $errors = $error->fields ?? [];
    $back = $record ? [record_title($type, $record), record_url($type, $record['public_id'])] : [$def['plural'], RECORD_PAGES[$type][0]];
    page_start($actor, ($record ? 'Change ' : 'Add ') . lcfirst($def['label']), $def['section'], $type, ['back' => $back, 'intro' => $def['intro'] ?? '']);
    error_summary($error, array_diff_key($errors, array_flip([...array_column($def['fields'], 'name'), ...array_map(fn ($n) => "lines.$n", array_keys($def['lines'] ?? []))])));
    echo '<section class="card"><form method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="idempotency_key" value="' . e($key) . '">' . ($record ? '<input type="hidden" name="row_version" value="' . e($values['row_version'] ?? $record['row_version']) . '">' : '');
    render_fields($actor, $def['fields'], $values, $errors);
    foreach ($def['lines'] ?? [] as $name => $line) {
        render_line_inputs($actor, $name, $line, $lines[$name] ?? [], $errors);
    }
    if ($type === 'statement') {
        echo '<div class="field"><label for="csv">or read the lines from a CSV file</label><p class="hint">Columns: Date, Description, Reference, Money out, Money in. The file replaces the lines above.</p><input id="csv" type="file" name="csv" accept=".csv,text/csv">' . field_error('csv', $errors) . '</div>';
    }
    echo '<div class="form-actions">' . button(has_workflow($def) ? 'Save draft' : 'Save', '', 'check') . link_button('Cancel', $back[1], 'quiet') . '</div></form></section>';
    page_end($actor, $def['section']);
}

/** Active members on the meeting day who have no attendance row yet. */
function with_expected_attendance(array $lines, string $day): array
{
    $have = array_column($lines, 'member_id');
    foreach (members_on($day, 'active') as $m) {
        if (!in_array($m['public_id'], $have, true)) {
            $lines[] = ['member_id' => $m['public_id']];
        }
    }
    return $lines;
}

// ---------------------------------------------------------------- one record

/** Shows, adds and changes one record, and runs its approval steps. */
function record_page(string $type, ?callable $panels = null, ?callable $handle = null, ?callable $prefill = null): void
{
    $actor = page_actor();
    $def = record_type($type);
    $id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
    $record = $id === '' ? null : load_record($actor, $type, $id);
    $editing = !$record || isset($_GET['edit']);
    if ($editing && (!empty($def['internal']) || !can($actor, $def['prepare']))) {
        throw new AppError(403, 'FORBIDDEN', 'Your role does not allow this.');
    }
    $error = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
            if ($action !== '' && $record) {
                $done = $handle ? $handle($actor, $record, $action) : null;
                if ($done === null) {
                    if ($action === 'reverse') {
                        $reversal = request_reversal($actor, $type, $id, $_POST);
                        flash('success', 'The reversal is waiting for someone else to approve it.');
                        redirect(record_url('reversal', $reversal));
                    }
                    if ($action === 'link') {
                        link_document($actor, is_string($_POST['document'] ?? null) ? $_POST['document'] : '', $type, $id);
                        $done = 'Document linked.';
                    } else {
                        act_on_record($actor, $type, $id, $action, clean_version($_POST), is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '');
                        $done = ['submit' => 'Submitted. Someone else must now review it.', 'withdraw' => 'Back to draft.', 'approve' => 'Approved.', 'reject' => 'Sent back with your reason.', 'publish' => 'Members can now read this.', 'unpublish' => 'Members can no longer read this.'][$action] ?? 'Done.';
                    }
                }
                flash('success', $done);
                redirect(record_url($type, $id));
            }
            if (!$editing) {
                throw new AppError(400, 'INVALID_REQUEST', 'The form was incomplete. Reload the page and try again.');
            }
            $_POST = take_inline_uploads($actor, $def, $_POST);
            if ($type === 'statement' && ($csv = csv_upload('csv')) !== null) {
                $_POST['lines']['lines'] = statement_csv_lines($csv);
            }
            $saved = save_record($actor, $type, $record['public_id'] ?? null, $_POST);
            flash('success', has_workflow($def) ? 'Draft saved. Submit it when it is ready for review.' : 'Saved.');
            redirect(record_url($type, $saved));
        } catch (AppError $e) {
            if ($e->status >= 500 || $e->status === 403 && !$record) {
                throw $e;
            }
            $error = $e;
            http_response_code($e->status);
        }
    }
    if ($editing) {
        if ($record && !record_actions($actor, $type, $record)['edit']) {
            throw new AppError(409, 'CONFLICT', 'This record can no longer be changed.');
        }
        $source = $record ?? ($prefill ? $prefill($actor) : []);
        $values = $source ? form_values($def['fields'], $source) : [];
        $lines = [];
        foreach ($def['lines'] ?? [] as $name => $line) {
            $lines[$name] = array_map(fn ($r) => form_values($line['fields'], $r), $source['lines'][$name] ?? []);
        }
        if (!$record && !$source) {
            $settings = group_settings();
            $values = $type === 'meeting' ? ['meeting_date' => next_usual_sitting($settings)->format('Y-m-d'), 'planned_time' => $settings['meeting_time'], 'venue' => $settings['default_venue'], 'state' => 'scheduled'] : [];
            foreach ($def['fields'] as $f) {
                $given = query_text(preg_replace('/_id$/', '', $f['name']));
                if ($given !== '') {
                    $values[$f['name']] = $given;
                }
            }
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $values = array_filter($_POST, 'is_string');
            foreach (is_array($_POST['lines'] ?? null) ? $_POST['lines'] : [] as $name => $rows) {
                $lines[$name] = array_map(fn ($r) => array_filter((array) $r, 'is_string'), array_slice((array) $rows, 0, 500));
            }
        }
        if ($type === 'meeting') {
            $lines['attendance'] = with_expected_attendance($lines['attendance'] ?? [], valid_date($values['meeting_date'] ?? '') ?? today());
        }
        $key = is_string($_POST['idempotency_key'] ?? null) && $error?->errorCode === 'VALIDATION_ERROR' ? $_POST['idempotency_key'] : bin2hex(random_bytes(16));
        render_record_form($actor, $type, $record, $values, $lines, $error, $key);
        return;
    }
    render_record($actor, $type, $record, $error, $panels);
}

function csv_upload(string $field): ?string
{
    $files = uploaded_files($field);
    if (!$files) {
        return null;
    }
    if (filesize($files[0][0]) > 2_000_000) {
        throw new AppError(413, 'TOO_LARGE', 'The CSV file can be at most 2 MB.');
    }
    return (string) file_get_contents($files[0][0]);
}

function render_record(array $actor, string $type, array $record, ?AppError $error, ?callable $panels): void
{
    $def = record_type($type);
    $actions = record_actions($actor, $type, $record);
    $full = can($actor, $def['view']);
    $url = record_url($type, $record['public_id']);
    page_start($actor, record_title($type, $record), $def['section'], $type, [
        'back' => [$def['plural'], RECORD_PAGES[$type][0]],
        'status' => has_workflow($def) ? status_badge($record['status']) . (empty($def['publish']) ? '' : ($record['published'] ? badge('Published to members', 'good') : badge('Officers only'))) : '',
        'actions' => $actions['edit'] && empty($def['internal']) ? link_button('Change', "$url&edit=1", 'quiet', 'pencil') : '',
    ]);
    error_summary($error, $error && $error->fields && !str_contains($error->getMessage(), (string) reset($error->fields)) ? $error->fields : []);
    $flags = json_decode($record['review_flags'] ?? '[]', true);
    if ($flags) {
        echo notice('info', '<p><strong>Needs attention</strong></p><ul>' . implode('', array_map(fn ($x) => '<li>' . e($x) . '</li>', $flags)) . '</ul>');
    }
    render_decisions($type, $record, $actions);
    $details = [];
    foreach ($def['fields'] as $f) {
        $document = $f['type'] === 'ref:document' ? visible_document($actor, $record[$f['name']]) : null;
        if ((!empty($f['private']) && !$full) || ($text = $document['label'] ?? show_field($f, $record[$f['name']])) === '') {
            continue;
        }
        $details[$f['label']] = isset($document['id']) ? '<a href="' . e(record_url('document', $document['id'])) . '">' . e($text) . '</a>' : nl2br(e($text));
    }
    echo card('Details', details_list($details));
    foreach ($def['lines'] ?? [] as $name => $line) {
        if ((empty($line['private']) || $full) && $record['lines'][$name]) {
            echo card($line['label'], record_lines_table($line, $record['lines'][$name]), '', 'card-table');
        }
    }
    if ($panels) {
        $panels($actor, $record, $actions);
    }
    echo '<div class="columns">';
    if ($full && $type !== 'import_batch') {
        render_linked_documents($actor, $type, $record);
    }
    if ($full && has_workflow($def) && ($history = record_history($type, $record))) {
        echo card('History', row_list(array_map(fn ($h) => [e(ucfirst($h['decision'])) . ($h['reason'] !== '' ? ': ' . e($h['reason']) : ''), e($h['name']) . '<br>' . e(local_time($h['decided_at']))], $history)));
    }
    echo '</div>';
    render_reversal($type, $record, $actions);
    page_end($actor, $def['section']);
}

/** The lines of a record, with a total under each money column. */
function record_lines_table(array $line, array $rows): string
{
    $right = fn (array $f) => in_array($f['type'], ['money', 'int'], true);
    $total = null;
    $money = array_filter($line['fields'], fn ($f) => $f['type'] === 'money' && $f['name'] !== 'share_value' && $f['name'] !== 'unit_amount');
    if ($money && count($rows) > 1) {
        $total = array_map(fn ($f, $i) => isset($money[$i]) ? e(show_money(sum_money(array_column($rows, $f['name'])))) : ($i === 0 ? 'Total' : ''), $line['fields'], array_keys($line['fields']));
    }
    return data_table(array_map(fn ($f) => [$f['label'], $right($f) ? 'number' : ($f['type'] === 'date' ? 'nowrap' : '')], $line['fields']),
        array_map(fn ($r) => array_map(fn ($f) => e(show_field($f, $r[$f['name']])), $line['fields']), $rows), ['caption' => $line['label'], 'total' => $total]);
}

function render_linked_documents(array $actor, string $type, array $record): void
{
    $documents = linked_documents($actor, $type, $record);
    $html = $documents ? row_list(array_map(fn ($d) => ['<a href="' . e(record_url('document', $d['public_id'])) . '">' . e("{$d['doc_code']} {$d['title']}") . '</a>'], $documents)) : '<p class="muted">None linked.</p>';
    if (can($actor, 'documents.upload')) {
        $html .= '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="action" value="link"><div class="field"><label for="link">Link a document</label>' . field_input($actor, ['name' => 'document', 'type' => 'ref:document'], 'document', 'link', '', false) . '</div>'
            . button('Link', 'quiet', 'link') . link_button('Upload', '/documents/upload.php' . ($type === 'meeting' ? '?meeting=' . rawurlencode($record['public_id']) : ''), 'quiet', 'upload') . '</form>';
    }
    echo card('Other documents', $html);
}

/** The steps this person can take now. record_actions() has already decided which they are. */
function render_decisions(string $type, array $record, array $actions): void
{
    $can = fn (string $action) => $actions[$action] ?? false;
    $version = csrf_field() . '<input type="hidden" name="row_version" value="' . e($record['row_version']) . '">';
    $step = fn (string $action, string $label, string $tone, string $icon, array $confirm = []) => $can($action)
        ? '<form method="post"' . attributes($confirm) . '>' . $version . button($label, $tone, $icon, ['name' => 'action', 'value' => $action]) . '</form>' : '';
    $title = record_title($type, $record);
    $html = $step('submit', 'Submit for review', '', 'send')
        . $step('approve', 'Approve', '', 'check', confirm_attributes('Approve this record?', "$title. Approve it only if it agrees with the evidence.", 'Approve'))
        . $step('withdraw', 'Take back to draft', 'quiet', 'undo-2')
        . $step('publish', 'Publish to members', '', 'users', confirm_attributes('Publish to members?', "Every member who can sign in will be able to read: $title.", 'Publish'))
        . $step('unpublish', 'Stop publishing', 'quiet', 'x');
    $html = $html === '' ? '' : '<div class="steps">' . $html . '</div>';
    if ($can('reject')) {
        $html .= disclosure('Send back for changes', '<form method="post" class="inline-form">' . $version . '<div class="field"><label for="reason">What needs to change</label><input id="reason" name="reason" maxlength="500" required></div>' . button('Send back', 'danger', 'undo-2', ['name' => 'action', 'value' => 'reject']) . '</form>');
    }
    if ($html === '' && ($record['status'] ?? '') === 'submitted') {
        $html = '<p class="muted">Waiting for a decision by someone who did not prepare it.</p>';
    }
    if ($html !== '') {
        echo card($can('approve') ? 'Your decision' : 'Next step', $html, '', $can('approve') || $can('submit') ? 'card-attention' : '');
    }
}

/** Asking for a reversal comes last on the page: it is for mistakes, not a usual step. */
function render_reversal(string $type, array $record, array $actions): void
{
    if (!($actions['reverse'] ?? false) || (record_type($type)['automatic'] ?? fn () => false)($record)) {
        return;
    }
    $confirm = confirm_attributes('Ask for a reversal?', record_title($type, $record) . '. Someone else must approve before anything changes.', 'Ask for reversal', true);
    echo card('If this record is wrong', disclosure('Reverse this record', '<p>The original stays visible. An opposite entry is made after someone else approves.</p><form method="post" class="inline-form"' . attributes($confirm) . '>' . csrf_field()
        . '<div class="field"><label for="reversal_date">Reversal date</label><input id="reversal_date" type="date" name="reversal_date" value="' . e(today()) . '" required></div><div class="field"><label for="rreason">Reason</label><input id="rreason" name="reason" maxlength="500" required></div>'
        . button('Ask for reversal', 'danger', 'undo-2', ['name' => 'action', 'value' => 'reverse']) . '</form>'));
}
