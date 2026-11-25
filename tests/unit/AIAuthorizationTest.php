<?php

$root = dirname(__DIR__, 2);
$classFile = $root . '/modules/learning/classes/AIAuthorization.php';

try {
    if (!is_file($classFile)) {
        throw new RuntimeException('AIAuthorization.php is missing.');
    }
    require_once $classFile;
    if (!class_exists('AIAuthorization')) {
        throw new RuntimeException('AIAuthorization class is missing.');
    }
    echo "PASS authorization scope seam\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL authorization scope: " . $e->getMessage() . "\n");
    exit(1);
}
