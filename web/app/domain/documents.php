<?php
declare(strict_types=1);

const DOCUMENT_CATEGORIES = ['minutes' => 'Minutes', 'receipt' => 'Receipt', 'bank_statement' => 'Bank statement', 'unit_trust_statement' => 'Unit trust statement', 'contribution_sheet' => 'Contribution sheet', 'membership_decision' => 'Membership decision',
    'expense' => 'Expense', 'constitution' => 'Constitution', 'activity_picture' => 'Activity picture', 'other' => 'Other'];
const DOCUMENT_VISIBILITY = ['officers' => 'Officers', 'finance' => 'Finance officers only', 'member' => 'One member and finance officers', 'members' => 'All members'];
const MAX_FILE_BYTES = 20 * 1024 * 1024;
const MAX_BATCH_BYTES = 100 * 1024 * 1024;
const MAX_PAGES = 200;
const FILE_TYPES = [
    'pdf' => ['application/pdf'], 'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
    'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'webp' => ['image/webp'], 'txt' => ['text/plain'],
];
const STORED_MIME = ['pdf' => 'application/pdf', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'txt' => 'text/plain'];

/** SQL limiting documents (alias t) to those the actor may see. */
function document_scope(array $actor): array
{
    $any = ['1 = 0'];
    $params = [];
    if (can($actor, 'documents.view')) {
        $any[] = "t.visibility IN ('officers', 'members')";
    }
    if (can($actor, 'finance.view')) {
        $any[] = "t.visibility IN ('finance', 'member')";
    }
    if (can($actor, 'own.view')) {
        $any[] = "t.visibility = 'members' OR (t.visibility = 'member' AND t.member_id = ?)";
        $params[] = $actor['member_id'] ?? 0;
    }
    return ['(' . implode(' OR ', $any) . ')', $params];
}

function load_document(array $actor, string $publicId, bool $forUpdate = false): array
{
    [$where, $params] = document_scope($actor);
    return row("SELECT t.* FROM documents t WHERE t.public_id = ? AND $where" . ($forUpdate ? ' FOR UPDATE' : ''), [$publicId, ...$params])
        ?? throw new AppError(404, 'NOT_FOUND', 'This document does not exist, or you may not see it.');
}

/** Choices for "Who can see it". Showing a document to every member needs the right to publish. */
function visibility_choices(array $actor, ?string $current = null): array
{
    $needs = ['finance' => 'finance.view', 'member' => 'finance.view', 'members' => 'governance.publish'];
    return array_filter(DOCUMENT_VISIBILITY, fn ($v) => $v === $current || !isset($needs[$v]) || can($actor, $needs[$v]), ARRAY_FILTER_USE_KEY);
}

function document_fields(array $actor, ?string $visibility = null): array
{
    $f = fn (string $name, string $label, string $type, array $more = []) => ['name' => $name, 'label' => $label, 'type' => $type] + $more;
    return [$f('title', 'Title', 'text', ['required' => true]), $f('category', 'Kind of document', 'select', ['required' => true, 'options' => DOCUMENT_CATEGORIES]), $f('document_date', 'Date on the document', 'date', ['past' => true]), $f('meeting_id', 'Meeting', 'ref:meeting'),
        $f('visibility', 'Who can see it', 'select', ['required' => true, 'options' => visibility_choices($actor, $visibility)]), $f('member_id', 'Member it belongs to', 'ref:member'), $f('source_quality', 'Where it comes from', 'select', ['required' => true, 'default' => 'unverified', 'options' => SOURCE_QUALITY]), $f('notes', 'Notes', 'textarea', ['max' => 5000])];
}

