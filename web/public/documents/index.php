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
$upload = can($actor, 'documents.upload') ? link_button('Upload', '/documents/upload.php', '', 'upload') : '';
page_start($actor, $reviewing ? 'Text to check' : 'Documents', 'documents', $reviewing ? 'review' : 'library', ['actions' => $upload,
    'intro' => $reviewing ? 'The computer read these. A person must compare the text with the original before it can be searched.' : '']);
$filtered = $filters['q'] !== '' || $filters['category'] !== '';
$clear = '/documents/index.php' . ($reviewing ? '?ocr=needs_review' : '');
echo filter_bar(filter_field('q', 'Title, code or checked text', $filters['q'], 'search') . select_field('category', 'Kind', ['' => 'All'] + DOCUMENT_CATEGORIES, $filters['category'])
    . ($reviewing ? '<input type="hidden" name="ocr" value="needs_review">' : ''), $filtered, $clear);
$rows = array_map(fn ($d) => ['<a href="' . e($reviewing ? '/documents/review.php?id=' . $d['public_id'] : record_url('document', $d['public_id'])) . '">' . e("{$d['doc_code']} {$d['title']}") . '</a>', e(DOCUMENT_CATEGORIES[$d['category']]), e(show_date($d['document_date'])), e(DOCUMENT_VISIBILITY[$d['visibility']]),
    isset(OCR_LABELS[(string) $d['ocr_state']]) ? badge(OCR_LABELS[$d['ocr_state']], ['needs_review' => 'warn', 'failed' => 'bad', 'reviewed' => 'good'][$d['ocr_state']] ?? 'neutral') : ''], $list['items']);
echo card('', ($rows ? data_table(['Document', 'Kind', ['Date', 'nowrap'], 'Who can see it', 'Text'], $rows, ['caption' => 'Documents'])
    : ($filtered ? empty_state('Nothing matches', 'Change the filters or clear them.', link_button('Clear the filters', $clear, 'quiet'), 'search')
        : ($reviewing ? empty_state('Nothing to check', 'Text read from new documents appears here.', '', 'circle-check') : empty_state('No documents yet', '', '', 'folder-open')))) . pagination($page, $list['pages'], $filters), '', 'card-table');
page_end($actor, 'documents');
