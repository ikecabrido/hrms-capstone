<?php

include_once __DIR__ . '/../../../database/db.php';
include_once __DIR__ . '/program.php';

/**
 * Structured observation of a trainee during a training program.
 *
 * The assigned trainer records what they observed (activity, per-skill
 * competency ratings, strengths/gaps, follow-up). Observations are
 * trainer-only by default and can be shared with the trainee. Saving is
 * authorized with the same rule as trainee assessments
 * (`Program::canEvaluate()`), and the observer is always the acting user.
 *
 * Schema: sql/add_trainee_feedback_observation_2026-12-15.sql
 */
class TrainingObservation
{
    public const RATINGS = ['not_yet', 'developing', 'competent', 'strong'];

    private PDO $conn;
    private ?bool $schemaReadyCache = null;

    public function __construct($pdo = null)
    {
        if ($pdo instanceof PDO) {
            $this->conn = $pdo;
            return;
        }

        $database = new Database();
        $this->conn = $database->getConnection();
    }

    public function schemaReady(): bool
    {
        if ($this->schemaReadyCache !== null) {
            return $this->schemaReadyCache;
        }

        try {
            foreach (['ld_training_observation', 'ld_observation_competency'] as $table) {
                $stmt = $this->conn->prepare(
                    "SELECT 1 FROM information_schema.TABLES
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table LIMIT 1"
                );
                $stmt->execute([':table' => $table]);
                if (!$stmt->fetchColumn()) {
                    return $this->schemaReadyCache = false;
                }
            }
            return $this->schemaReadyCache = true;
        } catch (Throwable $e) {
            error_log('TrainingObservation::schemaReady failed: ' . $e->getMessage());
            return $this->schemaReadyCache = false;
        }
    }