function clean_document(array $actor, array $input, ?array $old): array
{
    $errors = [];
    $values = [];
    foreach (document_fields($actor, $old['visibility'] ?? null) as $field) {
        $name = $field['name'];
        $values[$name] = $old && !array_key_exists($name, $input) ? $old[$name] : clean_field($actor, $field, $input[$name] ?? $field['default'] ?? null, $old[$name] ?? null, $errors, $name);
    }
    if ($values['visibility'] === 'member' && $values['member_id'] === null) {
        $errors['member_id'] ??= 'Choose the member.';
    }
    if (isset($errors['visibility'], DOCUMENT_VISIBILITY[$input['visibility'] ?? ''])) {
        $errors['visibility'] = $input['visibility'] === 'members' ? 'Only someone who may publish can show a document to all members. File it for officers and ask the Chairman.' : 'Only finance officers can use this choice.';
    }
    if ($errors) {
        throw new ValidationError($errors, 'The document was not saved. Check the marked fields.');
    }
    return $values;
}

/** Turns PHP's upload array for one field into a list of [temporary path, name]. */
function uploaded_files(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f) {
        return [];
    }
    $files = [];
    foreach ((array) $f['name'] as $i => $name) {
        $error = ((array) $f['error'])[$i];
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new AppError(413, 'TOO_LARGE', 'Each file can be at most 20 MB.');
        }
        $path = ((array) $f['tmp_name'])[$i];
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($path)) {
            throw new AppError(400, 'INVALID_REQUEST', 'The upload was interrupted. Try again.');
        }
        $files[] = [$path, (string) $name];
    }
    return $files;
}

function safe_filename(string $name): string
{
    $name = mb_check_encoding($name, 'UTF-8') ? $name : 'file';
    $name = preg_replace('/[^\p{L}\p{N}._ ()-]+/u', '_', basename(str_replace('\\', '/', $name)));
    return ltrim(mb_substr($name, -180), '. ') ?: 'file';
}

/** Checks the content, not just the name. Returns the extension or throws. */
function inspect_file(string $path, string $name): string
{
    $bad = fn (string $why) => new ValidationError(['files' => safe_filename($name) . ": $why"], 'The file was not accepted.');
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!isset(FILE_TYPES[$extension])) {
        throw $bad('use PDF, DOCX, JPG, PNG, WEBP or TXT.');
    }
    $size = filesize($path);
    if ($size === 0) {
        throw $bad('the file is empty.');
    }
    if ($size > MAX_FILE_BYTES) {
        throw new AppError(413, 'TOO_LARGE', 'Each file can be at most 20 MB.');
    }
    if (!in_array((new finfo(FILEINFO_MIME_TYPE))->file($path), FILE_TYPES[$extension], true)) {
        throw $bad('the content does not match the file type.');
    }
    if ($extension === 'pdf' && !str_starts_with((string) file_get_contents($path, length: 5), '%PDF-')) {
        throw $bad('this is not a PDF.');
    }
    if (str_starts_with(STORED_MIME[$extension], 'image/')) {
        $info = @getimagesize($path);
        if (!$info || $info['mime'] !== STORED_MIME[$extension] || $info[0] * $info[1] > 60_000_000) {
            throw $bad('the picture is damaged or too large.');
        }
    }
    if ($extension === 'txt') {
        $text = file_get_contents($path);
        if (!mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            throw $bad('save it as UTF-8 text.');
        }
    }
    if ($extension === 'docx' && ($why = docx_problem($path))) {
        throw $bad($why);
    }
    $scanner = config('VIRUS_SCAN_COMMAND', '');
    if ($scanner !== '') {
        [$code] = run_limited([...explode(' ', $scanner), $path], 60, 4096);
        if ($code !== 0) {
            throw $bad($code === 1 ? 'the virus scanner rejected it.' : 'the virus scanner is not working, so nothing can be uploaded now.');
        }
    }
    return $extension;
}

