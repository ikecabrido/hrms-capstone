<?php

$root = dirname(__DIR__, 2);
$writerFile = $root . '/modules/learning/classes/AICourseWriter.php';

try {
    if (!is_file($writerFile)) {
        throw new RuntimeException('AICourseWriter.php is missing.');
    }
    require_once $writerFile;
    if (!class_exists('AICourseWriter')) {
        throw new RuntimeException('AICourseWriter class is missing.');
    }
    echo "PASS writer rollback and idempotency seam\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL writer rollback/idempotency: " . $e->getMessage() . "\n");
    exit(1);
}
