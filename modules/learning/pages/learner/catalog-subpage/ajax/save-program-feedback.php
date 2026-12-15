<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__FILE__, 5) . '/classes/programfeedback.php';
require_once dirname(__FILE__, 5) . '/classes/CSRF.php';
require_once dirname(__FILE__, 7) . '/database/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

CSRF::requireValid();

try {
    $learnerId = isset($_SESSION['employee_id']) ? (int) $_SESSION['employee_id'] : 0;
    if ($learnerId <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
        exit;
    }

    $database = new Database();
    $pdo = $database->getConnection();
    $feedback = new ProgramFeedback($pdo);

    if (!$feedback->schemaReady()) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'Program feedback is not available yet. Ask an administrator to apply modules/learning/sql/add_trainee_feedback_observation_2026-12-15.sql.',
        ]);
        exit;
    }

    $input = $_POST;
    $input['employee_id'] = $learnerId;
    $input['submitted'] = !empty($_POST['submitted']);
    $input['trainer_scores'] = isset($_POST['trainer_scores']) && is_array($_POST['trainer_scores']) ? $_POST['trainer_scores'] : [];
    $input['answers'] = isset($_POST['answers']) && is_array($_POST['answers']) ? $_POST['answers'] : [];

    $result = $feedback->save($input);

    if (!empty($result['success'])) {
        echo json_encode($result);
        exit;
    }

    http_response_code(422);
    echo json_encode($result);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to save your feedback.',
        'error' => $e->getMessage(),
    ]);
}
exit;
