<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__FILE__, 6) . '/classes/quizsession.php';
require_once dirname(__FILE__, 8) . '/database/db.php';

// Persists exam-mode events (honor declaration, fullscreen denial, strikes)
// against the quiz session so strike counts survive page reloads and are
// visible to trainers in the integrity report.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

try {
    $learnerId = isset($_SESSION['employee_id']) ? (int) $_SESSION['employee_id'] : 0;
    if ($learnerId <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
        exit;
    }

    $sessionId = (int) ($_POST['session_id'] ?? 0);
    $type = trim((string) ($_POST['event_type'] ?? ''));
    if ($sessionId <= 0 || $type === '') {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Session ID and event type are required.']);
        exit;
    }

    $details = null;
    if (!empty($_POST['details'])) {
        $decoded = json_decode((string) $_POST['details'], true);
        if (is_array($decoded)) {
            $details = array_slice($decoded, 0, 10, true);
        }
    }

    $database = new Database();
    $pdo = $database->getConnection();
    $quizSession = new QuizSession($pdo);

    $result = $quizSession->logExamEvent(
        $sessionId,
        $learnerId,
        $type,
        $details,
        $_SERVER['REMOTE_ADDR'] ?? null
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
        'message' => 'Failed to record the exam event.',
        'error' => $e->getMessage(),
    ]);
}
exit;
