<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('documents.upload');
$id = query_text('id');
$document = $id === '' ? null : load_document($actor, $id);
$values = ['meeting_id' => query_text('meeting'), 'visibility' => 'officers', 'source_quality' => 'unverified', 'document_date' => ''];
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $saved = store_document($actor, $document['public_id'] ?? null, $_POST, uploaded_files('files'));
        flash('success', 'Uploaded. Its text will be read in the background and then needs checking.');
        redirect(record_url('document', $saved));
    } catch (AppError $e) {
        if ($e->status >= 500) {
            throw $e;
        }
        $error = $e;
        http_response_code($e->status);
        $values = array_filter($_POST, 'is_string');
    }
}
$errors = $error->fields ?? [];
page_start($actor, $document ? 'New version of ' . $document['doc_code'] : 'Upload a document', 'documents', 'library', ['back' => $document ? [$document['title'], record_url('document', $document['public_id'])] : ['Documents', '/documents/index.php'], 'intro' => $document ? 'The earlier version is kept.' : '']);
error_summary($error, isset($errors['files']) && $errors['files'] !== $error->getMessage() ? [$errors['files']] : []);
?>
<section class="card"><form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="idempotency_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
  <div class="field"><label for="files">File, or several photographs of one document in page order</label><p class="hint" id="files-hint">PDF, DOCX, JPG, PNG, WEBP or TXT. At most 20 MB each and 100 MB together.</p><input id="files" type="file" name="files[]" multiple required aria-describedby="files-hint" accept=".pdf,.docx,.jpg,.jpeg,.png,.webp,.txt"></div>
  <?php if (!$document) { render_fields($actor, document_fields($actor), $values, $errors); } ?>
  <div class="form-actions"><?= button('Upload', '', 'upload') ?></div></form></section>
<?php page_end($actor, 'documents');
