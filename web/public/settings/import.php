<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('import_batch', function (array $actor, array $record, array $actions): void {
    $kind = $record['import_type'];
    $rows = rows('SELECT * FROM import_rows WHERE batch_id = ? ORDER BY source_row', [$record['id']]);
    if (!$rows) {
        if ($actions['edit']) {
            $columns = [];
            foreach (IMPORT_COLUMNS[$kind] + ['page' => 'Page of the source', 'estimated' => 'yes when the figure is an estimate'] as $column => $meaning) {
                $columns[$column] = e($meaning);
            }
            echo card('Add the rows', '<p>Type the source into a spreadsheet with these columns and save it as CSV. Nothing is recorded until every row is checked and another officer approves.</p>' . details_list($columns)
                . '<form method="post" enctype="multipart/form-data" class="inline-form">' . csrf_field() . '<div class="field"><label for="csv">CSV file</label><input id="csv" type="file" name="csv" accept=".csv,text/csv" required></div>' . button('Read the file', '', 'upload', ['name' => 'action', 'value' => 'rows']) . '</form>');
        }
        return;
    }
    $states = array_count_values(array_column($rows, 'row_state'));
    echo '<div class="stats">' . stat_card('Checked', (string) ($states['verified'] ?? 0), '', 'circle-check') . stat_card('To check', (string) ($states['needs_review'] ?? 0), '', 'clock') . stat_card('Left out', (string) ($states['excluded'] ?? 0), '', 'x') . '</div>';
    foreach ($rows as $row) {
        $data = json_decode($row['reviewed_data'], true);
        $raw = json_decode($row['raw_data'], true);
        $problems = json_decode($row['problems'], true);
        $html = $problems ? '<p class="field-error">' . e(implode(' ', $problems)) . '</p>' : '';
        if ($actions['edit']) {
            $html .= '<form method="post">' . csrf_field() . '<input type="hidden" name="row" value="' . e($row['source_row']) . '"><div class="form-grid">';
            foreach ($data as $column => $value) {
                $fid = "r{$row['source_row']}-$column";
                $html .= '<div class="field"><label for="' . e($fid) . '">' . e(ucfirst(str_replace('_', ' ', $column))) . '</label><input id="' . e($fid) . '" name="data[' . e($column) . ']" value="' . e($value) . '">' . ($raw[$column] !== $value ? '<p class="hint">Source: ' . e($raw[$column] === '' ? 'empty' : $raw[$column]) . '</p>' : '') . '</div>';
            }
            $html .= '</div><div class="form-actions">' . button('Agrees with the source', '', 'check', ['name' => 'action', 'value' => 'verified']) . button('Leave out', 'quiet', 'x', ['name' => 'action', 'value' => 'excluded']) . '</div></form>';
        } else {
            $filled = array_filter($data, 'strlen');
            $html .= '<p>' . e(implode(', ', array_map(fn ($k, $v) => "$k: $v", array_keys($filled), $filled))) . '</p>' . ($row['result_public_id'] ? '<a href="' . e(record_url(IMPORT_RECORD[$kind], $row['result_public_id'])) . '">Open the record</a>' : '');
        }
        echo card('Row ' . $row['source_row'], $html, badge(['needs_review' => 'To check', 'verified' => 'Checked', 'excluded' => 'Left out'][$row['row_state']], ['needs_review' => 'warn', 'verified' => 'good', 'excluded' => 'neutral'][$row['row_state']]));
    }
}, function (array $actor, array $record, string $action): ?string {
    if ($action === 'rows') {
        return import_rows_from_csv($actor, $record['public_id'], csv_upload('csv') ?? throw new ValidationError(['csv' => 'Choose a file.'], 'Choose a file.')) . ' rows read. Check each one against the source.';
    }
    if (!in_array($action, ['verified', 'excluded'], true)) {
        return null;
    }
    $row = (int) ($_POST['row'] ?? 0);
    $problems = review_import_row($actor, $record['public_id'], $row, $action, is_array($_POST['data'] ?? null) ? $_POST['data'] : []);
    if ($problems) {
        throw new ValidationError(['row' => implode(' ', $problems)], "Row $row was saved but still has a problem.");
    }
    return "Row $row saved.";
});
