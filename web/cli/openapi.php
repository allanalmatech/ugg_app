<?php
declare(strict_types=1);
require __DIR__ . '/_cli.php';

// Writes docs/openapi.json from the routes and record definitions. --check only compares.
const SPECIAL = [
    'GET /dashboard' => 'Overview, limited to what the caller may see', 'GET /approvals' => 'Submitted records the caller may decide on. Their own work is left out', 'GET /notifications' => 'Notices, newest first', 'POST /notifications/read' => 'Mark all notices read',
    'GET /search' => 'Search everything the caller may see (q)', 'GET /definitions' => 'Labels, choices and columns of the records the caller may open', 'GET /forms/{type}' => 'Fields, choices and rules for entering a kind of record, or "document"', 'GET /position' => 'One balance per account on a day (date)', 'GET /obligations' => 'What is owed. Members get only their own (member, open=1)',
    'GET /recipient-records' => 'Recipients in approved cash rounds', 'GET /members/me' => "The caller's own member record", 'GET /members/{id}/statement' => 'Assessed, received, applied and outstanding (date_from, date_to)', 'GET /meetings/{id}/attendance' => 'Attendance and the version to send back', 'PATCH /meetings/{id}/attendance' => 'Replace attendance (row_version, attendance)',
    'POST /accounts/suggested' => 'Add the suggested accounts as drafts', 'POST /accounts/{id}/active' => 'Open or close an account (active, row_version)', 'GET /reconciliations/{id}/comparison' => 'Statement and journal side by side', 'POST /reconciliations/{id}/changes' => 'change: auto, match (statement_line, ledger_line), unmatch (match_id) or explain (statement_line, explanation)',
    'GET /imports/{id}/rows' => 'Rows of an import with the original text and problems', 'POST /imports/{id}/rows' => 'Read rows from CSV text (csv). Nothing is saved as a record', 'PATCH /imports/{id}/rows/{row}' => 'Correct and mark a row (state: verified, excluded or needs_review; data)',
    'GET /documents' => 'Documents the caller may see (q, category, ocr=needs_review)', 'POST /documents' => 'Upload one file, or several pictures of one document in page order', 'GET /documents/{id}' => 'Details, versions and approved text', 'PATCH /documents/{id}' => 'Change details (row_version and fields)', 'POST /documents/{id}/versions' => 'Add a version. Earlier ones are kept',
    'GET /documents/{id}/download' => 'The original file, or a picture of a page with preview=1 (version, page)', 'POST /documents/{id}/notes' => 'Add a comment (text)', 'POST /documents/{id}/links' => 'Link to a record (record_type, record_id)', 'GET /documents/{id}/ocr' => 'Reading state and raw text', 'POST /documents/{id}/ocr' => 'Read a failed document again',
    'GET /documents/{id}/transcriptions' => 'Current text and its history', 'POST /documents/{id}/transcriptions' => 'Save checked text (text, base_revision, approve)', 'GET /reports' => 'Reports the caller may open', 'GET /reports/{key}' => 'A report as JSON, or a file with format=pdf, csv or docx (from, to, member, round)',
    'GET /audit' => 'Audit history (action, date_from, date_to)', 'GET /settings' => 'Group settings', 'PATCH /settings' => 'Change group settings (row_version)',
];
$envelope = fn (array $data) => ['200' => ['description' => 'Done', 'content' => ['application/json' => ['schema' => ['allOf' => [['$ref' => '#/components/schemas/Envelope'], ['type' => 'object', 'properties' => ['data' => $data]]]]]]], 'default' => ['$ref' => '#/components/responses/Error']];
$ref = fn (string $name) => ['$ref' => "#/components/schemas/$name"];
$list = fn (array $item) => ['type' => 'object', 'required' => ['items', 'page', 'page_size', 'total', 'pages'], 'properties' => ['items' => ['type' => 'array', 'items' => $item], 'page' => ['type' => 'integer'], 'page_size' => ['type' => 'integer'], 'total' => ['type' => 'integer'], 'pages' => ['type' => 'integer']]];
$body = fn (array $schema, string $type = 'application/json') => ['required' => true, 'content' => [$type => ['schema' => $schema]]];
$field = function (array $f, bool $input) use ($ref): array {
    $base = match (true) {
        str_starts_with($f['type'], 'ref:') => $input ? ['type' => 'string', 'description' => 'Id of a ' . str_replace('_', ' ', substr($f['type'], 4))] : $ref('Reference'),
        $f['type'] === 'money' => ['type' => 'string', 'examples' => ['330000.00']], $f['type'] === 'date' => ['type' => 'string', 'format' => 'date'], $f['type'] === 'time' => ['type' => 'string', 'examples' => ['18:00']],
        $f['type'] === 'int' => ['type' => 'integer'], $f['type'] === 'bool' => ['type' => 'boolean'], $f['type'] === 'select' => ['type' => 'string', 'enum' => array_map('strval', array_keys($f['options']))], default => ['type' => 'string'] + (isset($f['max']) && $input ? ['maxLength' => $f['max']] : []),
    };
    $base = !empty($f['required']) || in_array($f['type'], ['text', 'textarea', 'bool'], true) ? $base : ['oneOf' => [$base, ['type' => 'null']]];
    return ['title' => $f['label']] + $base;
};
$object = fn (array $fields, bool $input) => ['type' => 'object', 'properties' => array_combine(array_column($fields, 'name'), array_map(fn ($f) => $field($f, $input), $fields))];
$studly = fn (string $type) => str_replace(' ', '', ucwords(str_replace('_', ' ', $type)));

