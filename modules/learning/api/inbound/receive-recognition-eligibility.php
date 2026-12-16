<?php
/**
 * Inbound: receive-recognition-eligibility.php
 * Receives recognition approvals from Employee Engagement (eer_recognitions).
 * If status = 'approved', auto-enrolls the recipient in category-matched courses.
 * Source table: eer_recognitions (receiver_id, status, category)
 *
 * POST /api/inbound/receive-recognition-eligibility.php
 * Header: X-API-Key: <key>
 * Body (JSON): { recognition_id, receiver_id, status, category, points }
 */
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

require_once dirname(__FILE__, 3) . '/classes/apiauth.php';
require_once dirname(__FILE__, 3) . '/classes/integrationlog.php';
require_once dirname(__FILE__, 3) . '/classes/enrollment.php';
require_once dirname(__FILE__, 3) . '/classes/coursemap.php';
require_once dirname(__FILE__, 5) . '/database/db.php';

try {
    $db = new Database();
    $pdo = $db->getConnection();

    ApiAuth::requireAuth($pdo, 'employee-engagement');

    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid JSON payload']);
        exit;
    }

    $requiredFields = ['recognition_id', 'receiver_id', 'status'];
    foreach ($requiredFields as $field) {
        if (empty($input[$field])) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => "Missing required field: $field"]);
            exit;
        }
    }

    $recognitionId = (int)$input['recognition_id'];
    $receiverId = (int)$input['receiver_id'];
    $status = $input['status'];
    $category = $input['category'] ?? 'general';
    $points = (int)($input['points'] ?? 0);

    // Idempotency check
    $log = new IntegrationLog($pdo);
    $extRefId = "eer-rec-{$recognitionId}";
    if ($log->isDuplicate('employee-engagement', $extRefId)) {
        echo json_encode(['success' => true, 'message' => 'Already processed', 'duplicate' => true]);
        exit;
    }

    // Only process approved recognitions
    if ($status !== 'approved') {
        $log->logCall('inbound', 'employee-engagement', 'receive-recognition-eligibility', 'success', $input);
        echo json_encode(['success' => true, 'message' => "Recognition status is '$status', no action taken"]);
        exit;
    }

    // Receiver must exist in the shared HRMS database before we record anything.
    $employeeStmt = $pdo->prepare('SELECT 1 FROM em_employees WHERE employee_id = :id LIMIT 1');
    $employeeStmt->execute([':id' => $receiverId]);
    if (!$employeeStmt->fetchColumn()) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => "Employee #$receiverId was not found in this system."]);
        exit;
    }

    // Look up mapped courses for this recognition category
    $courseMap = new CourseMap($pdo);
    $courses = $courseMap->getCoursesForRecognitionCategory($category);

    // No mapping yet: acknowledge WITHOUT marking processed, so the sender
    // can safely retry after an admin maps this category to a course.
    if (!$courses) {
        $log->logCall('inbound', 'employee-engagement', 'receive-recognition-eligibility', 'success', $input);
        echo json_encode([
            'success' => true,
            'message' => "No courses are mapped for recognition category '$category' yet.",
            'warning' => 'no_mapped_courses',
            'courses_found' => 0,
            'enrolled' => 0,
        ]);
        exit;
    }

    $enrolled = 0;
    $enrollmentResults = [];
    $enrollment = new Enrollment($pdo);

    // Record each unlock (ld_recognition_unlock) — 'redeemed' when the reward
    // translated into an actual enrollment, otherwise 'unlocked' (granted but unused).
    $unlockStmt = $pdo->prepare(
        'INSERT INTO ld_recognition_unlock
            (learner_id, course_id, recognition_category, external_reference_id, status, redeemed_at)
         VALUES
            (:learner_id, :course_id, :recognition_category, :external_reference_id, :status, :redeemed_at)'
    );

    foreach ($courses as $course) {
        $result = $enrollment->invite($receiverId, (int)$course['course_id'], 0);
        $enrollmentResults[] = [
            'course_id' => (int)$course['course_id'],
            'course_title' => $course['course_title'],
            'result' => $result,
        ];
        $redeemed = false;
        if ($result['success']) {
            $enrolled++;
            $redeemed = true;
        } else {
            // Invite failed because an enrollment already exists: the reward
            // course is already accessible, so count it as redeemed.
            $existingEnrollment = $enrollment->getByLearnerAndCourse($receiverId, (int)$course['course_id']);
            if ($existingEnrollment && ($existingEnrollment['status'] ?? '') !== 'withdrawn') {
                $redeemed = true;
            }
        }

        $unlockStmt->execute([
            ':learner_id'           => $receiverId,
            ':course_id'            => (int)$course['course_id'],
            ':recognition_category' => $category,
            ':external_reference_id'=> $extRefId,
            ':status'               => $redeemed ? 'redeemed' : 'unlocked',
            ':redeemed_at'          => $redeemed ? date('Y-m-d H:i:s') : null,
        ]);
    }

    $log->markProcessed('employee-engagement', $extRefId, 'recognition_eligibility');
    $log->logCall('inbound', 'employee-engagement', 'receive-recognition-eligibility', 'success', $input);

    echo json_encode([
        'success' => true,
        'message' => "Processed recognition #$recognitionId for employee #$receiverId",
        'recognition_category' => $category,
        'points' => $points,
        'courses_found' => count($courses),
        'enrolled' => $enrolled,
        'details' => $enrollmentResults,
    ]);
} catch (Exception $e) {
    http_response_code(500);
    if (isset($log)) {
        $log->logCall('inbound', 'employee-engagement', 'receive-recognition-eligibility', 'failed', $input ?? null, $e->getMessage());
    }
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
