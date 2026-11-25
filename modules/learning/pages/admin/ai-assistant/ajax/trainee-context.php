<?php
$ctx = require __DIR__ . '/_bootstrap.php';
aiEndpointPostOnly();
CSRF::requireValid();

require_once dirname(__DIR__, 4) . '/classes/AICourseContext.php';
require_once dirname(__DIR__, 4) . '/classes/AIEvidencePolicy.php';

$employeeId = (int) ($_POST['employee_id'] ?? 0);
$selectedSkillIds = $_POST['selected_skill_ids'] ?? [];
$excludedEvidence = $_POST['excluded'] ?? [];

if (!is_array($selectedSkillIds)) {
    $selectedSkillIds = [$selectedSkillIds];
}
if (!is_array($excludedEvidence)) {
    $excludedEvidence = [$excludedEvidence];
}

try {
    $scope = $ctx['authorization']->authorizeLearner(
        $ctx['role'],
        $ctx['employeeId'],
        $employeeId
    );
    if (!$scope['allowed']) {
        aiEndpointJson((int) $scope['status'], [
            'success' => false,
            'message' => (string) $scope['message'],
        ]);
    }
    $result = (new AICourseContext($ctx['pdo']))->build(
        $employeeId,
        array_slice($selectedSkillIds, 0, 50),
        array_slice($excludedEvidence, 0, 20)
    );
    if (($result['success'] ?? false) === true) {
        $policyContext = [
            'employee_status' => 'Active',
            'skill_source' => $result['provider_context']['skills']['source'] ?? 'limited',
            'skill_snapshot_age_days' => 0,
            'limited_evidence' => $result['provider_context']['limited_evidence'] ?? false,
            'evidence' => $result['provider_context']['evidence'] ?? [],
        ];
        $policy = (new AIEvidencePolicy())->evaluate($policyContext, 'learning_context_preview');
        if (!$policy['allowed']) {
            aiEndpointJson(422, [
                'success' => false,
                'message' => 'Critical trainee evidence is stale or missing.',
                'blocking' => $policy['blocking'],
                'warnings' => $policy['warnings'],
            ]);
        }
    }
    aiEndpointJson($result['success'] ? 200 : 422, $result);
} catch (Throwable $e) {
    aiEndpointError(500, 'The trainee context could not be prepared.');
}
