<?php

include_once __DIR__ . '/../../../database/db.php';
include_once __DIR__ . '/enrollment.php';

/**
 * Performance Management -> Learning recommendations
 * (`ld_training_recommendation`, written by the inbound appraisal API).
 *
 * Trainer/admin management surface: list, invite again, decline, and sync
 * statuses from actual enrollments (invited -> enrolled -> completed).
 * Scope: admins see all; instructors only see recommendations for courses
 * they instruct.
 */
class TrainingRecommendation
{
    public const STATUSES = ['recommended', 'invited', 'enrolled', 'completed', 'declined'];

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
            $sql = "SELECT r.id, r.employee_id, r.course_id, r.development_area, r.priority_level,
                           r.source, r.external_reference_id, r.status, r.created_at,
                           CONCAT_WS(' ', e.first_name, NULLIF(e.middle_name, ''), e.last_name) AS employee_name,
                           c.title AS course_title, c.instructor_id AS course_instructor_id,
                           en.status AS enrollment_status, en.id AS enrollment_id
                      FROM ld_training_recommendation r
                      LEFT JOIN em_employees e ON e.employee_id = r.employee_id
                      LEFT JOIN ld_course c ON c.id = r.course_id
                      LEFT JOIN ld_enrollment en ON en.learner_id = r.employee_id AND en.course_id = r.course_id
                     WHERE 1 = 1";
            $params = [];
            if (!$isAdmin) {
                $sql .= ' AND c.instructor_id = :viewer_id';
                $params[':viewer_id'] = $viewerId;
            }
            if ($status !== '' && in_array($status, self::STATUSES, true)) {
                $sql .= ' AND r.status = :status';
                $params[':status'] = $status;
            }
            $sql .= ' ORDER BY r.created_at DESC, r.id DESC LIMIT 200';

            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('TrainingRecommendation::listForViewer failed: ' . $e->getMessage());
            return [];
        }
    }

    public function getById(int $id): ?array
    {
        try {
            $stmt = $this->conn->prepare(
                "SELECT r.*, c.title AS course_title, c.instructor_id AS course_instructor_id
                   FROM ld_training_recommendation r
                   LEFT JOIN ld_course c ON c.id = r.course_id
                  WHERE r.id = :id LIMIT 1"
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            error_log('TrainingRecommendation::getById failed: ' . $e->getMessage());
            return null;
        }
    }

    /** Send (or re-send) the course invitation for this recommendation. */
    public function inviteAgain(int $id, int $actorId, bool $isAdmin): array
    {
        $row = $this->getById($id);
        if (!$row) {
            return ['success' => false, 'message' => 'Recommendation not found.'];
        }
        if (!$this->inScope($row, $actorId, $isAdmin)) {
            return ['success' => false, 'message' => 'This recommendation is outside your instructor scope.'];
        }
        if (in_array($row['status'], ['completed', 'declined'], true)) {
            return ['success' => false, 'message' => 'This recommendation is already ' . $row['status'] . '.'];
        }

        $enrollment = new Enrollment($this->conn);
        $result = $enrollment->invite((int) $row['employee_id'], (int) $row['course_id'], $actorId);

        if (!empty($result['success'])) {
            $this->conn->prepare("UPDATE ld_training_recommendation SET status = 'invited' WHERE id = :id")
                ->execute([':id' => $id]);
            return ['success' => true, 'message' => 'Invitation sent to the trainee.'];
        }

        // Already has an enrollment: sync the trail status from it instead.
        $existing = $enrollment->getByLearnerAndCourse((int) $row['employee_id'], (int) $row['course_id']);
        if ($existing) {
            $mapped = $this->mapEnrollmentStatus((string) ($existing['status'] ?? ''));
            if ($mapped !== null) {
                $this->conn->prepare('UPDATE ld_training_recommendation SET status = :status WHERE id = :id')
                    ->execute([':status' => $mapped, ':id' => $id]);
            }
            return ['success' => true, 'message' => 'Trainee already has an enrollment; recommendation status synced to "' . $mapped . '".'];
        }

        return ['success' => false, 'message' => $result['message'] ?? 'Failed to send the invitation.'];
    }

    public function decline(int $id, int $actorId, bool $isAdmin): array
    {
        $row = $this->getById($id);
        if (!$row) {
            return ['success' => false, 'message' => 'Recommendation not found.'];
        }
        if (!$this->inScope($row, $actorId, $isAdmin)) {
            return ['success' => false, 'message' => 'This recommendation is outside your instructor scope.'];
        }
        if (!in_array($row['status'], ['recommended', 'invited'], true)) {
            return ['success' => false, 'message' => 'Only pending recommendations can be declined.'];
        }

        $this->conn->prepare("UPDATE ld_training_recommendation SET status = 'declined' WHERE id = :id")
            ->execute([':id' => $id]);

        return ['success' => true, 'message' => 'Recommendation declined.'];
    }

    /**
     * Reconcile recommendation statuses from actual enrollments.
     * Forward-only: terminal (completed/declined) rows are never rewritten
     * except declined enrollments move invited/enrolled back to declined.
     * Returns the number of rows changed.
     */
    public function syncFromEnrollments(int $viewerId, bool $isAdmin): int
    {
        try {
            $sql = "SELECT r.id, r.status AS reco_status, r.employee_id, r.course_id, en.status AS enrollment_status
                      FROM ld_training_recommendation r
                      LEFT JOIN ld_course c ON c.id = r.course_id
                      LEFT JOIN ld_enrollment en ON en.learner_id = r.employee_id AND en.course_id = r.course_id
                     WHERE r.status NOT IN ('completed', 'declined')";
            $params = [];
            if (!$isAdmin) {
                $sql .= ' AND c.instructor_id = :viewer_id';
                $params[':viewer_id'] = $viewerId;
            }
            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('TrainingRecommendation::syncFromEnrollments failed: ' . $e->getMessage());
            return 0;
        }

        $changed = 0;
        $update = $this->conn->prepare('UPDATE ld_training_recommendation SET status = :status WHERE id = :id');
        foreach ($rows as $row) {
            $target = $this->mapEnrollmentStatus((string) ($row['enrollment_status'] ?? ''));
            if ($target === null || $target === $row['reco_status']) {
                continue;
            }
            // Never move an enrolled/completed-track row backwards to invited.
            if ($target === 'invited' && in_array($row['reco_status'], ['enrolled'], true)) {
                continue;
            }
            $update->execute([':status' => $target, ':id' => (int) $row['id']]);
            $changed++;
        }

        return $changed;
    }

    private function inScope(array $row, int $actorId, bool $isAdmin): bool
    {
        return $isAdmin || (int) ($row['course_instructor_id'] ?? 0) === $actorId;
    }

    private function mapEnrollmentStatus(string $enrollmentStatus): ?string
    {
        return match (strtolower(trim($enrollmentStatus))) {
            'completed' => 'completed',
            'enrolled', 'in_progress' => 'enrolled',
            'invited' => 'invited',
            'declined', 'withdrawn' => 'declined',
            default => null,
        };
    }
}
