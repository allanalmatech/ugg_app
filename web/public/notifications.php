<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

$actor = page_actor();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mark_notifications_read($actor);
    redirect('/notifications.php');
}
$items = list_notifications($actor);
page_start($actor, 'Notices', 'notices');
?>
<?php if (unread_count($actor)): ?><form method="post"><?= csrf_field() ?><button class="button button-quiet">Mark all as read</button></form><br><?php endif ?>
<section class="card"><?php if (!$items): ?><p>No notices.</p><?php else: ?><ul class="activity"><?php foreach ($items as $n): ?><li><span><?= $n['read'] ? '' : badge('New', 'warn') . ' ' ?><a href="<?= e(record_url($n['record_type'], $n['record_id'])) ?>"><?= e($n['message']) ?></a></span><span class="muted"><?= e(local_time(str_replace(['T', 'Z'], [' ', ''], $n['created_at']))) ?></span></li><?php endforeach ?></ul><?php endif ?></section>
<?php page_end($actor, 'notices');
