<?php

$root = dirname(__DIR__, 2);
$bootstrap = $root . '/modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php';
$jobEndpoint = $root . '/modules/learning/pages/admin/ai-assistant/ajax/job.php';

try {
    if (!is_file($bootstrap) || !is_file($jobEndpoint)) {
        throw new RuntimeException('AI endpoint seam is missing.');
    }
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
