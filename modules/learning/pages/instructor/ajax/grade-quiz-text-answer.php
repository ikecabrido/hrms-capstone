<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__FILE__, 4) . '/classes/quizsession.php';
require_once dirname(__FILE__, 4) . '/classes/LearningRole.php';
require_once dirname(__FILE__, 4) . '/classes/CSRF.php';
require_once dirname(__FILE__, 6) . '/database/db.php';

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
        echo json_encode(['success' => false, 'message' => 'Only trainers and administrators can grade written answers.']);
        exit;
    }

    $sessionId = (int) ($_POST['session_id'] ?? 0);
    $questionId = (int) ($_POST['question_id'] ?? 0);
    $gradePctRaw = trim((string) ($_POST['grade_pct'] ?? ''));
    $comment = isset($_POST['grader_comment']) ? (string) $_POST['grader_comment'] : null;

    if ($sessionId <= 0 || $questionId <= 0 || $gradePctRaw === '' || !is_numeric($gradePctRaw)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Session, question and a numeric grade (0-100) are required.']);
        exit;
    }

    // Scope: the session's course instructor (or admin) grades its answers.
    $scopeStmt = $pdo->prepare(
        "SELECT qs.id, c.instructor_id AS course_instructor_id
           FROM ld_quiz_session qs
           LEFT JOIN ld_quiz qz ON qs.item_type = 'quiz' AND qz.id = qs.reference_id
           LEFT JOIN ld_evaluation ev ON qs.item_type = 'evaluation' AND ev.id = qs.reference_id
           LEFT JOIN ld_module m ON m.id = qz.module_id
           LEFT JOIN ld_course c ON c.id = COALESCE(m.course_id, ev.course_id)
          WHERE qs.id = :session_id LIMIT 1"
    );
    $scopeStmt->execute([':session_id' => $sessionId]);
    $scoped = $scopeStmt->fetch(PDO::FETCH_ASSOC);
    if (!$scoped) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Quiz attempt not found.']);
        exit;
    }
    if ($role !== 'admin' && (int) ($scoped['course_instructor_id'] ?? 0) !== $employeeId) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'This attempt is outside your instructor scope.']);
        exit;
    }

    $result = (new QuizSession($pdo))->gradeTextAnswer(
        $sessionId,
        $questionId,
        (float) $gradePctRaw,
        $comment,
        $employeeId
    );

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
        'message' => 'Failed to grade the written answer.',
        'error' => $e->getMessage(),
    ]);
    exit;
}
