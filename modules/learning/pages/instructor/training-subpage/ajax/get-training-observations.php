<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__FILE__, 5) . '/classes/program.php';
require_once dirname(__FILE__, 5) . '/classes/trainingobservation.php';
require_once dirname(__FILE__, 5) . '/classes/LearningRole.php';
require_once dirname(__FILE__, 7) . '/database/db.php';

try {
    $database = new Database();
    $pdo = $database->getConnection();

    $employeeId = isset($_SESSION['employee_id']) ? (int) $_SESSION['employee_id'] : 0;
    if ($employeeId <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
        exit;
    }

    $role = LearningRole::forEmployee($pdo, $employeeId);
    if (!in_array($role, ['admin', 'instructor'], true)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only trainers and administrators can view observations.']);
        exit;
    }

    $programId = (int) ($_GET['program_id'] ?? 0);
    $traineeId = (int) ($_GET['employee_id'] ?? 0);
    if ($programId <= 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'A valid program is required.']);
        exit;
    }

    $program = new Program($pdo);
    $isAdmin = $role === 'admin';
    if (!$program->canEvaluate($programId, $employeeId, $isAdmin)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'You are not assigned to this program.']);
        exit;
    }

    $observation = new TrainingObservation($pdo);
    if (!$observation->schemaReady()) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Trainee observations are not available yet.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'observations' => $observation->listForProgram($programId, $employeeId, $isAdmin, $traineeId),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to load observations.',
        'error' => $e->getMessage(),
    ]);
    exit;
}
