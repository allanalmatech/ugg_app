<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

$actor = page_actor();
$text = query_text('q');
$results = search_everything($actor, $text);
page_start($actor, 'Search', 'search');
?>
<form method="get" class="filters toolbar" role="search"><div class="field"><label for="q">Members, meetings, minutes, documents and activities</label><input id="q" type="search" name="q" value="<?= e($text) ?>" autofocus></div><button class="button">Search</button></form>
<?php if ($text !== ''): ?><section class="card"><?php if (!$results): ?><p>Nothing found that you may see. Text read from a document can be found only after someone has checked it.</p><?php else: ?><ul class="activity">
<?php foreach ($results as $r): ?><li><a href="<?= e(record_url($r['type'], $r['id'])) ?>"><?= e($r['title']) ?></a><span class="muted"><?= e($r['type_label']) ?></span></li><?php endforeach ?></ul><?php endif ?></section><?php endif ?>
<?php page_end($actor, 'search');
