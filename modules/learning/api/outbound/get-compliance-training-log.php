<?php
/**
 * Outbound: get-compliance-training-log.php
 * Returns compliance-tagged training completions for Learning Compliance (lc_trainings).
 * Courses tagged as compliance via is_compliance_required (fallback: category string).
 *
 * GET /api/outbound/get-compliance-training-log.php
 * Header: X-API-Key: <key>
 * Params: employee_id (optional), status (optional)
 */
header('Content-Type: application/json; charset=utf-8');
require_once dirname(__FILE__, 3) . '/classes/apiauth.php';
require_once dirname(__FILE__, 3) . '/classes/integrationlog.php';
require_once dirname(__FILE__, 5) . '/database/db.php';

// ── Delta-fetch support: optional `since` param for polling loops ──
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

    ApiAuth::requireAuth($pdo, 'learning-development');

    // Compliance courses = flagged is_compliance_required, with category-string fallback for legacy rows
    $where = "WHERE (c.is_compliance_required = 1 OR c.category IN ('Compliance','compliance','Safety'))";
    $params = [];

    if ($since !== null) {
        $where .= " AND e.enrolled_at >= :since";
        $params[':since'] = $since->format('Y-m-d H:i:s');
    }

    if (!empty($_GET['employee_id'])) {
        $where .= " AND e.learner_id = :eid";
        $params[':eid'] = (int)$_GET['employee_id'];
    }
    if (!empty($_GET['status'])) {
        $where .= " AND e.status = :status";
        $params[':status'] = $_GET['status'];
    }

    $stmt = $pdo->prepare("
        SELECT
            e.learner_id AS employee_id,
            c.title AS training_name,
            c.category AS training_type,
            e.completed_at AS date_completed,
            COALESCE(cert.valid_until, DATE_ADD(e.completed_at, INTERVAL 1 YEAR)) AS expiry_date,
            CASE
                WHEN e.status = 'completed' THEN 'Completed'
                WHEN e.status = 'in_progress' THEN 'In Progress'
                WHEN c.enrollment_deadline < NOW() AND e.status != 'completed' THEN 'Expired'
                ELSE 'Pending'
            END AS status,
            e.enrolled_at AS created_at
        FROM ld_enrollment e
        JOIN ld_course c ON c.id = e.course_id
        LEFT JOIN ld_certificate cert
            ON cert.learner_id = e.learner_id AND cert.course_id = e.course_id AND cert.status = 'active'
        $where
        ORDER BY e.completed_at DESC
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Format to match lc_trainings shape
    $formatted = array_map(function ($row) {
        return [
            'employee_id'   => (int)$row['employee_id'],
            'training_name' => $row['training_name'],
            'training_type' => $row['training_type'],
            'date_completed' => $row['date_completed'] ? date('Y-m-d', strtotime($row['date_completed'])) : null,
            'expiry_date'   => $row['expiry_date'] ? date('Y-m-d', strtotime($row['expiry_date'])) : null,
            'status'        => $row['status'],
        ];
    }, $rows);

    $log = new IntegrationLog($pdo);
    $log->logCall('outbound', 'learning-development', 'get-compliance-training-log', 'success', [
        'count' => count($formatted),
        'filters' => $_GET,
        'since' => $since ? $since->format('Y-m-d H:i:s') : null,
    ]);

    // Freshness header for polling consumers
    $fetchedAt = new DateTime();
    header('X-Data-As-Of: ' . $fetchedAt->format('Y-m-d H:i:s'));
    header('Cache-Control: no-cache, must-revalidate');

    echo json_encode(['success' => true, 'data' => $formatted, 'count' => count($formatted), 'fetched_at' => $fetchedAt->format('Y-m-d H:i:s'), 'filters' => ['since' => $since ? $since->format('Y-m-d H:i:s') : null]]);
} catch (Exception $e) {
    http_response_code(500);
    if (isset($pdo) && isset($log)) {
        $log->logCall('outbound', 'learning-development', 'get-compliance-training-log', 'failed', null, $e->getMessage());
    }
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