    public function getById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        try {
            $stmt = $this->conn->prepare(
                "SELECT o.*,
                        CONCAT_WS(' ', e.first_name, NULLIF(e.middle_name, ''), e.last_name) AS trainee_name,
                        CONCAT_WS(' ', t.first_name, NULLIF(t.middle_name, ''), t.last_name) AS trainer_name
                   FROM ld_training_observation o
                   JOIN em_employees e ON e.employee_id = o.employee_id
                   JOIN em_employees t ON t.employee_id = o.trainer_id
                  WHERE o.id = :id LIMIT 1"
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }
            $row['competencies'] = $this->competenciesFor((int) $row['id']);
            return $row;
        } catch (Throwable $e) {
            error_log('TrainingObservation::getById failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Create an observation. $observerId is the logged-in trainer/admin;
     * authorization reuses Program::canEvaluate().
     *
     * Input: program_id, employee_id (trainee), session_id (optional),
     * observed_at, activity, location, strengths, gaps, follow_up_action,
     * visibility, competencies [skill_id => rating].
     */
    public function save(array $input, int $observerId, bool $isAdmin = false): array
    {
        $programId = (int) ($input['program_id'] ?? 0);
        $employeeId = (int) ($input['employee_id'] ?? 0);

        if ($programId <= 0 || $employeeId <= 0 || $observerId <= 0) {
            return ['success' => false, 'message' => 'Program, trainee and observer are required.'];
        }
        if (!(new Program($this->conn))->canEvaluate($programId, $observerId, $isAdmin)) {
            return ['success' => false, 'message' => 'You are not assigned to train this program.'];
        }

        $validated = $this->validateInput($input, $programId, $employeeId);
        if (!$validated['success']) {
            return $validated;
        }
        $data = $validated['data'];

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare(
                "INSERT INTO ld_training_observation
                    (program_id, employee_id, trainer_id, session_id, observed_at, activity,
                     location, strengths, gaps, follow_up_action, visibility, status)
                 VALUES
                    (:program_id, :employee_id, :trainer_id, :session_id, :observed_at, :activity,
                     :location, :strengths, :gaps, :follow_up_action, :visibility, :status)"
            );
            $stmt->execute([
                ':program_id' => $programId,
                ':employee_id' => $employeeId,
                ':trainer_id' => $observerId,
                ':session_id' => $data['session_id'],
                ':observed_at' => $data['observed_at'],
                ':activity' => $data['activity'],
                ':location' => $data['location'],
                ':strengths' => $data['strengths'],
                ':gaps' => $data['gaps'],
                ':follow_up_action' => $data['follow_up_action'],
                ':visibility' => $data['visibility'],
                ':status' => $data['visibility'] === 'shared_with_trainee' ? 'shared' : 'draft',
            ]);
            $observationId = (int) $this->conn->lastInsertId();
            $this->insertCompetencies($observationId, $data['competencies']);

            $this->conn->commit();

            return [
                'success' => true,
                'message' => $data['visibility'] === 'shared_with_trainee'
                    ? 'Observation saved and shared with the trainee.'
                    : 'Observation saved.',
                'observation' => $this->getById($observationId),
            ];
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log('TrainingObservation::save failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to save the observation.'];
        }
    }

    /** Update an observation (observer or admin only); competencies are replaced. */
    public function update(int $id, array $input, int $actorId, bool $isAdmin = false): array
    {
        $existing = $this->getById($id);
        if (!$existing) {
            return ['success' => false, 'message' => 'Observation not found.'];
        }
        if (!$isAdmin && (int) $existing['trainer_id'] !== $actorId) {
            return ['success' => false, 'message' => 'Only the observing trainer can edit this observation.'];
        }

        $programId = (int) $existing['program_id'];
        $employeeId = (int) $existing['employee_id'];
        $input['program_id'] = $programId;
        $input['employee_id'] = $employeeId;
        $validated = $this->validateInput($input, $programId, $employeeId);
        if (!$validated['success']) {
            return $validated;
        }
        $data = $validated['data'];

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare(
                "UPDATE ld_training_observation
                    SET session_id = :session_id, observed_at = :observed_at, activity = :activity,
                        location = :location, strengths = :strengths, gaps = :gaps,
                        follow_up_action = :follow_up_action, visibility = :visibility,
                        status = :status, updated_at = NOW()
                  WHERE id = :id"
            );
            $stmt->execute([
                ':session_id' => $data['session_id'],
                ':observed_at' => $data['observed_at'],
                ':activity' => $data['activity'],
                ':location' => $data['location'],
                ':strengths' => $data['strengths'],
                ':gaps' => $data['gaps'],
                ':follow_up_action' => $data['follow_up_action'],
                ':visibility' => $data['visibility'],
                ':status' => $data['visibility'] === 'shared_with_trainee' ? 'shared' : 'draft',
                ':id' => $id,
            ]);

            $this->conn->prepare('DELETE FROM ld_observation_competency WHERE observation_id = :oid')
                ->execute([':oid' => $id]);
            $this->insertCompetencies($id, $data['competencies']);

            $wasShared = $existing['visibility'] === 'shared_with_trainee';
            $this->conn->commit();

            return [
                'success' => true,
                'message' => 'Observation updated.',
                'observation' => $this->getById($id),
                'newly_shared' => !$wasShared && $data['visibility'] === 'shared_with_trainee',
            ];
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log('TrainingObservation::update failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to save the observation.'];
        }
    }

