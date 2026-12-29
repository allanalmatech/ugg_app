<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor();
send_document_file($actor, query_text('id'), (int) query_text('version'), (int) query_text('page'), query_text('preview') === '1');
