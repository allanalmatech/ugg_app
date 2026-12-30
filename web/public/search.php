<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

$actor = page_actor();
$text = query_text('q');
$results = search_everything($actor, $text);
page_start($actor, 'Search', 'search', '', ['intro' => 'Members, meetings, minutes, documents and activities.']);
?>
<form method="get" class="inline-form search-page" role="search" aria-label="Search"><div class="field"><label for="q">Search for</label><input id="q" type="search" name="q" value="<?= e($text) ?>" autofocus></div><?= button('Search', '', 'search') ?></form>
<?php
if ($text !== '') {
    echo card('', $results ? row_list(array_map(fn ($r) => ['<a href="' . e(record_url($r['type'], $r['id'])) . '">' . e($r['title']) . '</a>', e($r['type_label'])], $results))
        : empty_state('Nothing found that you may see', 'Text read from a document can be found only after someone has checked it.', '', 'search'));
}
page_end($actor, 'search');
