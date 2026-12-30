<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor();
$id = query_text('id');
$document = load_document($actor, $id);
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        switch ($_POST['action'] ?? '') {
            case 'note': add_document_note($actor, $id, $_POST['note'] ?? ''); break;
            case 'read_again': retry_ocr($actor, $id); break;
            default: update_document($actor, $id, $_POST);
        }
        flash('success', 'Saved.');
        redirect(record_url('document', $id));
    } catch (ValidationError | ConflictError $e) {
        $error = $e;
        http_response_code($e->status);
    }
}
$d = present_document($actor, $document);
$latest = $d['versions'][0];
$upload = can($actor, 'documents.upload');
$url = fn (int $version, int $page, bool $preview) => '/documents/file.php?' . e(http_build_query(['id' => $id, 'version' => $version, 'page' => $page] + ($preview ? ['preview' => 1] : [])));
$check = can($actor, 'documents.review') && in_array($d['ocr_state'], ['needs_review', 'reviewed', 'failed'], true);
page_start($actor, $d['title'], 'documents', 'library', [
    'back' => ['Documents', '/documents/index.php'], 'intro' => $d['doc_code'],
    'status' => badge(OCR_LABELS[(string) $d['ocr_state']] ?? '', ['needs_review' => 'warn', 'failed' => 'bad', 'reviewed' => 'good'][(string) $d['ocr_state']] ?? 'neutral'),
    'actions' => $check ? link_button($d['ocr_state'] === 'reviewed' ? 'Correct the text' : 'Check the text', '/documents/review.php?id=' . rawurlencode($id), $d['ocr_state'] === 'needs_review' ? '' : 'quiet', 'file-check') : '',
]);
error_summary($error);

if ($latest['ocr_state'] === 'failed') {
    echo notice('error', '<p>' . e(OCR_ERRORS[(string) $latest['ocr_error']] ?? OCR_ERRORS['error']) . ' The original is safe.</p>'
        . ($check && $d['ocr_state'] === 'failed' ? '<form method="post">' . csrf_field() . button('Read it again', 'quiet', 'refresh-cw', ['name' => 'action', 'value' => 'read_again']) . '</form>' : ''));
}
$details = [];
foreach (document_fields($actor, $document['visibility']) as $f) {
    if (($text = show_field($f, $document[$f['name']])) !== '' && ($f['name'] !== 'notes' || can($actor, 'documents.view'))) {
        $details[$f['label']] = nl2br(e($text));
    }
}
$form = $upload ? disclosure('Change the details', capture(function () use ($actor, $document, $d, $error): void {
    $fields = document_fields($actor, $document['visibility']);
    echo '<form method="post">' . csrf_field() . '<input type="hidden" name="row_version" value="' . e($d['row_version']) . '">';
    render_fields($actor, $fields, $error ? array_filter($_POST, 'is_string') : form_values($fields, $document), $error->fields ?? []);
    echo '<div class="form-actions">' . button('Save', '', 'check') . '</div></form>';
}), $error !== null, 'pencil') : '';
echo card('Details', details_list($details) . $form);

$pages = max(count($latest['files']), (int) scalar('SELECT COUNT(*) FROM ocr_pages p JOIN ocr_jobs j ON j.id = p.job_id JOIN document_versions v ON v.id = j.version_id WHERE v.document_id = ? AND v.version = ?', [$document['id'], $latest['version']]));
$visual = $latest['files'][0]['mime_type'] === 'application/pdf' ? !in_array($d['ocr_state'], ['queued', 'processing'], true) : str_starts_with($latest['files'][0]['mime_type'], 'image/');
$pictures = '';
for ($n = 1; $visual && $n <= min($pages, 50); $n++) {
    $pictures .= '<a href="' . $url($latest['version'], $n, true) . '"><img loading="lazy" src="' . $url($latest['version'], $n, true) . '" alt="Page ' . $n . '"></a>';
}
echo card('Pages', $visual ? '<div class="pages">' . $pictures . '</div>' : '<p class="muted">No picture of the pages is available. Download the original instead.</p>');
if ($d['approved_text'] !== null) {
    echo card('Checked text', '<div class="transcription" tabindex="0" role="region" aria-label="Checked text">' . nl2br(e($d['approved_text'])) . '</div>');
}
$originals = [];
foreach ($d['versions'] as $v) {
    foreach ($v['files'] as $file) {
        $originals[] = ['<a href="' . $url($v['version'], $file['page_order'], false) . '">' . e($file['original_filename']) . '</a><br><span class="muted">Version ' . $v['version'] . ', ' . e(number_format($file['byte_size'] / 1024)) . ' KB</span>', e($v['uploaded_by']) . '<br>' . e(local_time(str_replace(['T', 'Z'], [' ', ''], $v['uploaded_at'])))];
    }
}
echo '<div class="columns">' . card('Originals', row_list($originals) . ($upload ? '<div class="steps">' . link_button('Add a new version', '/documents/upload.php?id=' . rawurlencode($id), 'quiet', 'upload') . '</div>' : ''));
if ($uses = document_uses($actor, (int) $document['id'])) {
    echo card('Used by', row_list(array_map(fn ($u) => ['<a href="' . e(record_url($u['type'], $u['id'])) . '">' . e($u['label']) . '</a>'], $uses)));
}
if (can($actor, 'documents.view')) {
    echo card('Comments', ($d['comments'] ? row_list(array_map(fn ($c) => [e($c['text']), e($c['by'])], $d['comments'])) : '<p class="muted">No comments yet.</p>')
        . ($upload ? '<form method="post" class="inline-form">' . csrf_field() . '<div class="field"><label for="note">Add a comment</label><input id="note" name="note" maxlength="1000" required></div>' . button('Add', 'quiet', 'plus', ['name' => 'action', 'value' => 'note']) . '</form>' : ''));
}
echo '</div>';
page_end($actor, 'documents');
