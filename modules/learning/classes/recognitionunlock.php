<?php

include_once __DIR__ . '/../../../database/db.php';
include_once __DIR__ . '/enrollment.php';

/**
 * Employee Engagement -> Learning recognition rewards
 * (`ld_recognition_unlock`, written by the inbound recognition API).
 *
 * Trainer/admin management: list, redeem (invite into the mapped course —
 * or mark redeemed when an enrollment already exists), expire stale
 * unlocks, and sync from enrollments. Scope: admins see all; instructors
 * only unlocks for courses they instruct.
 */
class RecognitionUnlock
{
    public const STATUSES = ['unlocked', 'redeemed', 'expired'];

    private PDO $conn;

    public function __construct($pdo = null)
    {
        if ($pdo instanceof PDO) {
            $this->conn = $pdo;
            return;
        }

        $database = new Database();
        $this->conn = $database->getConnection();
    }

    public function listForViewer(int $viewerId, bool $isAdmin, string $status = ''): array
    {
        try {
            $sql = "SELECT u.id, u.learner_id, u.course_id, u.recognition_category,
                           u.external_reference_id, u.status, u.unlocked_at, u.redeemed_at,
                           CONCAT_WS(' ', e.first_name, NULLIF(e.middle_name, ''), e.last_name) AS learner_name,
                           c.title AS course_title, c.instructor_id AS course_instructor_id,
                           en.status AS enrollment_status
                      FROM ld_recognition_unlock u
                      LEFT JOIN em_employees e ON e.employee_id = u.learner_id
                      LEFT JOIN ld_course c ON c.id = u.course_id
                      LEFT JOIN ld_enrollment en ON en.learner_id = u.learner_id AND en.course_id = u.course_id
                     WHERE 1 = 1";
            $params = [];
            if (!$isAdmin) {
                $sql .= ' AND c.instructor_id = :viewer_id';
                $params[':viewer_id'] = $viewerId;
            }
            if ($status !== '' && in_array($status, self::STATUSES, true)) {
                $sql .= ' AND u.status = :status';
                $params[':status'] = $status;
            }
            $sql .= ' ORDER BY u.unlocked_at DESC, u.id DESC LIMIT 200';

            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('RecognitionUnlock::listForViewer failed: ' . $e->getMessage());
            return [];
        }
    }

    public function getById(int $id): ?array
    {
        try {
            $stmt = $this->conn->prepare(
                "SELECT u.*, c.title AS course_title, c.instructor_id AS course_instructor_id
                   FROM ld_recognition_unlock u
                   LEFT JOIN ld_course c ON c.id = u.course_id
                  WHERE u.id = :id LIMIT 1"
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            error_log('RecognitionUnlock::getById failed: ' . $e->getMessage());
            return null;
        }
    }

    /** Redeem an unlock: invite into the course, or mark redeemed if already enrolled. */
    public function redeem(int $id, int $actorId, bool $isAdmin): array
    {
        $row = $this->getById($id);
        if (!$row) {
            return ['success' => false, 'message' => 'Recognition unlock not found.'];
        }
        if (!$this->inScope($row, $actorId, $isAdmin)) {
            return ['success' => false, 'message' => 'This unlock is outside your instructor scope.'];
        }
        if ($row['status'] === 'redeemed') {
            return ['success' => true, 'message' => 'This reward was already redeemed.'];
        }
        if ($row['status'] === 'expired') {
            return ['success' => false, 'message' => 'This reward has expired.'];
        }

        $enrollment = new Enrollment($this->conn);
        $existing = $enrollment->getByLearnerAndCourse((int) $row['learner_id'], (int) $row['course_id']);
        if ($existing && ($existing['status'] ?? '') !== 'withdrawn') {
            $this->markRedeemed($id);
            return ['success' => true, 'message' => 'Reward redeemed — the trainee already has access to the course.'];
        }

        $result = $enrollment->invite((int) $row['learner_id'], (int) $row['course_id'], $actorId);
        if (!empty($result['success'])) {
            $this->markRedeemed($id);
            return ['success' => true, 'message' => 'Reward redeemed — course invitation sent.'];
        }

        return ['success' => false, 'message' => $result['message'] ?? 'Failed to redeem this reward.'];
    }

    public function expire(int $id, int $actorId, bool $isAdmin): array
    {
        $row = $this->getById($id);
        if (!$row) {
            return ['success' => false, 'message' => 'Recognition unlock not found.'];
        }
        if (!$this->inScope($row, $actorId, $isAdmin)) {
            return ['success' => false, 'message' => 'This unlock is outside your instructor scope.'];
        }
        if ($row['status'] !== 'unlocked') {
            return ['success' => false, 'message' => 'Only unlocked rewards can be expired.'];
        }

        $this->conn->prepare("UPDATE ld_recognition_unlock SET status = 'expired' WHERE id = :id")
            ->execute([':id' => $id]);

        return ['success' => true, 'message' => 'Reward expired.'];
    }

    /** Mark still-unlocked rewards redeemed when an enrollment now exists. */
    public function syncFromEnrollments(int $viewerId, bool $isAdmin): int
    {
        try {
            $sql = "SELECT u.id
                      FROM ld_recognition_unlock u
                      JOIN ld_course c ON c.id = u.course_id
                      JOIN ld_enrollment en ON en.learner_id = u.learner_id AND en.course_id = u.course_id
                     WHERE u.status = 'unlocked' AND en.status <> 'withdrawn'";
            $params = [];
            if (!$isAdmin) {
                $sql .= ' AND c.instructor_id = :viewer_id';
                $params[':viewer_id'] = $viewerId;
            }
            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);
            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        } catch (Throwable $e) {
            error_log('RecognitionUnlock::syncFromEnrollments failed: ' . $e->getMessage());
            return 0;
        }

        foreach ($ids as $id) {
            $this->markRedeemed((int) $id);
        }

        return count($ids);
    }

    private function markRedeemed(int $id): void
    {
        $this->conn->prepare(
            "UPDATE ld_recognition_unlock SET status = 'redeemed', redeemed_at = COALESCE(redeemed_at, NOW()) WHERE id = :id"
        )->execute([':id' => $id]);
    }

    private function inScope(array $row, int $actorId, bool $isAdmin): bool
    {
        return $isAdmin || (int) ($row['course_instructor_id'] ?? 0) === $actorId;
    }
}
