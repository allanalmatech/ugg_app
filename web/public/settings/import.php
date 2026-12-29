<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('import_batch', function (array $actor, array $record, array $actions): void {
    $kind = $record['import_type'];
    $rows = rows('SELECT * FROM import_rows WHERE batch_id = ? ORDER BY source_row', [$record['id']]);
    if (!$rows) {
        if ($actions['edit']) {
            echo '<section class="card"><h2>Add the rows</h2><p>Type the source into a spreadsheet with these columns and save it as CSV. Nothing is recorded until every row is checked and another officer approves.</p><dl class="details">';
            foreach (IMPORT_COLUMNS[$kind] + ['page' => 'Page of the source', 'estimated' => 'yes when the figure is an estimate'] as $column => $meaning) {
                echo '<dt><code>' . e($column) . '</code></dt><dd>' . e($meaning) . '</dd>';
            }
            echo '</dl><form method="post" enctype="multipart/form-data" class="filters">' . csrf_field() . '<div class="field"><label for="csv">CSV file</label><input id="csv" type="file" name="csv" accept=".csv,text/csv" required></div><button class="button" name="action" value="rows">Read the file</button></form></section>';
        }
        return;
    }
    $states = array_count_values(array_column($rows, 'row_state'));
    echo '<section class="card"><h2>Rows</h2><p>' . ($states['verified'] ?? 0) . ' checked, ' . ($states['needs_review'] ?? 0) . ' to check, ' . ($states['excluded'] ?? 0) . ' left out</p></section>';
    foreach ($rows as $row) {
        $data = json_decode($row['reviewed_data'], true);
        $raw = json_decode($row['raw_data'], true);
        $problems = json_decode($row['problems'], true);
        echo '<section class="card" id="row-' . e($row['source_row']) . '"><h2>Row ' . e($row['source_row']) . ' ' . badge(['needs_review' => 'To check', 'verified' => 'Checked', 'excluded' => 'Left out'][$row['row_state']], ['needs_review' => 'warn', 'verified' => 'good', 'excluded' => 'neutral'][$row['row_state']]) . '</h2>'
            . ($problems ? '<p class="field-error">' . e(implode(' ', $problems)) . '</p>' : '');
        if ($actions['edit']) {
            echo '<form method="post">' . csrf_field() . '<input type="hidden" name="row" value="' . e($row['source_row']) . '"><div class="form-grid">';
            foreach ($data as $column => $value) {
                $fid = "r{$row['source_row']}-$column";
                echo '<div class="field"><label for="' . e($fid) . '">' . e($column) . '</label><input id="' . e($fid) . '" name="data[' . e($column) . ']" value="' . e($value) . '">' . ($raw[$column] !== $value ? '<p class="hint">Source: ' . e($raw[$column] === '' ? 'empty' : $raw[$column]) . '</p>' : '') . '</div>';
            }
            echo '</div><button class="button" name="action" value="verified">Agrees with the source</button> <button class="button button-quiet" name="action" value="excluded">Leave out</button></form>';
        } else {
            echo '<p>' . e(implode(', ', array_map(fn ($k, $v) => "$k: $v", array_keys(array_filter($data, 'strlen')), array_filter($data, 'strlen')))) . '</p>' . ($row['result_public_id'] ? '<a href="' . e(record_url(IMPORT_RECORD[$kind], $row['result_public_id'])) . '">Open the record</a>' : '');
        }
        echo '</section>';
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
