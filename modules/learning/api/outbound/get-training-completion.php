<?php
/**
 * Outbound: get-training-completion.php
 * Returns Learning & Development training completion data for Performance Management.
 * Destination table: pm_employee_training (completion_status, final_score, certificate_status)
 *
 * GET /api/outbound/get-training-completion.php
 * Header: X-API-Key: <key>  |  Authorization: Bearer <key>
 * Params: learner_id (optional), course_id (optional), status (optional)
 */
header('Content-Type: application/json; charset=utf-8');
require_once dirname(__FILE__, 3) . '/classes/apiauth.php';
require_once dirname(__FILE__, 3) . '/classes/integrationlog.php';
require_once dirname(__FILE__, 5) . '/database/db.php';

// ── Delta-fetch support: optional `since` param for polling loops ──
// Consumers can pass ?since=YYYY-MM-DD HH:MM:SS to receive only rows
// changed after that timestamp, enabling incremental refresh without
// re-fetching the full dataset on every poll.
$since = null;
if (!empty($_GET['since'])) {
    $since = DateTime::createFromFormat('!Y-m-d H:i:s', $_GET['since']);
    if (!$since) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'since must use YYYY-MM-DD HH:MM:SS']);
        exit;
    }
}

try {
    $db = new Database();
    $pdo = $db->getConnection();

    // 1. Authenticate
    ApiAuth::requireAuth($pdo, 'learning-development');

    // 2. Query enrollment + completion data
    $where = "WHERE 1=1";
    $params = [];

    if ($since !== null) {
        $where .= " AND e.enrolled_at >= :since";
        $params[':since'] = $since->format('Y-m-d H:i:s');
    }

    if (!empty($_GET['learner_id'])) {
        $where .= " AND e.learner_id = :lid";
        $params[':lid'] = (int)$_GET['learner_id'];
    }
    if (!empty($_GET['course_id'])) {
        $where .= " AND e.course_id = :cid";
        $params[':cid'] = (int)$_GET['course_id'];
    }
    if (!empty($_GET['status'])) {
        $where .= " AND e.status = :status";
        $params[':status'] = $_GET['status'];
    }

    $stmt = $pdo->prepare("
        SELECT
            e.learner_id AS employee_id,
            e.course_id AS training_id,
            e.status AS ld_status,
            CASE
                WHEN e.status = 'completed' THEN 'Completed'
                WHEN e.status = 'in_progress' THEN 'In Progress'
                ELSE 'Pending'
            END AS completion_status,
            e.enrolled_at AS assigned_date,
            e.completed_at AS end_date,
            COALESCE(cert.verification_code, NULL) AS certificate_code,
            CASE WHEN cert.id IS NOT NULL THEN 'Issued' ELSE 'Not Issued' END AS certificate_status,
            COALESCE(avg_score.avg_score, 0) AS final_score,
            (SELECT tr.status FROM ld_training_recommendation tr
              WHERE tr.employee_id = e.learner_id AND tr.course_id = e.course_id
              ORDER BY tr.id DESC LIMIT 1) AS recommendation_status,
            (SELECT tr.source FROM ld_training_recommendation tr
              WHERE tr.employee_id = e.learner_id AND tr.course_id = e.course_id
              ORDER BY tr.id DESC LIMIT 1) AS recommendation_source,
            (SELECT tr.external_reference_id FROM ld_training_recommendation tr
              WHERE tr.employee_id = e.learner_id AND tr.course_id = e.course_id
              ORDER BY tr.id DESC LIMIT 1) AS recommendation_external_reference_id
        FROM ld_enrollment e
        /*
         * Certificates correlate to the enrollment that produced them (issuance is
         * guarded per completed_enrollment_id), so this cannot duplicate a row.
         */
        LEFT JOIN ld_certificate cert ON cert.completed_enrollment_id = e.id
        /*
         * The score must belong to this enrollment's course. The previous version
         * grouped by (learner_id, module_id) and joined on learner_id alone, which both
         * multiplied each enrollment by the number of modules the learner had attempted
         * and reported their average score across every course instead of this one.
         */
        LEFT JOIN (
            SELECT qa.learner_id, m.course_id, ROUND(AVG(qa.score), 2) AS avg_score
            FROM ld_quiz_attempt qa
            JOIN ld_quiz q ON q.id = qa.quiz_id
            JOIN ld_module m ON m.id = q.module_id
            GROUP BY qa.learner_id, m.course_id
        ) avg_score ON avg_score.learner_id = e.learner_id AND avg_score.course_id = e.course_id
        $where
        ORDER BY e.enrolled_at DESC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // 3. Format to match pm_employee_training shape
    $formatted = array_map(function ($row) {
        return [
            'employee_id'       => (int)$row['employee_id'],
            'training_id'       => (int)$row['training_id'],
            'completion_status' => $row['completion_status'],
            'completion_percentage' => $row['ld_status'] === 'completed' ? 100.00 : ($row['ld_status'] === 'in_progress' ? 50.00 : 0.00),
            'final_score'       => (float)$row['final_score'],
            'certificate_status' => $row['certificate_status'],
            'recommendation_status' => $row['recommendation_status'] ?? null,
            'recommendation_source' => $row['recommendation_source'] ?? null,
            'recommendation_external_reference_id' => $row['recommendation_external_reference_id'] ?? null,
            'assigned_date'     => $row['assigned_date'],
            'end_date'          => $row['end_date'],
        ];
    }, $rows);

    // 4. Freshness header for polling consumers (X-Data-As-Of)
    $fetchedAt = new DateTime();
    header('X-Data-As-Of: ' . $fetchedAt->format('Y-m-d H:i:s'));
    header('Cache-Control: no-cache, must-revalidate');

    // 5. Log
    $log = new IntegrationLog($pdo);
    $log->logCall('outbound', 'learning-development', 'get-training-completion', 'success', [
        'count' => count($formatted),
        'filters' => $_GET,
        'since' => $since ? $since->format('Y-m-d H:i:s') : null,
    ]);

    echo json_encode([
        'success' => true,
        'data' => $formatted,
        'count' => count($formatted),
        'fetched_at' => $fetchedAt->format('Y-m-d H:i:s'),
        'filters' => ['since' => $since ? $since->format('Y-m-d H:i:s') : null],
    ]);
} catch (Exception $e) {
    http_response_code(500);
    $payload = ['success' => false, 'error' => $e->getMessage()];
    if (isset($pdo) && isset($log)) {
        $log->logCall('outbound', 'learning-development', 'get-training-completion', 'failed', $payload, $e->getMessage());
    }
    echo json_encode($payload);
}