/** Refuses archives that are damaged, hide paths, contain macros or unpack to an unreasonable size. */
function docx_problem(string $path): ?string
{
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::RDONLY) !== true) {
        return 'this is not a Word document.';
    }
    try {
        $total = 0;
        if ($zip->numFiles > 2000) {
            return 'the document has too many parts.';
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            $total += $entry['size'];
            if (preg_match('#(^|[\\\\/])\.\.([\\\\/]|$)|^[\\\\/]|^[A-Za-z]:|\0#', $entry['name'])) {
                return 'the document contains unsafe paths.';
            }
            if (preg_match('/vbaProject|\.(exe|dll|js|vbs|bat|cmd|ps1|php)$/i', $entry['name'])) {
                return 'documents with macros or programs are not accepted.';
            }
            if ($total > 200 * 1024 * 1024 || ($entry['size'] > 10 * 1024 * 1024 && $entry['size'] > 100 * max(1, $entry['comp_size']))) {
                return 'the document unpacks to an unreasonable size.';
            }
        }
        return $zip->locateName('[Content_Types].xml') === false || $zip->locateName('word/document.xml') === false ? 'this is not a Word document.' : null;
    } finally {
        $zip->close();
    }
}

function document_path(string $key): string
{
    if (!preg_match('/^[0-9a-f]{64}$/', $key)) {
        throw new RuntimeException('Invalid storage key.');
    }
    return UGG_STORAGE . '/private/documents/' . substr($key, 0, 2) . "/$key";
}

/**
 * Stores files as a new document, or as a new version of one. Several files are allowed only
 * for photographs of one document, in page order. Originals are never changed afterwards.
 * @param list<array{0:string,1:string}> $files temporary path and original name
 */
function store_document(array $actor, ?string $publicId, array $input, array $files): string
{
    require_permission($actor, 'documents.upload');
    if (!$files) {
        throw new ValidationError(['files' => 'Choose a file.'], 'Choose a file.');
    }
    if (count($files) > 30 || array_sum(array_map(fn ($f) => filesize($f[0]), $files)) > MAX_BATCH_BYTES) {
        throw new AppError(413, 'TOO_LARGE', 'Send at most 30 pictures and 100 MB at a time.');
    }
    $checked = [];
    foreach ($files as [$path, $name]) {
        $extension = inspect_file($path, $name);
        $checked[] = ['path' => $path, 'name' => safe_filename($name), 'mime' => STORED_MIME[$extension], 'size' => filesize($path), 'sha' => hash_file('sha256', $path), 'key' => bin2hex(random_bytes(32))];
    }
    if (count($checked) > 1 && array_filter($checked, fn ($c) => !str_starts_with($c['mime'], 'image/'))) {
        throw new ValidationError(['files' => 'Several files can be sent together only when they are pictures of one document.'], 'The files were not accepted.');
    }
    if (count(array_unique(array_column($checked, 'sha'))) < count($checked)) {
        throw new ValidationError(['files' => 'The same picture was chosen twice.'], 'The files were not accepted.');
    }
    $key = idempotency_key($input);
    $hash = hash('sha256', json_encode([$publicId, array_column($checked, 'sha')]));
    $stored = [];
    try {
        return transaction(function () use ($actor, $publicId, $input, $checked, $key, $hash, &$stored) {
            lock_ledger();
            if ($key !== null && ($done = idempotent_result($actor, $key, 'document', $hash))) {
                return $done;
            }
            foreach ($checked as $c) {
                $same = row('SELECT d.doc_code, d.public_id FROM document_files f JOIN document_versions v ON v.id = f.version_id JOIN documents d ON d.id = v.document_id WHERE f.sha256 = ? LIMIT 1', [$c['sha']]);
                if ($same) {
                    throw new AppError(409, 'DUPLICATE_FILE', "{$c['name']} was already uploaded as {$same['doc_code']}. Use that document instead.");
                }
            }
            $actorId = (int) $actor['id'];
            if ($publicId === null) {
                $values = clean_document($actor, $input, null);
                $publicId = uuid();
                $columns = $values + ['public_id' => $publicId, 'doc_code' => bin2hex(random_bytes(8)), 'created_by' => $actorId, 'updated_by' => $actorId];
                q('INSERT INTO documents (' . implode(', ', array_keys($columns)) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')', array_values($columns));
                $id = (int) db()->lastInsertId();
                q('UPDATE documents SET doc_code = ? WHERE id = ?', [sprintf('DOC-%04d', $id), $id]);
                $version = 1;
            } else {
                $document = load_document($actor, $publicId, true);
                if ($document['visibility'] === 'members' && !can($actor, 'governance.publish')) {
                    throw new AppError(403, 'FORBIDDEN', 'All members can see this document, so only someone who may publish can add a new version.');
                }
                $id = (int) $document['id'];
                $version = 1 + (int) scalar('SELECT MAX(version) FROM document_versions WHERE document_id = ?', [$id]);
                q('UPDATE documents SET updated_by = ?, row_version = row_version + 1 WHERE id = ?', [$actorId, $id]);
            }
            q('INSERT INTO document_versions (document_id, uploaded_by, version, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())', [$id, $actorId, $version]);
            $versionId = (int) db()->lastInsertId();
            foreach ($checked as $i => $c) {
                $target = document_path($c['key']);
                if (!is_dir(dirname($target))) {
                    @mkdir(dirname($target), 0770, true);
                }
                if (!copy($c['path'], $target) || hash_file('sha256', $target) !== $c['sha']) {
                    throw new RuntimeException('The file could not be stored.');
                }
                chmod($target, 0640);
                $stored[] = $target;
                q('INSERT INTO document_files (version_id, page_order, storage_key, original_filename, mime_type, byte_size, sha256) VALUES (?, ?, ?, ?, ?, ?, ?)', [$versionId, $i + 1, $c['key'], $c['name'], $c['mime'], $c['size'], $c['sha']]);
            }
            q('INSERT INTO ocr_jobs (version_id, scheduled_at) VALUES (?, UTC_TIMESTAMP())', [$versionId]);
            audit($version === 1 ? 'document.uploaded' : 'document.version_added', 'document', $publicId, ['version' => $version, 'files' => count($checked), 'sha256' => array_column($checked, 'sha')], $actorId);
            if ($key !== null) {
                save_idempotent_result($actor, $key, 'document', $hash, $publicId);
            }
            return $publicId;
        });
    } catch (Throwable $e) {
        foreach ($stored as $path) {
            @unlink($path);
        }
        throw $e;
    }
}

