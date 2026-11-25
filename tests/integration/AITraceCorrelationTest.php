<?php

$root = dirname(__DIR__, 2);

try {
    require_once $root . '/modules/learning/classes/AIConfig.php';
    require_once $root . '/modules/learning/classes/OpenRouterClient.php';

    $traceId = '0123456789abcdef0123456789abcdef';

    $transport = static function (string $url, array $headers, string $body, int $timeout) use ($traceId): array {
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Provider body was not valid JSON.');
        }
        if (!str_contains($body, '"model"')) {
            throw new RuntimeException('Provider body omitted model.');
        }
        return [
            'status' => 200,
            'body' => '{"model":"test/model","choices":[{"message":{"content":"OK"}}],"usage":{"prompt_tokens":1,"completion_tokens":1}}',
            'error' => '',
        ];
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
    $result = $client->chat(
        [['role' => 'user', 'content' => 'Reply OK']],
        ['model' => 'test/model', 'trace_id' => $traceId, 'max_retries' => 0]
    );
    if (($result['trace_id'] ?? '') !== $traceId) {
        throw new RuntimeException('Provider result did not preserve the workflow trace_id.');
    }

    require_once $root . '/modules/learning/classes/AICourseContext.php';
    if (!method_exists(AICourseContext::class, 'build')) {
        throw new RuntimeException('AICourseContext::build() is missing.');
    }

    $generatorFile = file_get_contents($root . '/modules/learning/classes/AICourseGenerator.php');
    if (!is_string($generatorFile)
        || !str_contains($generatorFile, 'trace_id')
        || !str_contains($generatorFile, '$this->traceId')
    ) {
        throw new RuntimeException('AICourseGenerator did not add the persisted trace_id to provider options.');
    }

    $writerFile = file_get_contents($root . '/modules/learning/classes/AICourseWriter.php');
    if (!is_string($writerFile)
        || !str_contains($writerFile, 'trace_id')
        || !str_contains($writerFile, '$traceId')
    ) {
        throw new RuntimeException('AICourseWriter did not retain the workflow trace_id in audit metadata.');
    }

    echo "PASS trace correlation seam\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL trace correlation: ' . $e->getMessage() . "\n");
    exit(1);
}
