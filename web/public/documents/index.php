<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor();
if (!section_tabs($actor, 'documents')) {
    throw new AppError(403, 'FORBIDDEN', 'Your role does not allow this.');
}
$filters = ['q' => query_text('q'), 'category' => query_text('category'), 'ocr' => query_text('ocr')];
$page = page_number();
$list = list_documents($actor, $filters, $page);
$reviewing = $filters['ocr'] === 'needs_review' && can($actor, 'documents.review');
page_start($actor, $reviewing ? 'Text to check' : 'Documents', 'documents', $reviewing ? 'review' : 'library');
?>
<div class="toolbar"><form method="get" class="filters" role="search">
  <div class="field"><label for="q">Title, code or checked text</label><input id="q" name="q" type="search" value="<?= e($filters['q']) ?>"></div>
  <div class="field"><label for="category">Kind</label><select id="category" name="category"><option value="">All</option><?php foreach (DOCUMENT_CATEGORIES as $v => $label): ?><option value="<?= $v ?>"<?= $v === $filters['category'] ? ' selected' : '' ?>><?= $label ?></option><?php endforeach ?></select></div>
  <?php if ($reviewing): ?><input type="hidden" name="ocr" value="needs_review"><?php endif ?><button class="button button-quiet">Filter</button></form>
  <?php if (can($actor, 'documents.upload')): ?><a class="button" href="/documents/upload.php">Upload</a><?php endif ?></div>
<section class="card"><?php if (!$list['items']): ?><p>Nothing here yet.</p><?php else: ?>
  <div class="table-wrap"><table><thead><tr><th scope="col">Document</th><th scope="col">Kind</th><th scope="col">Date</th><th scope="col">Who can see it</th><th scope="col">Text</th></tr></thead><tbody>
  <?php foreach ($list['items'] as $d): ?><tr><th scope="row"><a href="<?= e($reviewing ? '/documents/review.php?id=' . $d['public_id'] : record_url('document', $d['public_id'])) ?>"><?= e("{$d['doc_code']} {$d['title']}") ?></a></th><td><?= e(DOCUMENT_CATEGORIES[$d['category']]) ?></td><td class="nowrap"><?= e(show_date($d['document_date'])) ?></td><td><?= e(DOCUMENT_VISIBILITY[$d['visibility']]) ?></td><td><?= e(OCR_LABELS[$d['ocr_state']] ?? '') ?></td></tr><?php endforeach ?>
  </tbody></table></div><?php endif ?>
<?= pagination($page, $list['pages'], $filters) ?></section>
<?php page_end($actor, 'documents');
