<?php
declare(strict_types=1);

const UGG_API = true;
require __DIR__ . '/../../../app/bootstrap.php';

// The addresses are listed in app/includes/api.php and described in docs/openapi.json.
$path = rtrim(substr(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '', strlen('/api/v1')), '/');
send_json(['ok' => true, 'data' => run_api($_SERVER['REQUEST_METHOD'], $path)]);