$spec = json_decode(file_get_contents(__DIR__ . '/openapi-base.json'), true);
$schemas = &$spec['components']['schemas'];
$schemas['Reference'] = ['type' => ['object', 'null'], 'properties' => ['id' => ['type' => ['string', 'null']], 'label' => ['type' => 'string']]];
$schemas['Decision'] = ['type' => 'object', 'required' => ['action', 'row_version'], 'properties' => ['action' => ['enum' => ['submit', 'withdraw', 'approve', 'reject', 'publish', 'unpublish']], 'row_version' => ['type' => 'integer'], 'reason' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Needed to reject']]];
$schemas['ReversalRequest'] = ['type' => 'object', 'required' => ['reversal_date', 'reason'], 'properties' => ['reversal_date' => ['type' => 'string', 'format' => 'date'], 'reason' => ['type' => 'string', 'maxLength' => 500]]];
$schemas['DocumentUpload'] = array_merge_recursive($object(document_fields(['permissions' => ['finance.view', 'governance.publish']]), true), ['properties' => ['idempotency_key' => ['type' => 'string'], 'files[]' => ['type' => 'array', 'items' => ['type' => 'string', 'contentMediaType' => 'application/octet-stream']]], 'required' => ['title', 'category', 'visibility', 'files[]']]);
foreach (API_RESOURCES as $type) {
    $def = record_type($type);
    $in = $object($def['fields'], true);
    $out = $object($def['fields'], false);
    foreach ($def['lines'] ?? [] as $name => $line) {
        $in['properties']['lines']['type'] = $out['properties']['lines']['type'] = 'object';
        $in['properties']['lines']['properties'][$name] = ['type' => 'array', 'items' => $object($line['fields'], true)];
        $out['properties']['lines']['properties'][$name] = ['type' => 'array', 'items' => $object($line['fields'], false)];
    }
    $in['properties'] += ['idempotency_key' => ['type' => 'string', 'description' => 'For POST. Repeating a request with the same key returns the first result'], 'row_version' => ['type' => 'integer', 'description' => 'For PATCH. The version that was read']];
    $out['properties'] = ['id' => ['type' => 'string'], 'type' => ['const' => $type], 'title' => ['type' => 'string'], 'row_version' => ['type' => 'integer']] + (has_workflow($def) ? ['status' => ['enum' => array_keys(STATUS_LABELS)]] : []) + (isset($def['number']) ? [$def['number'][0] => ['type' => 'string']] : []) + $out['properties']
        + ['actions' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'What the caller may do now. Only when one record is read']];
    $schemas[$studly($type) . 'Input'] = $in;
    $schemas[$studly($type)] = $out;
}
foreach (array_keys(api_routes()) as $route) {
    [$method, $path] = explode(' ', $route);
    $resource = API_RESOURCES[explode('/', $path)[1]] ?? null;
    $def = $resource ? record_type($resource) : null;
    $name = $resource ? $studly($resource) : '';
    $tail = $resource ? substr($path, strlen('/' . explode('/', $path)[1])) : '';
    $op = match (true) {
        isset(SPECIAL[$route]) => ['summary' => SPECIAL[$route], 'responses' => $path === '/dashboard' ? $envelope($ref('Dashboard')) : $envelope(['type' => 'object'])] + ($method === 'GET' || $route === 'POST /notifications/read' ? [] : ['requestBody' => $body(['type' => 'object'])]),
        $method === 'GET' && $tail === '' => ['summary' => "List: {$def['plural']}", 'description' => "Needs {$def['view']}" . (isset($def['scope']) ? ', or own.view for a limited list' : ''), 'responses' => $envelope($list($ref($name)))],
        $method === 'GET' => ['summary' => "Read: {$def['label']}", 'responses' => $envelope($ref($name))],
        $method === 'POST' && $tail === '' => ['summary' => "Add: {$def['label']}", 'description' => "Needs {$def['prepare']}", 'requestBody' => $body($ref($name . 'Input')), 'responses' => $envelope($ref($name))],
        $method === 'PATCH' => ['summary' => "Change: {$def['label']}", 'description' => "Needs {$def['prepare']}. Fields left out keep their value", 'requestBody' => $body($ref($name . 'Input')), 'responses' => $envelope($ref($name))],
        str_ends_with($path, '/decisions') => ['summary' => "Submit or decide: {$def['label']}", 'description' => "Approving needs {$def['approve']} and is refused to anyone who took part in preparing the record", 'requestBody' => $body($ref('Decision')), 'responses' => $envelope($ref($name))],
        str_ends_with($path, '/reversal') => ['summary' => "Ask to reverse: {$def['label']}", 'requestBody' => $body($ref('ReversalRequest')), 'responses' => $envelope($ref('Reversal'))],
        default => throw new RuntimeException("Describe $route in SPECIAL."),
    };
    if (in_array($route, ['POST /documents', 'POST /documents/{id}/versions'], true)) {
        $op['requestBody'] = $body($ref('DocumentUpload'), 'multipart/form-data');
    }
    preg_match_all('/\{(\w+)\}/', $path, $m);
    $op['parameters'] = array_map(fn ($p) => ['name' => $p, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']], $m[1]);
    if ($method === 'GET' && $tail === '' && $def) {
        foreach (['page' => 'integer', 'page_size' => 'integer', 'q' => 'string', 'status' => 'string', 'date_from' => 'string', 'date_to' => 'string', 'sort' => 'string', ...array_fill_keys(array_map(fn ($c) => substr($c, 0, -3), array_keys($def['filters'] ?? [])), 'string')] as $p => $t) {
            $op['parameters'][] = ['name' => $p, 'in' => 'query', 'schema' => ['type' => $t] + ($p === 'page_size' ? ['maximum' => 100] : [])] + ($p === 'sort' ? ['description' => 'A leading minus sorts downwards. One of: ' . implode(', ', $def['columns'])] : []);
        }
    }
    $spec['paths'][$path][strtolower($method)] = array_filter($op, fn ($v) => $v !== []);
}
$text = json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
$file = UGG_ROOT . '/docs/openapi.json';
if (in_array('--check', $argv, true)) {
    $same = is_file($file) && file_get_contents($file) === $text;
    echo $same ? "docs/openapi.json is current.\n" : "docs/openapi.json is out of date. Run: php web/cli/openapi.php\n";
    exit($same ? 0 : 1);
}
file_put_contents($file, $text);
echo count($spec['paths']) . " addresses written to docs/openapi.json.\n";
