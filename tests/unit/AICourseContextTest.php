<?php

$root = dirname(__DIR__, 2);
$fixture = require $root . '/tests/fixtures/phase1.php';

$assertions = 0;
$fail = static function (string $message) use (&$assertions): void {
    $assertions++;
    throw new RuntimeException($message);
};
$assert = static function (bool $condition, string $message) use (&$fail): void {
    if (!$condition) {
        $fail($message);
    }
};

try {
    $policyFile = $root . '/modules/learning/classes/AIEvidencePolicy.php';
    $contextFile = $root . '/modules/learning/classes/AICourseContext.php';
    $assert(is_file($policyFile), 'AIEvidencePolicy.php is missing.');
    $assert(is_file($contextFile), 'AICourseContext.php is missing.');

    require_once $contextFile;
    $assert(class_exists('AICourseContext'), 'AICourseContext class is missing.');

    $assert($fixture['evidence']['live']['freshness'] === 'current', 'Live evidence fixture must be current.');
    $assert($fixture['evidence']['snapshot_stale']['freshness'] === 'stale', 'Stale evidence fixture must be stale.');
    echo "PASS grounding evidence fixtures\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL grounding evidence: " . $e->getMessage() . "\n");
    exit(1);
}
