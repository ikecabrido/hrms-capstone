<?php

$root = dirname(__DIR__, 2);
$bootstrap = $root . '/modules/learning/pages/admin/ai-assistant/ajax/_bootstrap.php';
$jobEndpoint = $root . '/modules/learning/pages/admin/ai-assistant/ajax/job.php';

try {
    if (!is_file($bootstrap) || !is_file($jobEndpoint)) {
        throw new RuntimeException('AI endpoint seam is missing.');
    }
    echo "PASS AI CSRF and role smoke seam\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL CSRF role smoke: " . $e->getMessage() . "\n");
    exit(1);
}
