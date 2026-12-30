<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('assessment', prefill: function (array $actor): array {
    $meeting = query_text('from_meeting');
    $id = $meeting === '' ? null : reference_id($actor, 'meeting', $meeting);
    return $id === null ? [] : meeting_assessment_lines($id);
});
