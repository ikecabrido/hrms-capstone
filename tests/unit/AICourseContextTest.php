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

    require_once $policyFile;
    require_once $contextFile;
    $assert(class_exists('AICourseContext'), 'AICourseContext class is missing.');
    $assert(class_exists('AIEvidencePolicy'), 'AIEvidencePolicy class is missing.');

    $assert($fixture['evidence']['live']['freshness'] === 'current', 'Live evidence fixture must be current.');
    $assert($fixture['evidence']['snapshot_stale']['freshness'] === 'stale', 'Stale evidence fixture must be stale.');

    $policy = new AIEvidencePolicy();
    $blocked = $policy->evaluate([
        'employee_status' => 'Active',
        'skill_source' => 'snapshot',
        'skill_snapshot_age_days' => 120,
        'evidence' => [
            ['key' => 'active_employee', 'source' => 'live', 'as_of' => '2026-11-26', 'freshness' => 'current', 'coverage' => 'complete', 'critical' => true],
            ['key' => 'skill_snapshot', 'source' => 'snapshot', 'as_of' => '2026-07-29', 'freshness' => 'stale', 'coverage' => 'limited', 'critical' => true],
        ],
    ], 'learning_recommendation');
    $assert($blocked['allowed'] === false, 'Stale critical evidence must block consequential actions.');
    $missing = $policy->evaluate([
        'employee_status' => 'Active',
        'skill_source' => 'limited',
        'limited_evidence' => true,
        'evidence' => [
            ['key' => 'snapshot', 'source' => 'none', 'as_of' => null, 'freshness' => 'missing', 'coverage' => 'missing', 'critical' => true],
        ],
    ], 'course_generation');
    $assert($missing['allowed'] === false, 'Missing critical evidence must block provider actions.');

    $providerSafe = AICourseContext::minimizeContext([
        'trainee' => [
            'employee_id' => 202,
            'name' => 'Sensitive Name',
            'department' => 'Sensitive Department',
            'position' => 'Sensitive Position',
            'hire_date' => '2020-01-01',
            'employment_status' => 'Active',
        ],
        'skills' => [
            'source' => 'live',
            'acquired' => ['PHP'],
            'gaps' => ['Leadership'],
            'selected' => ['Leadership'],
            'catalog' => [['id' => 601, 'name' => 'PHP']],
        ],
    ]);
    $serialized = json_encode($providerSafe);
    $assert(str_contains($serialized, '"employee_id":202'), 'Stable employee_id is required in provider-safe context.');
    $assert(!str_contains($serialized, 'Sensitive Name'), 'Trainee name leaked into provider-safe context.');
    $assert(!str_contains($serialized, 'Sensitive Department'), 'Department leaked into provider-safe context.');
    $assert(!str_contains($serialized, 'Sensitive Position'), 'Position leaked into provider-safe context.');
    echo "PASS grounding evidence fixtures\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL grounding evidence: " . $e->getMessage() . "\n");
    exit(1);
}
