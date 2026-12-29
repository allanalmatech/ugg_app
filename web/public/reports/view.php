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
page_start($actor, $report['title'] ?? $definition[0], 'reports', 'reports');
echo '<form method="get" class="toolbar no-print"><div class="filters"><input type="hidden" name="report" value="' . e($key) . '">';
foreach ($definition[2] as $name) {
    if ($name === 'member' && !can($actor, 'finance.view')) {
        continue;
    }
    [$label, $type] = ['from' => ['From', 'date'], 'to' => ['Up to', 'date'], 'member' => ['Member', 'ref:member'], 'round' => ['Cash round', 'round']][$name];
    $value = $input[$name] ?? ['from' => substr(today(), 0, 4) . '-01-01', 'to' => today()][$name] ?? '';
    echo "<div class=\"field\"><label for=\"$name\">$label</label>";
    if ($type === 'round') {
        echo '<select id="round" name="round"><option value=""></option>';
        foreach (list_records($actor, 'cash_round', [], 1, 100)['items'] as $r) {
            echo '<option value="' . e($r['public_id']) . '"' . ($r['public_id'] === $value ? ' selected' : '') . '>' . e(record_title('cash_round', $r)) . '</option>';
        }
        echo '</select>';
    } else {
        echo field_input($actor, ['name' => $name, 'type' => $type], $name, $name, $value, false);
    }
    echo '</div>';
}
echo ($definition[2] ? '<button class="button button-quiet">Show</button>' : '') . '</div>';
if ($report) {
    echo '<div class="filters">';
    foreach (['pdf' => 'PDF', 'csv' => 'CSV', 'docx' => 'Word'] as $f => $label) {
        echo "<button class=\"button button-quiet\" name=\"format\" value=\"$f\">$label</button>";
    }
    echo '</div>';
}
echo '</form>';
if ($problem) {
    echo '<div class="notice notice-info">' . e($problem) . '</div>';
} else {
    echo '<section class="card report"><p>' . e("{$report['group']}. {$report['period']}. Amounts in {$report['currency']}.") . '</p>' . report_tables_html($report) . '<div class="muted">' . implode('<br>', array_map('e', $report['notes'])) . '</div></section>';
}
page_end($actor, 'reports');
