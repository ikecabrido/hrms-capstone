<?php

class AIAuthorization
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public static function scopeDecision(string $role, int $actorId, array $object): array
    {
        $role = strtolower(trim($role));
        if ($role === 'admin') {
            $createdBy = (int) ($object['created_by'] ?? 0);
            if ($createdBy > 0 && $createdBy !== $actorId) {
                return ['allowed' => false, 'status' => 403, 'message' => 'This AI job belongs to another administrator.'];
            }
            return ['allowed' => true, 'status' => 200, 'message' => ''];
        }

        if ($role === 'instructor') {
            $learnerId = (int) ($object['learner_id'] ?? 0);
            $courseId = (int) ($object['course_id'] ?? 0);
            $assigned = array_map('intval', is_array($object['assigned_learner_ids'] ?? null) ? $object['assigned_learner_ids'] : []);
            $owned = array_map('intval', is_array($object['owned_course_ids'] ?? null) ? $object['owned_course_ids'] : []);
            if ($learnerId > 0 && !in_array($learnerId, $assigned, true)) {
                return ['allowed' => false, 'status' => 403, 'message' => 'This trainee is outside the instructor scope.'];
            }
            if ($courseId > 0 && !in_array($courseId, $owned, true)) {
                return ['allowed' => false, 'status' => 403, 'message' => 'This course is outside the instructor scope.'];
            }
            return ['allowed' => true, 'status' => 200, 'message' => ''];
        }

        return ['allowed' => false, 'status' => 403, 'message' => 'Admin or trainer access is required.'];
    }

    public function authorizeLearner(string $role, int $actorId, int $learnerId): array
    {
        if ($learnerId <= 0) {
            return ['allowed' => false, 'status' => 422, 'message' => 'A valid trainee is required.'];
        }
        if (strtolower($role) === 'admin') {
            return ['allowed' => true, 'status' => 200, 'message' => ''];
        }
        if (strtolower($role) !== 'instructor') {
            return ['allowed' => false, 'status' => 403, 'message' => 'Admin or trainer access is required.'];
        }

        $stmt = $this->pdo->prepare(
            "SELECT 1
               FROM ld_learning_path lp
              WHERE lp.assigned_to = :learner_id
                AND lp.instructor_id = :actor_id
                AND lp.status <> 'archived'
              LIMIT 1"
        );
        $stmt->execute([':learner_id' => $learnerId, ':actor_id' => $actorId]);
        if ($stmt->fetchColumn() !== false) {
            return ['allowed' => true, 'status' => 200, 'message' => ''];
        }

        $stmt = $this->pdo->prepare(
            "SELECT 1
               FROM ld_enrollment e
               JOIN ld_course c ON c.id = e.course_id
              WHERE e.learner_id = :learner_id
                AND c.instructor_id = :actor_id
                AND e.status <> 'withdrawn'
              LIMIT 1"
        );
        $stmt->execute([':learner_id' => $learnerId, ':actor_id' => $actorId]);
        if ($stmt->fetchColumn() !== false) {
            return ['allowed' => true, 'status' => 200, 'message' => ''];
        }

        return ['allowed' => false, 'status' => 403, 'message' => 'This trainee is outside the instructor scope.'];
    }

    public function authorizeJob(string $role, int $actorId, array $job): array
    {
        return self::scopeDecision($role, $actorId, $job);
    }
}
