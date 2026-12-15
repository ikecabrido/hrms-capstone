<?php

$root = dirname(__DIR__, 2);
$bootstrap = $root . '/modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php';
$jobEndpoint = $root . '/modules/learning/pages/admin/ai-assistant/ajax/job.php';

try {
    if (!is_file($bootstrap) || !is_file($jobEndpoint)) {
        throw new RuntimeException('AI endpoint seam is missing.');
    }

    $port = random_int(24000, 24999);
    $router = $root . '/tests/http/ai-test-router.php';
    $command = [
        PHP_BINARY,
        '-S',
        '127.0.0.1:' . $port,
        '-t',
        $root,
        $router,
    ];
    $pipes = [];
    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes, $root);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start local PHP test server.');
    }
    fclose($pipes[0]);
    usleep(250000);

    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'ignore_errors' => true,
            'timeout' => 3,
        ],
    ]);
    $body = @file_get_contents(
        'http://127.0.0.1:' . $port . '/modules/learning/pages/admin/ai-assistant/ajax/job.php',
        false,
        $context
    );
    $status = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $matches)) {
            $status = (int) $matches[1];
        }
    }
    if ($status !== 401) {
        proc_terminate($process);
        throw new RuntimeException('Unauthenticated job endpoint did not return HTTP 401.');
    }
    $json = json_decode((string) $body, true);
    if (!is_array($json) || ($json['success'] ?? true) !== false) {
        proc_terminate($process);
        throw new RuntimeException('Unauthenticated job endpoint returned an invalid JSON shape.');
    }
    $postContext = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => 'action=list',
            'ignore_errors' => true,
            'timeout' => 3,
        ],
    ]);
    $postBody = @file_get_contents(
        'http://127.0.0.1:' . $port . '/modules/learning/pages/admin/ai-assistant/ajax/job.php',
        false,
        $postContext
    );
    $postStatus = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $matches)) {
            $postStatus = (int) $matches[1];
        }
    }
    if ($postStatus !== 401) {
        proc_terminate($process);
        throw new RuntimeException('Unauthenticated POST did not return HTTP 401.');
    }
    $postJson = json_decode((string) $postBody, true);
    if (!is_array($postJson) || ($postJson['success'] ?? true) !== false) {
        proc_terminate($process);
        throw new RuntimeException('Unauthenticated POST returned an invalid JSON shape.');
    }
    proc_terminate($process);
    require_once $root . '/modules/learning/classes/CSRF.php';
    require_once $root . '/modules/learning/classes/AIAuthorization.php';

    $token = CSRF::generate();
    if (!CSRF::validate($token)) {
        throw new RuntimeException('Valid CSRF token was rejected.');
    }
    if (CSRF::validate('wrong-token')) {
        throw new RuntimeException('Wrong CSRF token was accepted.');
    }
    $denied = AIAuthorization::scopeDecision('admin', 101, ['created_by' => 202]);
    if ($denied['allowed'] || (int) $denied['status'] !== 403) {
        throw new RuntimeException('Cross-admin scope was not denied.');
    }
    echo "PASS AI CSRF and role smoke seam\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL CSRF role smoke: " . $e->getMessage() . "\n");
    exit(1);
}