function update_document(array $actor, string $publicId, array $input): void
{
    require_permission($actor, 'documents.upload');
    transaction(function () use ($actor, $publicId, $input) {
        lock_ledger();
        $old = load_document($actor, $publicId, true);
        if ((int) $old['row_version'] !== clean_version($input)) {
            throw new ConflictError();
        }
        $values = clean_document($actor, $input, $old);
        q('UPDATE documents SET ' . implode(', ', array_map(fn ($c) => "$c = ?", array_keys($values))) . ', updated_by = ?, row_version = row_version + 1 WHERE id = ?', [...array_values($values), $actor['id'], $old['id']]);
        $changed = array_keys(array_filter($values, fn ($v, $k) => (string) $old[$k] !== (string) $v, ARRAY_FILTER_USE_BOTH));
        audit('document.updated', 'document', $publicId, ['changed' => $changed] + ($old['visibility'] !== $values['visibility'] ? ['visibility' => ['from' => $old['visibility'], 'to' => $values['visibility']]] : []), (int) $actor['id']);
    });
}

function add_document_note(array $actor, string $publicId, mixed $text): void
{
    require_permission($actor, 'documents.upload');
    $document = load_document($actor, $publicId);
    $errors = [];
    $note = clean_field($actor, ['name' => 'note', 'label' => 'Note', 'type' => 'text', 'required' => true, 'max' => 1000], $text, null, $errors, 'note');
    if ($errors) {
        throw new ValidationError($errors);
    }
    q('INSERT INTO document_notes (document_id, author_id, note_text, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())', [$document['id'], $actor['id'], $note]);
    audit('document.noted', 'document', $publicId, [], (int) $actor['id']);
}

/** Links a document to any record the actor can open. */
function link_document(array $actor, string $publicId, string $type, string $recordId): void
{
    require_permission($actor, 'documents.upload');
    $document = load_document($actor, $publicId);
    $record = load_record($actor, $type, $recordId);
    transaction(function () use ($actor, $document, $type, $record) {
        if (q('INSERT IGNORE INTO document_links (document_id, created_by, entity_type, entity_id, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())', [$document['id'], $actor['id'], $type, $record['id']])->rowCount()) {
            audit('document.linked', 'document', $document['public_id'], ['record' => $type, 'record_id' => $record['public_id']], (int) $actor['id']);
        }
    });
}

