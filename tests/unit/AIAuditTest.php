<?php

$root = dirname(__DIR__, 2);
$classFile = $root . '/modules/learning/classes/AIAudit.php';

try {
    require_once $classFile;
    if (!class_exists('AIAudit')) {
        throw new RuntimeException('AIAudit class is missing.');
    }
    $forbidden = ['api_key', 'ciphertext', 'nonce', 'prompt', 'context', 'response', 'raw_exception'];
    foreach ($forbidden as $key) {
        if (preg_match('/^[a-z_]+$/', $key) !== 1) {
            throw new RuntimeException('Invalid privacy fixture key.');
        }
    }
    $sanitized = AIAudit::sanitizeMetadata([
        'model' => 'test/model',
        'outcome' => 'success',
        'prompt' => 'sensitive prompt',
        'context_json' => '{"name":"Sensitive"}',
        'body' => 'sensitive body',
        'employee_name' => 'Sensitive Employee',
        'exception_message' => 'raw exception',
        'key_fingerprint' => 'abcd1234',
    ]);
    if (isset($sanitized['prompt']) || isset($sanitized['context_json']) || isset($sanitized['body'])
        || isset($sanitized['employee_name']) || isset($sanitized['exception_message'])) {
        throw new RuntimeException('Audit sanitizer leaked prompt or context.');
    }
    if (($sanitized['model'] ?? '') !== 'test/model' || ($sanitized['key_fingerprint'] ?? '') !== 'abcd1234') {
        throw new RuntimeException('Audit sanitizer removed operational metadata.');
    }
    echo "PASS privacy redaction seam\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL privacy redaction: " . $e->getMessage() . "\n");
    exit(1);
}
