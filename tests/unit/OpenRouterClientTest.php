<?php

$root = dirname(__DIR__, 2);
$classFile = $root . '/modules/learning/classes/OpenRouterClient.php';

try {
    require_once $classFile;
    if (!class_exists('OpenRouterClient')) {
        throw new RuntimeException('OpenRouterClient class is missing.');
    }
    echo "PASS provider secret seam\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL provider secret: " . $e->getMessage() . "\n");
    exit(1);
}
