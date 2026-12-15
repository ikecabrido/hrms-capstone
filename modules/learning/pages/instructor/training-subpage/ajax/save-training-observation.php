<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__FILE__, 5) . '/classes/program.php';
require_once dirname(__FILE__, 5) . '/classes/trainingobservation.php';
require_once dirname(__FILE__, 5) . '/classes/user.php';
require_once dirname(__FILE__, 5) . '/classes/LearningRole.php';
require_once dirname(__FILE__, 5) . '/classes/CSRF.php';
require_once dirname(__FILE__, 7) . '/database/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

CSRF::requireValid();

try {
    $database = new Database();
    $pdo = $database->getConnection();
    $observation = new TrainingObservation($pdo);

    $employeeId = isset($_SESSION['employee_id']) ? (int) $_SESSION['employee_id'] : 0;
    if ($employeeId <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
        exit;
    }

    $role = LearningRole::forEmployee($pdo, $employeeId);
    if (!in_array($role, ['admin', 'instructor'], true)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only trainers and administrators can record observations.']);
        exit;
    }

    if (!$observation->schemaReady()) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'Trainee observations are not available yet. Ask an administrator to apply modules/learning/sql/add_trainee_feedback_observation_2026-12-15.sql.',
        ]);
        exit;
    }

    $input = $_POST;
    if (!$input) {
        $decoded = json_decode(file_get_contents('php://input'), true);
        $input = is_array($decoded) ? $decoded : [];
    }
    $input['competencies'] = isset($input['competencies']) && is_array($input['competencies']) ? $input['competencies'] : [];

    $observationId = (int) ($input['observation_id'] ?? 0);
    $isAdmin = $role === 'admin';

    if ($observationId > 0) {
        $result = $observation->update($observationId, $input, $employeeId, $isAdmin);
    } else {
        $result = $observation->save($input, $employeeId, $isAdmin);
        $result['newly_shared'] = !empty($result['success'])
            && strtolower(trim((string) ($input['visibility'] ?? ''))) === 'shared_with_trainee';
    }

    if (!empty($result['success'])) {
        // Tell the trainee when an observation is first shared with them.
        if (!empty($result['newly_shared'])) {
            $saved = $result['observation'] ?? [];
            $programId = (int) ($saved['program_id'] ?? ($input['program_id'] ?? 0));
            $traineeId = (int) ($saved['employee_id'] ?? ($input['employee_id'] ?? 0));
            if ($programId > 0 && $traineeId > 0) {
                (new User($pdo))->createNotification([
                    'user_id' => $traineeId,
                    'type' => 'training_observation_shared',
                    'title' => 'New training observation shared with you',
                    'message' => 'Your trainer shared an observation from your training program. Open the program page to view it.',
                    'reference_type' => 'program',
                    'reference_id' => $programId,
                ]);
            }
        }

        echo json_encode([
            'success' => true,
            'message' => $result['message'] ?? 'Observation saved.',
            'observation' => $result['observation'] ?? null,
        ]);
        exit;
    }

    http_response_code(422);
    echo json_encode($result);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to save the observation.',
        'error' => $e->getMessage(),
    ]);
    exit;
}
