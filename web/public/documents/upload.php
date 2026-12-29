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
page_start($actor, $document ? 'New version of ' . $document['doc_code'] : 'Upload a document', 'documents', 'library');
if ($error) {
    echo '<div class="notice notice-error" role="alert">' . e($error->getMessage() . (isset($errors['files']) && $errors['files'] !== $error->getMessage() ? ' ' . $errors['files'] : '')) . '</div>';
}
?>
<section class="card"><form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="idempotency_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
  <div class="field"><label for="files">File, or several photographs of one document in page order</label><p class="hint">PDF, DOCX, JPG, PNG, WEBP or TXT. At most 20 MB each and 100 MB together.</p><input id="files" type="file" name="files[]" multiple required accept=".pdf,.docx,.jpg,.jpeg,.png,.webp,.txt"></div>
  <?php if ($document): ?><p>The earlier version is kept.</p><?php else: render_fields($actor, document_fields($actor), $values, $errors); endif ?>
  <button class="button">Upload</button></form></section>
<?php page_end($actor, 'documents');
