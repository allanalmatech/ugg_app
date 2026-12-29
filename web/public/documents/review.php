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
page_start($actor, 'Check the text: ' . $s['document']['title'], 'documents', 'review');
error_summary($error);
?>
<p class="muted">Compare every name, date and amount with the original. Handwriting is often misread. Write [unreadable] where you cannot tell. Nothing here creates a financial record.</p>
<?php $doubt = array_filter($s['pages'], fn ($p) => $p['page_status'] !== 'read' || ($p['confidence'] !== null && $p['confidence'] < 75)); if ($doubt): ?>
<div class="notice notice-info">Read with difficulty: <?= e(implode(', ', array_map(fn ($p) => "page {$p['page_number']}" . ($p['confidence'] !== null ? ' (' . round((float) $p['confidence']) . '% sure)' : ''), $doubt))) ?></div><?php endif ?>
<div class="side-by-side"><section class="card pages"><h2>Original</h2><?php $visual = $s['files'][0]['mime_type'] === 'application/pdf' || str_starts_with($s['files'][0]['mime_type'], 'image/');
foreach ($visual ? array_slice($s['pages'] ?: $s['files'], 0, 50) : [] as $i => $_): ?><img loading="lazy" src="/documents/file.php?<?= e(http_build_query(['id' => $id, 'version' => $s['version']['version'], 'page' => $i + 1, 'preview' => 1])) ?>" alt="Page <?= $i + 1 ?>"><?php endforeach ?>
<?php if (!$visual): ?><a href="/documents/file.php?<?= e(http_build_query(['id' => $id, 'version' => $s['version']['version'], 'page' => 1])) ?>">Download the original</a><?php endif ?></section>
<section class="card"><h2>Text</h2><form method="post"><?= csrf_field() ?><input type="hidden" name="revision" value="<?= e((int) scalar('SELECT COALESCE(MAX(revision), 0) FROM transcription_versions WHERE document_id = ?', [$s['document']['id']])) ?>">
<div class="field"><label for="transcription">Correct it here</label><textarea id="transcription" name="transcription" rows="28"><?= e($text) ?></textarea></div>
<button class="button" name="action" value="approve">Approve this text</button> <button class="button button-quiet" name="action" value="draft">Save as draft</button></form>
<?php if ($s['history']): ?><p class="muted">Earlier: <?= e(implode('; ', array_map(fn ($h) => "revision {$h['revision']}, {$h['state']}, {$h['editor']}", array_slice($s['history'], 0, 5)))) ?></p><?php endif ?></section></div>
<?php page_end($actor, 'documents');