    /**
     * Observations for a program (optionally one trainee). Visibility rule:
     * admins see all; the observer sees their own; other viewers only see
     * observations shared with the trainee.
     */
    public function listForProgram(int $programId, int $viewerId, bool $isAdmin = false, int $employeeId = 0): array
    {
        if ($programId <= 0) {
            return [];
        }

        try {
            $sql = "SELECT o.*,
                           CONCAT_WS(' ', e.first_name, NULLIF(e.middle_name, ''), e.last_name) AS trainee_name,
                           CONCAT_WS(' ', t.first_name, NULLIF(t.middle_name, ''), t.last_name) AS trainer_name
                      FROM ld_training_observation o
                      JOIN em_employees e ON e.employee_id = o.employee_id
                      JOIN em_employees t ON t.employee_id = o.trainer_id
                     WHERE o.program_id = :program_id";
            $params = [':program_id' => $programId];

            if ($employeeId > 0) {
                $sql .= ' AND o.employee_id = :employee_id';
                $params[':employee_id'] = $employeeId;
            }
            if (!$isAdmin) {
                $sql .= " AND (o.trainer_id = :viewer_id OR o.visibility = 'shared_with_trainee')";
                $params[':viewer_id'] = $viewerId;
            }
            $sql .= ' ORDER BY o.observed_at DESC, o.id DESC LIMIT 200';

            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as &$row) {
                $row['competencies'] = $this->competenciesFor((int) $row['id']);
            }
            unset($row);

            return $rows;
        } catch (Throwable $e) {
            error_log('TrainingObservation::listForProgram failed: ' . $e->getMessage());
            return [];
        }
    }

    /** Observations of one trainee shared with them (learner-facing view). */
    public function listSharedForTrainee(int $programId, int $employeeId): array
    {
        if ($programId <= 0 || $employeeId <= 0) {
            return [];
        }

        try {
            $stmt = $this->conn->prepare(
                "SELECT o.*,
                        CONCAT_WS(' ', t.first_name, NULLIF(t.middle_name, ''), t.last_name) AS trainer_name
                   FROM ld_training_observation o
                   JOIN em_employees t ON t.employee_id = o.trainer_id
                  WHERE o.program_id = :program_id AND o.employee_id = :employee_id
                    AND o.visibility = 'shared_with_trainee'
                  ORDER BY o.observed_at DESC, o.id DESC LIMIT 50"
            );
            $stmt->execute([':program_id' => $programId, ':employee_id' => $employeeId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as &$row) {
                $row['competencies'] = $this->competenciesFor((int) $row['id']);
            }
            unset($row);
            return $rows;
        } catch (Throwable $e) {
            error_log('TrainingObservation::listSharedForTrainee failed: ' . $e->getMessage());
            return [];
        }
    }

    /** employee_id => ['count' => n, 'latest_at' => datetime] for the program. */
    public function participantCounts(int $programId): array
    {
        if ($programId <= 0) {
            return [];
        }

        try {
            $stmt = $this->conn->prepare(
                'SELECT employee_id, COUNT(*) AS obs_count, MAX(observed_at) AS latest_at
                   FROM ld_training_observation
                  WHERE program_id = :program_id
                  GROUP BY employee_id'
            );
            $stmt->execute([':program_id' => $programId]);
            $counts = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $counts[(int) $row['employee_id']] = [
                    'count' => (int) $row['obs_count'],
                    'latest_at' => $row['latest_at'],
                ];
            }
            return $counts;
        } catch (Throwable $e) {
            error_log('TrainingObservation::participantCounts failed: ' . $e->getMessage());
            return [];
        }
    }

    private function validateInput(array $input, int $programId, int $employeeId): array
    {
        $participantStmt = $this->conn->prepare(
            "SELECT 1 FROM ld_program_participant
              WHERE program_id = :program_id AND employee_id = :employee_id AND status <> 'withdrawn' LIMIT 1"
        );
        $participantStmt->execute([':program_id' => $programId, ':employee_id' => $employeeId]);
        if (!$participantStmt->fetchColumn()) {
            return ['success' => false, 'message' => 'This employee is not a trainee in the selected program.'];
        }

        $observedAtRaw = trim((string) ($input['observed_at'] ?? date('Y-m-d H:i:s')));
        $observedAt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $observedAtRaw)
            ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $observedAtRaw)
            ?: DateTimeImmutable::createFromFormat('Y-m-d H:i', $observedAtRaw);
        if ($observedAt === false) {
            return ['success' => false, 'message' => 'Choose a valid observation date and time.'];
        }

        $sessionId = isset($input['session_id']) && (int) $input['session_id'] > 0 ? (int) $input['session_id'] : null;
        if ($sessionId !== null) {
            $sessionStmt = $this->conn->prepare('SELECT 1 FROM ld_video_conference WHERE id = :id AND program_id = :program_id LIMIT 1');
            $sessionStmt->execute([':id' => $sessionId, ':program_id' => $programId]);
            if (!$sessionStmt->fetchColumn()) {
                return ['success' => false, 'message' => 'The selected session does not belong to this program.'];
            }
        }

        $visibility = strtolower(trim((string) ($input['visibility'] ?? 'trainer_only')));
        if (!in_array($visibility, ['trainer_only', 'shared_with_trainee'], true)) {
            return ['success' => false, 'message' => 'Choose a valid visibility.'];
        }

        $texts = [];
        foreach (['activity', 'location'] as $field) {
            $value = trim((string) ($input[$field] ?? ''));
            if (mb_strlen($value) > 255) {
                return ['success' => false, 'message' => 'One of the short fields is too long (max 255 characters).'];
            }
            $texts[$field] = $value !== '' ? $value : null;
        }
        foreach (['strengths', 'gaps', 'follow_up_action'] as $field) {
            $value = trim((string) ($input[$field] ?? ''));
            if (mb_strlen($value) > 4000) {
                return ['success' => false, 'message' => 'One of the note fields is too long (max 4,000 characters).'];
            }
            $texts[$field] = $value !== '' ? $value : null;
        }

        $competencies = [];
        $rawCompetencies = is_array($input['competencies'] ?? null) ? $input['competencies'] : [];
        if ($rawCompetencies) {
            $skillIds = array_map('intval', array_keys($rawCompetencies));
            $placeholders = implode(',', array_fill(0, count($skillIds), '?'));
            $skillStmt = $this->conn->prepare(
                "SELECT id FROM ld_skill WHERE status = 'active' AND id IN ($placeholders)"
            );
            $skillStmt->execute($skillIds);
            $activeSkillIds = array_map('intval', $skillStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
            foreach ($rawCompetencies as $skillId => $rating) {
                $skillId = (int) $skillId;
                $rating = strtolower(trim((string) $rating));
                if ($rating === '') {
                    continue;
                }
                if (!in_array($skillId, $activeSkillIds, true)) {
                    return ['success' => false, 'message' => 'One of the rated skills is not an active skill.'];
                }
                if (!in_array($rating, self::RATINGS, true)) {
                    return ['success' => false, 'message' => 'Choose a valid competency rating.'];
                }
                $competencies[$skillId] = $rating;
            }
        }

        return [
            'success' => true,
            'data' => [
                'session_id' => $sessionId,
                'observed_at' => $observedAt->format('Y-m-d H:i:s'),
                'activity' => $texts['activity'],
                'location' => $texts['location'],
                'strengths' => $texts['strengths'],
                'gaps' => $texts['gaps'],
                'follow_up_action' => $texts['follow_up_action'],
                'visibility' => $visibility,
                'competencies' => $competencies,
            ],
        ];
    }

    private function insertCompetencies(int $observationId, array $competencies): void
    {
        if (!$competencies) {
            return;
        }
        $stmt = $this->conn->prepare(
            'INSERT INTO ld_observation_competency (observation_id, skill_id, rating) VALUES (:oid, :sid, :rating)'
        );
        foreach ($competencies as $skillId => $rating) {
            $stmt->execute([':oid' => $observationId, ':sid' => $skillId, ':rating' => $rating]);
        }
    }

    private function competenciesFor(int $observationId): array
    {
        try {
            $stmt = $this->conn->prepare(
                "SELECT oc.skill_id, s.name AS skill_name, oc.rating
                   FROM ld_observation_competency oc
                   JOIN ld_skill s ON s.id = oc.skill_id
                  WHERE oc.observation_id = :oid
                  ORDER BY s.name ASC"
            );
            $stmt->execute([':oid' => $observationId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('TrainingObservation::competenciesFor failed: ' . $e->getMessage());
            return [];
        }
    }
}
