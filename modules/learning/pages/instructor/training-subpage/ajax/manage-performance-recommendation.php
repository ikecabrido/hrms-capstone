<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__FILE__, 5) . '/classes/trainingrecommendation.php';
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

    $employeeId = isset($_SESSION['employee_id']) ? (int) $_SESSION['employee_id'] : 0;
    if ($employeeId <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
        exit;
    }

    $role = LearningRole::forEmployee($pdo, $employeeId);
    if (!in_array($role, ['admin', 'instructor'], true)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only trainers and administrators can manage recommendations.']);
        exit;
    }
    $isAdmin = $role === 'admin';

    $service = new TrainingRecommendation($pdo);
    $action = trim((string) ($_POST['action'] ?? ''));
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'sync') {
        $changed = $service->syncFromEnrollments($employeeId, $isAdmin);
        echo json_encode(['success' => true, 'message' => $changed . ' recommendation(s) synced from enrollments.', 'changed' => $changed]);
        exit;
    }

    if ($id <= 0 || !in_array($action, ['invite', 'decline'], true)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'A valid action and recommendation are required.']);
        exit;
    }

    $result = $action === 'invite'
        ? $service->inviteAgain($id, $employeeId, $isAdmin)
        : $service->decline($id, $employeeId, $isAdmin);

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
        'message' => 'Failed to update the recommendation.',
        'error' => $e->getMessage(),
    ]);
    exit;
}
