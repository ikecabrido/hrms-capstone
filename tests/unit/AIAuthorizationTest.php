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
    $adminOwn = AIAuthorization::scopeDecision(
        'admin',
        101,
        ['created_by' => 101]
    );
    if (!$adminOwn['allowed']) {
        throw new RuntimeException('Admin-owned job must be allowed.');
    }
    $adminOther = AIAuthorization::scopeDecision(
        'admin',
        101,
        ['created_by' => 202]
    );
    if ($adminOther['allowed']) {
        throw new RuntimeException('Cross-admin job access must be denied.');
    }
    $instructorAssigned = AIAuthorization::scopeDecision(
        'instructor',
        101,
        ['learner_id' => 202, 'assigned_learner_ids' => [202], 'owned_course_ids' => [501], 'course_id' => 501]
    );
    if (!$instructorAssigned['allowed']) {
        throw new RuntimeException('Assigned trainee and owned course must be allowed.');
    }
    $instructorUnassigned = AIAuthorization::scopeDecision(
        'instructor',
        101,
        ['learner_id' => 303, 'assigned_learner_ids' => [202], 'owned_course_ids' => [501], 'course_id' => 501]
    );
    if ($instructorUnassigned['allowed']) {
        throw new RuntimeException('Unassigned trainee must be denied.');
    }
    echo "PASS authorization scope seam\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL authorization scope: " . $e->getMessage() . "\n");
    exit(1);
}