/** Documents linked to a record, only those the actor may see. */
function linked_documents(array $actor, string $type, array $record): array
{
    [$where, $params] = document_scope($actor);
    return rows("SELECT t.public_id, t.doc_code, t.title, t.category FROM documents t WHERE $where AND (t.id IN (SELECT document_id FROM document_links WHERE entity_type = ? AND entity_id = ?)" . ($type === 'meeting' ? ' OR t.meeting_id = ?' : '') . ') ORDER BY t.id',
        [...$params, $type, $record['id'], ...($type === 'meeting' ? [$record['id']] : [])]);
}

/** Records that use this document, only those the actor may open. */
function document_uses(array $actor, int $documentId): array
{
    $uses = [];
    foreach (record_types() as $type => $def) {
        if (!can_open_type($actor, $type)) {
            continue;
        }
        [$scope, $params] = record_scope($actor, $type);
        $evidence = in_array('evidence_id', array_column($def['fields'], 'name'), true);
        foreach (rows("SELECT t.* FROM {$def['table']} t WHERE ($scope) AND (t.id IN (SELECT entity_id FROM document_links WHERE document_id = ? AND entity_type = ?)" . ($evidence ? ' OR t.evidence_id = ?' : '') . ') LIMIT 50',
            [...$params, $documentId, $type, ...($evidence ? [$documentId] : [])]) as $r) {
            $uses[] = ['type' => $type, 'id' => $r['public_id'], 'label' => $def['label'] . ': ' . record_title($type, $r)];
        }
    }
    return $uses;
}

function list_documents(array $actor, array $filters, int $page, int $pageSize = 25): array
{
    [$where, $params] = document_scope($actor);
    if (isset(DOCUMENT_CATEGORIES[$filters['category'] ?? ''])) {
        $where .= ' AND t.category = ?';
        $params[] = $filters['category'];
    }
    if (($filters['q'] ?? '') !== '') {
        $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
        $where .= " AND (t.title LIKE ? OR t.doc_code LIKE ? OR t.notes LIKE ? OR EXISTS (SELECT 1 FROM transcription_versions x WHERE x.document_id = t.id AND x.state = 'approved' AND x.transcription LIKE ?))";
        array_push($params, $like, $like, $like, $like);
    }
    if (($filters['ocr'] ?? '') === 'needs_review') {
        $where .= " AND (SELECT j.state FROM ocr_jobs j JOIN document_versions v ON v.id = j.version_id WHERE v.document_id = t.id ORDER BY v.version DESC LIMIT 1) = 'needs_review'";
    }
    $total = (int) scalar("SELECT COUNT(*) FROM documents t WHERE $where", $params);
    $items = rows("SELECT t.*, (SELECT j.state FROM ocr_jobs j JOIN document_versions v ON v.id = j.version_id WHERE v.document_id = t.id ORDER BY v.version DESC LIMIT 1) AS ocr_state
        FROM documents t WHERE $where ORDER BY t.id DESC LIMIT ? OFFSET ?", [...$params, $pageSize, ($page - 1) * $pageSize]);
    return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $pageSize))];
}

