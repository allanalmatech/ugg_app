<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('documents.review');
$id = query_text('id');
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $approve = ($_POST['action'] ?? '') === 'approve';
        save_transcription($actor, $id, $_POST['transcription'] ?? null, $approve, (int) ($_POST['revision'] ?? -1));
        flash('success', $approve ? 'Text approved. It can now be found by search.' : 'Draft saved.');
        redirect($approve ? record_url('document', $id) : "/documents/review.php?id=$id");
    } catch (ValidationError | ConflictError $e) {
        $error = $e;
        http_response_code($e->status);
    }
}
$s = transcription_state($actor, $id);
$current = $s['transcription'];
$raw = implode("\n\n", array_map(fn ($p) => $p['page_status'] === 'read' ? $p['raw_text'] : "[page {$p['page_number']}: unreadable]" . ($p['raw_text'] !== '' ? "\n{$p['raw_text']}" : ''), $s['pages']));
$text = is_string($_POST['transcription'] ?? null) ? $_POST['transcription'] : ($current['transcription'] ?? $raw);
page_start($actor, 'Check the text: ' . $s['document']['title'], 'documents', 'review', ['back' => ['Text to check', '/documents/index.php?ocr=needs_review'],
    'intro' => 'Compare every name, date and amount with the original. Handwriting is often misread. Write [unreadable] where you cannot tell. Nothing here creates a financial record.']);
error_summary($error);
$doubt = array_filter($s['pages'], fn ($p) => $p['page_status'] !== 'read' || ($p['confidence'] !== null && $p['confidence'] < 75));
if ($doubt) {
    echo notice('info', '<p>Read with difficulty: ' . e(implode(', ', array_map(fn ($p) => "page {$p['page_number']}" . ($p['confidence'] !== null ? ' (' . round((float) $p['confidence']) . '% sure)' : ''), $doubt))) . '</p>');
}
$visual = $s['files'][0]['mime_type'] === 'application/pdf' || str_starts_with($s['files'][0]['mime_type'], 'image/');
$file = fn (int $page, bool $preview) => '/documents/file.php?' . http_build_query(['id' => $id, 'version' => $s['version']['version'], 'page' => $page] + ($preview ? ['preview' => 1] : []));
$original = '';
foreach ($visual ? array_values(array_slice($s['pages'] ?: $s['files'], 0, 50)) : [] as $i => $_) {
    $original .= '<a href="' . e($file($i + 1, true)) . '"><img loading="lazy" src="' . e($file($i + 1, true)) . '" alt="Page ' . ($i + 1) . '"></a>';
}
$revision = (int) scalar('SELECT COALESCE(MAX(revision), 0) FROM transcription_versions WHERE document_id = ?', [$s['document']['id']]);
$earlier = $s['history'] ? '<p class="muted">Earlier: ' . e(implode('; ', array_map(fn ($h) => "revision {$h['revision']}, {$h['state']}, {$h['editor']}", array_slice($s['history'], 0, 5)))) . '</p>' : '';
echo '<div class="columns columns-review">' . card('Original', $visual ? '<div class="pages pages-large">' . $original . '</div>' : '<p class="muted">No picture of the pages is available.</p>' . link_button('Download the original', $file(1, false), 'quiet', 'download'))
    . card('Text', '<form method="post">' . csrf_field() . '<input type="hidden" name="revision" value="' . $revision . '"><div class="field"><label for="transcription">Correct it here</label><textarea id="transcription" name="transcription" rows="24">' . e($text) . '</textarea></div>'
        . '<div class="form-actions">' . button('Approve this text', '', 'check', ['name' => 'action', 'value' => 'approve']) . button('Save as draft', 'quiet', '', ['name' => 'action', 'value' => 'draft']) . '</div></form>' . $earlier) . '</div>';
page_end($actor, 'documents');
