<?php

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$target = realpath(dirname(__DIR__, 2) . $path);
$allowedRoot = realpath(dirname(__DIR__, 2) . '/modules/learning/pages/admin/ai-assistant/ajax');

if ($target !== false
    && $allowedRoot !== false
    && str_starts_with($target, $allowedRoot)
    && is_file($target)
    && strtolower(pathinfo($target, PATHINFO_EXTENSION)) === 'php'
) {
    require $target;
    exit;
}

http_response_code(404);
header('Content-Type: application/json');
echo json_encode(['success' => false, 'error' => 'Not found']);
