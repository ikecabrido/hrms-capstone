<?php

$root = dirname(__DIR__);
$filter = null;
$group = null;

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--filter=')) {
        $filter = substr($arg, 9);
    }
    if (str_starts_with($arg, '--group=')) {
        $group = substr($arg, 8);
    }
}

$tests = [
    'grounding_active_records' => 'tests/unit/AICourseContextTest.php',
    'evidence_provenance' => 'tests/unit/AICourseContextTest.php',
    'evidence_freshness' => 'tests/unit/AICourseContextTest.php',
    'authorization_scope' => 'tests/unit/AIAuthorizationTest.php',
    'privacy_redaction' => 'tests/unit/AIAuditTest.php',
    'provider_secrets' => 'tests/unit/OpenRouterClientTest.php',
    'reference_validation' => 'tests/unit/AICourseContextTest.php',
    'csrf_role_smoke' => 'tests/http/ai-scope-smoke.php',
    'course_writer_rollback_idempotency' => 'tests/integration/AICourseWriterTest.php',
    'trace_correlation' => 'tests/integration/AITraceCorrelationTest.php',
];

$selected = [];
if ($filter !== null) {
    if (!isset($tests[$filter])) {
        fwrite(STDERR, "Unknown phase1 filter: {$filter}\n");
        exit(2);
    }
    $selected[$filter] = $tests[$filter];
} elseif ($group === 'phase1') {
    foreach ($tests as $name => $path) {
        $selected[$name] = $path;
    }
} else {
    foreach ($tests as $name => $path) {
        $selected[$name] = $path;
    }
}

$failures = 0;
$unique = array_unique(array_values($selected));
foreach ($unique as $relative) {
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    $name = array_search($relative, $selected, true);
    $start = microtime(true);

    $process = proc_open([PHP_BINARY, $path], [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes, $root);

    if (!is_resource($process)) {
        fwrite(STDERR, "Unable to start test: {$relative}\n");
        $failures++;
        continue;
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $elapsed = round(microtime(true) - $start, 3);

    echo $stdout;
    if ($stderr !== '') {
        fwrite(STDERR, $stderr);
    }
    if ($status === 0) {
        echo "PASS {$relative} ({$elapsed}s)\n";
    } else {
        echo "FAIL {$relative} ({$elapsed}s, exit {$status})\n";
        $failures++;
    }
}

exit($failures === 0 ? 0 : 1);
