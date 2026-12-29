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
page_start($actor, "{$d['doc_code']} {$d['title']}", 'documents', 'library');
error_summary($error);
?>
<p><?= badge(OCR_LABELS[$d['ocr_state']] ?? '', ['needs_review' => 'warn', 'failed' => 'bad', 'reviewed' => 'good'][$d['ocr_state']] ?? 'neutral') ?></p>
<section class="card"><dl class="details">
  <?php foreach (document_fields($actor, $document['visibility']) as $f): if (($text = show_field($f, $document[$f['name']])) !== '' && ($f['name'] !== 'notes' || can($actor, 'documents.view'))): ?><dt><?= e($f['label']) ?></dt><dd><?= nl2br(e($text)) ?></dd><?php endif; endforeach ?></dl>
  <?php if ($latest['ocr_state'] === 'failed'): ?><p class="field-error"><?= e(OCR_ERRORS[$latest['ocr_error']] ?? OCR_ERRORS['error']) ?> The original is safe.</p><?php endif ?>
  <?php if (can($actor, 'documents.review') && in_array($d['ocr_state'], ['needs_review', 'reviewed', 'failed'], true)): ?><a class="button" href="/documents/review.php?id=<?= e($id) ?>"><?= $d['ocr_state'] === 'reviewed' ? 'Correct the text' : 'Check the text' ?></a>
  <?php if ($d['ocr_state'] === 'failed'): ?><form method="post" class="inline"><?= csrf_field() ?><button class="button button-quiet" name="action" value="read_again">Read it again</button></form><?php endif; endif ?></section>
<section class="card"><h2>Pages</h2><div class="pages">
  <?php $pages = max(count($latest['files']), (int) scalar('SELECT COUNT(*) FROM ocr_pages p JOIN ocr_jobs j ON j.id = p.job_id JOIN document_versions v ON v.id = j.version_id WHERE v.document_id = ? AND v.version = ?', [$document['id'], $latest['version']]));
  $visual = $latest['files'][0]['mime_type'] === 'application/pdf' ? !in_array($d['ocr_state'], ['queued', 'processing'], true) : str_starts_with($latest['files'][0]['mime_type'], 'image/');
  for ($n = 1; $visual && $n <= min($pages, 50); $n++): ?><a href="<?= $url($latest['version'], $n, true) ?>"><img loading="lazy" src="<?= $url($latest['version'], $n, true) ?>" alt="Page <?= $n ?>"></a><?php endfor ?></div>
  <?php if (!$visual): ?><p class="muted">No picture of the pages is available. Download the original instead.</p><?php endif ?></section>
<?php if ($d['approved_text'] !== null): ?><section class="card"><h2>Checked text</h2><div class="transcription"><?= nl2br(e($d['approved_text'])) ?></div></section><?php endif ?>
<section class="card"><h2>Originals</h2><ul class="activity"><?php foreach ($d['versions'] as $v): foreach ($v['files'] as $file): ?>
  <li><span><a href="<?= $url($v['version'], $file['page_order'], false) ?>"><?= e($file['original_filename']) ?></a> <span class="muted">version <?= $v['version'] ?>, <?= e(number_format($file['byte_size'] / 1024)) ?> KB</span></span><span class="muted"><?= e($v['uploaded_by']) ?>, <?= e(local_time(str_replace(['T', 'Z'], [' ', ''], $v['uploaded_at']))) ?></span></li>
  <?php endforeach; endforeach ?></ul><?php if ($upload): ?><a class="button button-quiet" href="/documents/upload.php?id=<?= e($id) ?>">Add a new version</a><?php endif ?></section>
<?php if ($uses = document_uses($actor, (int) $document['id'])): ?><section class="card"><h2>Used by</h2><ul class="plain-list"><?php foreach ($uses as $u): ?><li><a href="<?= e(record_url($u['type'], $u['id'])) ?>"><?= e($u['label']) ?></a></li><?php endforeach ?></ul></section><?php endif ?>
<?php if (can($actor, 'documents.view')): ?><section class="card"><h2>Comments</h2><?php foreach ($d['comments'] as $c): ?><p><?= e($c['text']) ?> <span class="muted"><?= e($c['by']) ?></span></p><?php endforeach ?>
  <?php if ($upload): ?><form method="post" class="filters"><?= csrf_field() ?><div class="field"><label for="note">Add a comment</label><input id="note" name="note" maxlength="1000" required></div><button class="button button-quiet" name="action" value="note">Add</button></form><?php endif ?></section><?php endif ?>
<?php if ($upload): ?><section class="card"><details<?= $error ? ' open' : '' ?>><summary>Change the details</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="row_version" value="<?= e($d['row_version']) ?>"><?php render_fields($actor, document_fields($actor, $document['visibility']), $error ? array_filter($_POST, 'is_string') : form_values(document_fields($actor, $document['visibility']), $document), $error->fields ?? []) ?><button class="button">Save</button></form></details></section><?php endif ?>
<?php page_end($actor, 'documents');
