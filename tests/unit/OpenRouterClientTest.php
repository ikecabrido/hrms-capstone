<?php

$root = dirname(__DIR__, 2);
$classFile = $root . '/modules/learning/classes/OpenRouterClient.php';

try {
    require_once $root . '/modules/learning/classes/AIConfig.php';
    require_once $classFile;
    if (!class_exists('OpenRouterClient')) {
        throw new RuntimeException('OpenRouterClient class is missing.');
    }
    $transport = static function (string $url, array $headers, string $body, int $timeout): array {
        $decoded = json_decode($body, true);
        $model = is_array($decoded) ? (string) ($decoded['model'] ?? '') : '';
        if ($model === 'test/ok') {
            return [
                'status' => 200,
                'body' => '{"choices":[{"message":{"content":"OK"}}],"usage":{"prompt_tokens":1,"completion_tokens":1}}',
                'error' => '',
            ];
        }
        if ($model === 'test/bad-request') {
            return ['status' => 400, 'body' => '{"error":{"message":"bad request"}}', 'error' => ''];
        }
        if ($model === 'test/rate-limit') {
            return ['status' => 429, 'body' => '{"error":{"message":"rate limited"}}', 'error' => ''];
        }
        if ($model === 'test/timeout') {
            return ['status' => 0, 'body' => '', 'error' => 'timeout'];
        }
        return ['status' => 500, 'body' => '{"error":{"message":"server error"}}', 'error' => ''];
    };
    $client = new OpenRouterClient(
        null,
        null,
        $transport,
        static function (): string {
            return 'sk-or-test-key';
        },
        static function (float $seconds): void {},
        ['max_retries' => 0]
    );
    $ok = $client->chat([['role' => 'user', 'content' => 'Reply OK']], [
        'model' => 'test/ok',
        'max_retries' => 0,
    ]);
    if (!($ok['success'] ?? false)) {
        throw new RuntimeException('Injected 200 provider response did not succeed.');
    }
    foreach ([
        'test/bad-request' => 400,
        'test/rate-limit' => 429,
        'test/server-error' => 500,
        'test/timeout' => 0,
    ] as $model => $expectedStatus) {
        $result = $client->chat([['role' => 'user', 'content' => 'Test']], [
            'model' => $model,
            'max_retries' => 0,
        ]);
        if ((int) ($result['http_status'] ?? 0) !== $expectedStatus) {
            throw new RuntimeException("Provider fixture {$model} did not return HTTP {$expectedStatus}.");
        }
        if ((int) ($result['retries'] ?? -1) !== 0) {
            throw new RuntimeException("Provider fixture {$model} exceeded the configured retry bound.");
        }
    }
    echo "PASS provider secret seam\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL provider secret: " . $e->getMessage() . "\n");
    exit(1);
}
