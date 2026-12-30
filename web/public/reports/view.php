<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor();
$key = query_text('report');
$definition = reports_for($actor)[$key] ?? throw new AppError(403, 'FORBIDDEN', 'Your role does not allow this report.');
$input = array_filter(['from' => query_text('from'), 'to' => query_text('to'), 'member' => query_text('member'), 'round' => query_text('round')]);
$format = query_text('format');
if ($format !== '') {
    [$content, $mime, $name] = export_report($actor, $key, $input, $format);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header("Content-Type: $mime");
    header("Content-Disposition: attachment; filename=\"$name\"");
    header('Content-Length: ' . strlen($content));
    echo $content;
    exit;
}
$report = null;
$problem = null;
try {
    $report = build_report($actor, $key, $input);
} catch (ValidationError $e) {
    $problem = $e->getMessage();
}
$downloads = '';
foreach ($report ? ['pdf' => 'PDF', 'csv' => 'CSV', 'docx' => 'Word'] : [] as $f => $label) {
    $downloads .= '<a class="button button-quiet" href="?' . e(http_build_query(['report' => $key] + $input + ['format' => $f])) . '" aria-label="Save as ' . $label . '">' . icon('download') . '<span>' . $label . '</span></a>';
}
page_start($actor, $report['title'] ?? $definition[0], 'reports', 'reports', ['back' => ['Reports', '/reports/index.php'], 'intro' => $report ? "{$report['group']}. {$report['period']}. Amounts in {$report['currency']}." : $definition[3], 'actions' => $downloads]);

$fields = '';
foreach ($definition[2] as $name) {
    $value = $input[$name] ?? ['from' => substr(today(), 0, 4) . '-01-01', 'to' => today()][$name] ?? '';
    if ($name === 'member' && can($actor, 'finance.view')) {
        $fields .= '<div class="field"><label for="member">Member</label>' . field_input($actor, ['name' => 'member', 'type' => 'ref:member'], 'member', 'member', $value, false) . '</div>';
    } elseif ($name === 'round') {
        $rounds = array_map(fn ($r) => [$r['public_id'], record_title('cash_round', $r)], list_records($actor, 'cash_round', [], 1, 100)['items']);
        $fields .= select_field('round', 'Cash round', ['' => ''] + array_column($rounds, 1, 0), $value);
    } elseif ($name === 'from' || $name === 'to') {
        $fields .= filter_field($name, $name === 'from' ? 'From' : 'Up to', $value);
    }
}
if ($fields !== '') {
    echo filter_bar('<input type="hidden" name="report" value="' . e($key) . '">' . $fields, false, '', 'Show');
}
if ($problem) {
    echo notice('info', '<p>' . e($problem) . '</p>');
} else {
    foreach ($report['sections'] as $s) {
        $columns = array_map(fn ($c) => [$c['label'] . ($c['type'] === 'money' ? " ({$report['currency']})" : ''), in_array($c['type'], ['money', 'number'], true) ? 'number' : ($c['type'] === 'date' ? 'nowrap' : '')], $s['columns']);
        $cells = fn (array $row) => array_map(fn ($c, $v) => e(report_cell($v, $c['type'])), $s['columns'], $row);
        echo card($s['heading'], $s['rows'] ? data_table($columns, array_map($cells, $s['rows']), ['caption' => $s['heading'], 'total' => $s['totals'] ? $cells($s['totals']) : null]) : '<p class="muted">Nothing recorded for this period.</p>', '', $s['rows'] ? 'card-table report' : 'report');
    }
    echo $report['notes'] ? '<div class="muted">' . implode('<br>', array_map('e', $report['notes'])) . '</div>' : '';
}
page_end($actor, 'reports');
