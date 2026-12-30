<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

$actor = page_actor();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    mark_notifications_read($actor);
    redirect('/notifications.php');
}
$items = list_notifications($actor);
page_start($actor, 'Notices', 'notices', '', ['actions' => unread_count($actor) ? '<form method="post">' . csrf_field() . button('Mark all as read', 'quiet', 'check') . '</form>' : '']);
echo card('', $items ? row_list(array_map(fn ($n) => [($n['read'] ? '' : badge('New', 'warn') . ' ') . '<a href="' . e(record_url($n['record_type'], $n['record_id'])) . '">' . e($n['message']) . '</a>', e(local_time(str_replace(['T', 'Z'], [' ', ''], $n['created_at'])))], $items))
    : empty_state('No notices', 'You are told here when a record needs you.', '', 'bell'));
page_end($actor, 'notices');
