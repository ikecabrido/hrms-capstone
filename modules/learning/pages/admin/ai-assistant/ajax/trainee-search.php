<?php
$ctx = require __DIR__ . '/_bootstrap.php';
aiEndpointPostOnly();
CSRF::requireValid();

require_once dirname(__DIR__, 4) . '/classes/AICourseContext.php';

$query = trim((string) ($_POST['q'] ?? ''));

try {
    $result = (new AICourseContext($ctx['pdo']))->searchTrainees($query, 10);
    if (($result['success'] ?? false) === true && is_array($result['trainees'] ?? null)) {
        $allowed = [];
        foreach ($result['trainees'] as $trainee) {
            $decision = $ctx['authorization']->authorizeLearner(
                $ctx['role'],
                $ctx['employeeId'],
                (int) ($trainee['id'] ?? 0)
            );
            if ($decision['allowed']) {
                $allowed[] = $trainee;
            }
        }
        $result['trainees'] = $allowed;
    }
    aiEndpointJson(200, $result);
} catch (Throwable $e) {
    aiEndpointError(500, 'Trainee search could not be completed.');
}