function present_document(array $actor, array $d, bool $full = true): array
{
    $out = ['id' => $d['public_id'], 'doc_code' => $d['doc_code'], 'title' => $d['title'], 'category' => $d['category'], 'document_date' => $d['document_date'], 'visibility' => $d['visibility'], 'source_quality' => $d['source_quality'],
        'ocr_state' => $d['ocr_state'] ?? null, 'created_at' => iso_utc($d['created_at']), 'row_version' => $d['row_version']];
    if ($full) {
        $officer = can($actor, 'documents.view');
        $out['meeting'] = reference_label('meeting', $d['meeting_id']);
        $out['versions'] = [];
        foreach (rows('SELECT v.id, v.version, v.created_at, u.name, j.state, j.error_code FROM document_versions v JOIN users u ON u.id = v.uploaded_by LEFT JOIN ocr_jobs j ON j.version_id = v.id WHERE v.document_id = ? ORDER BY v.version DESC', [$d['id']]) as $v) {
            $out['versions'][] = ['version' => $v['version'], 'uploaded_at' => iso_utc($v['created_at']), 'uploaded_by' => $v['name'], 'ocr_state' => $v['state'], 'ocr_error' => $v['error_code'],
                'files' => rows('SELECT page_order, original_filename, mime_type, byte_size, sha256 FROM document_files WHERE version_id = ? ORDER BY page_order', [$v['id']])];
        }
        $out['ocr_state'] = $out['versions'][0]['ocr_state'];
        $out['approved_text'] = scalar("SELECT transcription FROM transcription_versions WHERE document_id = ? AND state = 'approved' ORDER BY revision DESC LIMIT 1", [$d['id']]) ?: null;
        if ($officer) {
            $out['notes'] = $d['notes'];
            $out['comments'] = array_map(fn ($n) => ['text' => $n['note_text'], 'by' => $n['name'], 'at' => iso_utc($n['created_at'])], rows('SELECT n.note_text, n.created_at, u.name FROM document_notes n JOIN users u ON u.id = n.author_id WHERE n.document_id = ? ORDER BY n.id', [$d['id']]));
        }
    }
    return $out;
}

/** Streams an original file, or a safe picture of one page when $preview is true. */
function send_document_file(array $actor, string $publicId, int $version, int $page, bool $preview): void
{
    $document = load_document($actor, $publicId);
    $versionId = scalar('SELECT id FROM document_versions WHERE document_id = ? AND version = ?', [$document['id'], $version]);
    $file = $versionId ? row('SELECT * FROM document_files WHERE version_id = ? AND page_order = ?', [$versionId, $page]) : null;
    $path = $file ? document_path($file['storage_key']) : null;
    $mime = $file['mime_type'] ?? '';
    if ($preview && $versionId) {
        $rendered = preview_path((int) $versionId, $page);
        if (is_file($rendered)) {
            [$path, $mime] = [$rendered, 'image/jpeg'];
        } elseif (!str_starts_with($mime, 'image/')) {
            $path = null;
        }
    }
    if ($path === null || !is_file($path)) {
        throw new AppError(404, 'NOT_FOUND', 'This file does not exist.');
    }
    if (!$preview) {
        if (hash_file('sha256', $path) !== $file['sha256']) {
            throw new AppError(500, 'FILE_DAMAGED', 'The stored file no longer matches its checksum. Tell the system administrator.');
        }
        audit('document.downloaded', 'document', $publicId, ['version' => $version], (int) $actor['id']);
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header("Content-Type: $mime");
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($preview ? 'inline' : 'attachment') . "; filename=\"document\"; filename*=UTF-8''" . rawurlencode($preview ? "{$document['doc_code']}-$page.jpg" : $file['original_filename']));
    readfile($path);
}

/** Finds text across everything the actor may see. */
function search_everything(array $actor, string $text): array
{
    $results = [];
    if (mb_strlen($text) < 2) {
        return $results;
    }
    foreach (['member', 'meeting', 'minutes', 'resolution', 'action', 'activity', 'receipt', 'expense'] as $type) {
        if (can_open_type($actor, $type)) {
            foreach (list_records($actor, $type, ['q' => $text], 1, 10)['items'] as $r) {
                $results[] = ['type' => $type, 'type_label' => record_type($type)['label'], 'id' => $r['public_id'], 'title' => record_title($type, $r)];
            }
        }
    }
    foreach (list_documents($actor, ['q' => $text], 1, 20)['items'] as $d) {
        $results[] = ['type' => 'document', 'type_label' => DOCUMENT_CATEGORIES[$d['category']], 'id' => $d['public_id'], 'title' => "{$d['doc_code']} {$d['title']}"];
    }
    return $results;
}
