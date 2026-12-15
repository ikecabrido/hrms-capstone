<?php

include_once __DIR__ . '/../../../database/db.php';

/**
 * Trainee feedback about a training program (Kirkpatrick Level 1).
 *
 * One response per participant per program run (`ld_program_feedback`),
 * with fixed 1-5 dimensions, optional per-trainer scores, free text, and
 * answers to custom `ld_feedback_question` rows. Trainer-facing summaries
 * suppress averages and comments until a minimum number of trainees have
 * responded (confidentiality); administrators always see full detail.
 *
 * Idempotent schema is installed by
 * sql/add_trainee_feedback_observation_2026-12-15.sql.
 */
class ProgramFeedback
{
    public const MIN_GROUP = 5;

    public const DIMENSIONS = [
        'trainer_effectiveness' => 'Trainer effectiveness',
        'content_quality' => 'Content quality',
        'materials_quality' => 'Materials quality',
        'pace_and_organization' => 'Pace & organization',
        'overall_satisfaction' => 'Overall satisfaction',
    ];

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
            foreach (['ld_program_feedback', 'ld_program_feedback_trainer_score', 'ld_feedback_question', 'ld_program_feedback_answer', 'ld_trainee_reflection'] as $table) {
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
            error_log('ProgramFeedback::schemaReady failed: ' . $e->getMessage());
            return $this->schemaReadyCache = false;
        }
    }

    /** Participant row for this trainee, or null when not enrolled in the program. */
    public function participantRow(int $programId, int $employeeId): ?array
    {
        if ($programId <= 0 || $employeeId <= 0) {
            return null;
        }

        try {
            $stmt = $this->conn->prepare(
                "SELECT id, program_id, employee_id, status, enrolled_at, completed_at
                   FROM ld_program_participant
                  WHERE program_id = :program_id AND employee_id = :employee_id
                    AND status <> 'withdrawn' LIMIT 1"
            );
            $stmt->execute([':program_id' => $programId, ':employee_id' => $employeeId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        } catch (Throwable $e) {
            error_log('ProgramFeedback::participantRow failed: ' . $e->getMessage());
            return null;
        }
    }

    public function getForParticipant(int $programId, int $employeeId): ?array
    {
        if ($programId <= 0 || $employeeId <= 0) {
            return null;
        }

        try {
            $stmt = $this->conn->prepare('SELECT * FROM ld_program_feedback WHERE program_id = :program_id AND employee_id = :employee_id LIMIT 1');
            $stmt->execute([':program_id' => $programId, ':employee_id' => $employeeId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }

            $row['trainer_scores'] = $this->trainerScoresForFeedback((int) $row['id']);
            $row['answers'] = $this->answersForFeedback((int) $row['id']);
            return $row;
        } catch (Throwable $e) {
            error_log('ProgramFeedback::getForParticipant failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Active questions for a program: program-specific questions when any
     * exist, otherwise the default template (program_id IS NULL).
     */
    public function questionsForProgram(int $programId): array
    {
        try {
            $specific = $this->fetchQuestions($programId);
            if ($specific) {
                return $specific;
            }
            return $this->fetchQuestions(null);
        } catch (Throwable $e) {
            error_log('ProgramFeedback::questionsForProgram failed: ' . $e->getMessage());
            return [];
        }
    }

    /** Program instructor plus assigned trainers, for per-trainer scoring. */
    public function assignedTrainers(int $programId): array
    {
        if ($programId <= 0) {
            return [];
        }

        try {
            $stmt = $this->conn->prepare(
                "SELECT e.employee_id,
                        CONCAT_WS(' ', e.first_name, NULLIF(e.middle_name, ''), e.last_name) AS full_name
                   FROM ld_program p
                   JOIN em_employees e ON e.employee_id = p.instructor_id
                  WHERE p.id = :program_id AND p.instructor_id IS NOT NULL"
            );
            $stmt->execute([':program_id' => $programId]);
            $trainers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $seen = array_column($trainers, 'employee_id');

            try {
                $stmt = $this->conn->prepare(
                    "SELECT e.employee_id,
                            CONCAT_WS(' ', e.first_name, NULLIF(e.middle_name, ''), e.last_name) AS full_name
                       FROM ld_program_trainer pt
                       JOIN em_employees e ON e.employee_id = pt.trainer_id
                      WHERE pt.program_id = :program_id
                      ORDER BY e.last_name ASC, e.first_name ASC"
                );
                $stmt->execute([':program_id' => $programId]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $trainer) {
                    if (!in_array($trainer['employee_id'], $seen, true)) {
                        $trainers[] = $trainer;
                        $seen[] = $trainer['employee_id'];
                    }
                }
            } catch (Throwable $e) {
                // ld_program_trainer is part of the program schema; keep the
                // program instructor as the only rateable trainer on failure.
                error_log('ProgramFeedback::assignedTrainers (trainer rows) failed: ' . $e->getMessage());
            }

            return $trainers;
        } catch (Throwable $e) {
            error_log('ProgramFeedback::assignedTrainers failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Save (upsert) a trainee's feedback response.
     *
     * Input keys: program_id, employee_id, the five dimension fields,
     * would_recommend ('1'|'0'|''), what_worked, what_to_improve,
     * additional_comments, trainer_scores [trainer_id => 1-5],
     * answers [question_id => ['rating' => 1-5, 'text' => string]],
     * submitted (bool; when true required questions must be answered).
     */
    public function save(array $input): array
    {
        $programId = (int) ($input['program_id'] ?? 0);
        $employeeId = (int) ($input['employee_id'] ?? 0);
        $submitted = !empty($input['submitted']);

        if ($programId <= 0 || $employeeId <= 0) {
            return ['success' => false, 'message' => 'Program and trainee are required.'];
        }
        if (!$this->participantRow($programId, $employeeId)) {
            return ['success' => false, 'message' => 'You are not a trainee in this program.'];
        }

        $scores = [];
        foreach (self::DIMENSIONS as $field => $label) {
            $raw = $input[$field] ?? null;
            if ($raw === null || $raw === '') {
                $scores[$field] = null;
                continue;
            }
            if (!is_scalar($raw) || !preg_match('/^[1-5]$/D', trim((string) $raw))) {
                return ['success' => false, 'message' => $label . ' must be a whole number from 1 to 5.'];
            }
            $scores[$field] = (int) trim((string) $raw);
        }

        $wouldRecommendRaw = trim((string) ($input['would_recommend'] ?? ''));
        if ($wouldRecommendRaw !== '' && !in_array($wouldRecommendRaw, ['0', '1'], true)) {
            return ['success' => false, 'message' => 'Choose a valid would-recommend answer.'];
        }
        $wouldRecommend = $wouldRecommendRaw === '' ? null : (int) $wouldRecommendRaw;

        $texts = [];
        foreach (['what_worked', 'what_to_improve', 'additional_comments'] as $field) {
            $value = trim((string) ($input[$field] ?? ''));
            if (mb_strlen($value) > 4000) {
                return ['success' => false, 'message' => 'One of the comment fields is too long (max 4,000 characters).'];
            }
            $texts[$field] = $value !== '' ? $value : null;
        }

        // Per-trainer scores must reference trainers assigned to this program.
        $trainerScores = [];
        $rawTrainerScores = is_array($input['trainer_scores'] ?? null) ? $input['trainer_scores'] : [];
        if ($rawTrainerScores) {
            $assignedIds = array_map('intval', array_column($this->assignedTrainers($programId), 'employee_id'));
            foreach ($rawTrainerScores as $trainerId => $score) {
                $trainerId = (int) $trainerId;
                if ($score === null || $score === '') {
                    continue;
                }
                if (!in_array($trainerId, $assignedIds, true)) {
                    return ['success' => false, 'message' => 'One of the rated trainers is not assigned to this program.'];
                }
                if (!is_scalar($score) || !preg_match('/^[1-5]$/D', trim((string) $score))) {
                    return ['success' => false, 'message' => 'Trainer scores must be whole numbers from 1 to 5.'];
                }
                $trainerScores[$trainerId] = (int) trim((string) $score);
            }
        }

        // Custom answers must reference active questions for this program.
        $answers = [];
        $rawAnswers = is_array($input['answers'] ?? null) ? $input['answers'] : [];
        $questions = $this->questionsForProgram($programId);
        $questionsById = [];
        foreach ($questions as $question) {
            $questionsById[(int) $question['id']] = $question;
        }
        foreach ($rawAnswers as $questionId => $answer) {
            $questionId = (int) $questionId;
            if (!isset($questionsById[$questionId]) || !is_array($answer)) {
                return ['success' => false, 'message' => 'One of the answers belongs to an unknown question.'];
            }
            $question = $questionsById[$questionId];
            $rating = $answer['rating'] ?? null;
            $text = trim((string) ($answer['text'] ?? ''));
            if (mb_strlen($text) > 4000) {
                return ['success' => false, 'message' => 'One of the text answers is too long (max 4,000 characters).'];
            }
            if ($rating !== null && $rating !== '') {
                if (!is_scalar($rating) || !preg_match('/^[1-5]$/D', trim((string) $rating))) {
                    return ['success' => false, 'message' => 'Rating answers must be whole numbers from 1 to 5.'];
                }
                $rating = (int) trim((string) $rating);
            } else {
                $rating = null;
            }
            if ($question['question_type'] === 'text' && $text === '') {
                continue;
            }
            if ($question['question_type'] === 'likert_1_5' && $rating === null) {
                continue;
            }
            $answers[$questionId] = [
                'rating_value' => $question['question_type'] === 'likert_1_5' ? $rating : null,
                'text_value' => $text !== '' ? $text : null,
            ];
        }
        if ($submitted) {
            foreach ($questions as $question) {
                if (!empty($question['is_required']) && !isset($answers[(int) $question['id']])) {
                    return ['success' => false, 'message' => 'Please answer: ' . $question['question_text']];
                }
            }
        }

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare(
                "INSERT INTO ld_program_feedback
                    (program_id, employee_id, trainer_effectiveness, content_quality, materials_quality,
                     pace_and_organization, overall_satisfaction, would_recommend, what_worked,
                     what_to_improve, additional_comments, status, submitted_at)
                 VALUES
                    (:program_id, :employee_id, :trainer_effectiveness, :content_quality, :materials_quality,
                     :pace_and_organization, :overall_satisfaction, :would_recommend, :what_worked,
                     :what_to_improve, :additional_comments, :status, :submitted_at)
                 ON DUPLICATE KEY UPDATE
                    trainer_effectiveness = VALUES(trainer_effectiveness),
                    content_quality = VALUES(content_quality),
                    materials_quality = VALUES(materials_quality),
                    pace_and_organization = VALUES(pace_and_organization),
                    overall_satisfaction = VALUES(overall_satisfaction),
                    would_recommend = VALUES(would_recommend),
                    what_worked = VALUES(what_worked),
                    what_to_improve = VALUES(what_to_improve),
                    additional_comments = VALUES(additional_comments),
                    status = VALUES(status),
                    submitted_at = IF(VALUES(status) = 'submitted', COALESCE(submitted_at, VALUES(submitted_at)), submitted_at),
                    updated_at = NOW()"
            );
            $stmt->execute([
                ':program_id' => $programId,
                ':employee_id' => $employeeId,
                ':trainer_effectiveness' => $scores['trainer_effectiveness'],
                ':content_quality' => $scores['content_quality'],
                ':materials_quality' => $scores['materials_quality'],
                ':pace_and_organization' => $scores['pace_and_organization'],
                ':overall_satisfaction' => $scores['overall_satisfaction'],
                ':would_recommend' => $wouldRecommend,
                ':what_worked' => $texts['what_worked'],
                ':what_to_improve' => $texts['what_to_improve'],
                ':additional_comments' => $texts['additional_comments'],
                ':status' => $submitted ? 'submitted' : 'draft',
                ':submitted_at' => $submitted ? date('Y-m-d H:i:s') : null,
            ]);

            $feedback = $this->getForParticipant($programId, $employeeId);
            $feedbackId = (int) ($feedback['id'] ?? 0);
            if ($feedbackId <= 0) {
                throw new RuntimeException('Feedback row could not be loaded after save.');
            }

            $this->conn->prepare('DELETE FROM ld_program_feedback_trainer_score WHERE feedback_id = :fid')
                ->execute([':fid' => $feedbackId]);
            $trainerStmt = $this->conn->prepare(
                'INSERT INTO ld_program_feedback_trainer_score (feedback_id, trainer_id, score) VALUES (:fid, :tid, :score)'
            );
            foreach ($trainerScores as $trainerId => $score) {
                $trainerStmt->execute([':fid' => $feedbackId, ':tid' => $trainerId, ':score' => $score]);
            }

            $this->conn->prepare('DELETE FROM ld_program_feedback_answer WHERE feedback_id = :fid')
                ->execute([':fid' => $feedbackId]);
            $answerStmt = $this->conn->prepare(
                'INSERT INTO ld_program_feedback_answer (feedback_id, question_id, rating_value, text_value) VALUES (:fid, :qid, :rating, :text)'
            );
            foreach ($answers as $questionId => $answer) {
                $answerStmt->execute([
                    ':fid' => $feedbackId,
                    ':qid' => $questionId,
                    ':rating' => $answer['rating_value'],
                    ':text' => $answer['text_value'],
                ]);
            }

            $this->conn->commit();

            return [
                'success' => true,
                'message' => $submitted ? 'Thank you — your feedback was submitted.' : 'Feedback draft saved.',
                'feedback' => $this->getForParticipant($programId, $employeeId),
            ];
        } catch (Throwable $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log('ProgramFeedback::save failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to save your feedback.'];
        }
    }

    /**
     * Program-level summary. With $adminView=false (trainer-facing) the
     * averages and comments are suppressed until at least MIN_GROUP trainees
     * have submitted; counts and response rate are always visible.
     */
    public function summary(int $programId, bool $adminView = false): array
    {
        $summary = [
            'participants' => 0,
            'submitted' => 0,
            'response_rate' => 0.0,
            'suppressed' => true,
            'averages' => [],
            'would_recommend_pct' => null,
            'trainer_averages' => [],
            'comments' => [],
        ];

        if ($programId <= 0) {
            return $summary;
        }

        try {
            $stmt = $this->conn->prepare(
                "SELECT COUNT(*) FROM ld_program_participant
                  WHERE program_id = :program_id AND status <> 'withdrawn'"
            );
            $stmt->execute([':program_id' => $programId]);
            $summary['participants'] = (int) $stmt->fetchColumn();

            $stmt = $this->conn->prepare(
                "SELECT COUNT(*) AS submitted_count, AVG(trainer_effectiveness) AS a1, AVG(content_quality) AS a2,
                        AVG(materials_quality) AS a3, AVG(pace_and_organization) AS a4,
                        AVG(overall_satisfaction) AS a5,
                        SUM(CASE WHEN would_recommend = 1 THEN 1 ELSE 0 END) AS recommend_yes,
                        SUM(CASE WHEN would_recommend IS NOT NULL THEN 1 ELSE 0 END) AS recommend_answered
                   FROM ld_program_feedback
                  WHERE program_id = :program_id AND status = 'submitted'"
            );
            $stmt->execute([':program_id' => $programId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $summary['submitted'] = (int) ($row['submitted_count'] ?? 0);
            $summary['response_rate'] = $summary['participants'] > 0
                ? round(($summary['submitted'] / $summary['participants']) * 100, 1)
                : 0.0;

            $visible = $adminView || $summary['submitted'] >= self::MIN_GROUP;
            $summary['suppressed'] = !$visible;
            if (!$visible) {
                return $summary;
            }

            $avgMap = [
                'trainer_effectiveness' => 'a1',
                'content_quality' => 'a2',
                'materials_quality' => 'a3',
                'pace_and_organization' => 'a4',
                'overall_satisfaction' => 'a5',
            ];
            foreach ($avgMap as $field => $alias) {
                $summary['averages'][$field] = isset($row[$alias]) && $row[$alias] !== null
                    ? round((float) $row[$alias], 2)
                    : null;
            }
            $answered = (int) ($row['recommend_answered'] ?? 0);
            $summary['would_recommend_pct'] = $answered > 0
                ? round(((int) $row['recommend_yes'] / $answered) * 100, 1)
                : null;

            $stmt = $this->conn->prepare(
                "SELECT ts.trainer_id,
                        CONCAT_WS(' ', e.first_name, NULLIF(e.middle_name, ''), e.last_name) AS trainer_name,
                        COUNT(*) AS responses, AVG(ts.score) AS average
                   FROM ld_program_feedback_trainer_score ts
                   JOIN ld_program_feedback pf ON pf.id = ts.feedback_id AND pf.status = 'submitted'
                   LEFT JOIN em_employees e ON e.employee_id = ts.trainer_id
                  WHERE pf.program_id = :program_id
                  GROUP BY ts.trainer_id, trainer_name
                  ORDER BY trainer_name ASC"
            );
            $stmt->execute([':program_id' => $programId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $trainerRow) {
                $count = (int) $trainerRow['responses'];
                $summary['trainer_averages'][] = [
                    'trainer_id' => (int) $trainerRow['trainer_id'],
                    'trainer_name' => (string) ($trainerRow['trainer_name'] ?? ('#' . $trainerRow['trainer_id'])),
                    'responses' => $count,
                    'average' => ($adminView || $count >= self::MIN_GROUP) && $trainerRow['average'] !== null
                        ? round((float) $trainerRow['average'], 2)
                        : null,
                ];
            }

            $stmt = $this->conn->prepare(
                "SELECT pf.employee_id, pf.what_worked, pf.what_to_improve, pf.additional_comments, pf.submitted_at,
                        CONCAT_WS(' ', e.first_name, NULLIF(e.middle_name, ''), e.last_name) AS trainee_name
                   FROM ld_program_feedback pf
                   LEFT JOIN em_employees e ON e.employee_id = pf.employee_id
                  WHERE pf.program_id = :program_id AND pf.status = 'submitted'
                    AND (pf.what_worked IS NOT NULL OR pf.what_to_improve IS NOT NULL OR pf.additional_comments IS NOT NULL)
                  ORDER BY pf.submitted_at DESC"
            );
            $stmt->execute([':program_id' => $programId]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $commentRow) {
                $summary['comments'][] = [
                    'trainee_name' => $adminView && !empty($commentRow['trainee_name'])
                        ? (string) $commentRow['trainee_name']
                        : 'Trainee',
                    'what_worked' => $commentRow['what_worked'],
                    'what_to_improve' => $commentRow['what_to_improve'],
                    'additional_comments' => $commentRow['additional_comments'],
                    'submitted_at' => $commentRow['submitted_at'],
                ];
            }

            return $summary;
        } catch (Throwable $e) {
            error_log('ProgramFeedback::summary failed: ' . $e->getMessage());
            return $summary;
        }
    }

    /** Per-question aggregates (trainer view respects the same suppression). */
    public function questionSummary(int $programId, bool $adminView = false): array
    {
        $questions = $this->questionsForProgram($programId);
        if (!$questions) {
            return [];
        }

        $submitted = 0;
        try {
            $stmt = $this->conn->prepare("SELECT COUNT(*) FROM ld_program_feedback WHERE program_id = :program_id AND status = 'submitted'");
            $stmt->execute([':program_id' => $programId]);
            $submitted = (int) $stmt->fetchColumn();
        } catch (Throwable $e) {
            error_log('ProgramFeedback::questionSummary(count) failed: ' . $e->getMessage());
            return [];
        }
        $visible = $adminView || $submitted >= self::MIN_GROUP;

        $result = [];
        foreach ($questions as $question) {
            $entry = [
                'question' => $question,
                'responses' => 0,
                'average' => null,
                'texts' => [],
            ];
            if (!$visible) {
                $result[] = $entry;
                continue;
            }
            try {
                $stmt = $this->conn->prepare(
                    "SELECT COUNT(*) AS responses, AVG(a.rating_value) AS average
                       FROM ld_program_feedback_answer a
                       JOIN ld_program_feedback pf ON pf.id = a.feedback_id
                      WHERE pf.program_id = :program_id AND pf.status = 'submitted' AND a.question_id = :qid"
                );
                $stmt->execute([':program_id' => $programId, ':qid' => (int) $question['id']]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $entry['responses'] = (int) ($row['responses'] ?? 0);
                $entry['average'] = isset($row['average']) && $row['average'] !== null ? round((float) $row['average'], 2) : null;

                if ($question['question_type'] === 'text') {
                    $stmt = $this->conn->prepare(
                        "SELECT a.text_value
                           FROM ld_program_feedback_answer a
                           JOIN ld_program_feedback pf ON pf.id = a.feedback_id
                          WHERE pf.program_id = :program_id AND pf.status = 'submitted'
                            AND a.question_id = :qid AND a.text_value IS NOT NULL AND a.text_value <> ''
                          ORDER BY pf.submitted_at DESC LIMIT 20"
                    );
                    $stmt->execute([':program_id' => $programId, ':qid' => (int) $question['id']]);
                    $entry['texts'] = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
                }
            } catch (Throwable $e) {
                error_log('ProgramFeedback::questionSummary failed: ' . $e->getMessage());
            }
            $result[] = $entry;
        }

        return $result;
    }

    /** Save a trainee reflection entry (participant only). */
    public function saveReflection(array $input): array
    {
        $programId = (int) ($input['program_id'] ?? 0);
        $employeeId = (int) ($input['employee_id'] ?? 0);
        if ($programId <= 0 || $employeeId <= 0) {
            return ['success' => false, 'message' => 'Program and trainee are required.'];
        }
        if (!$this->participantRow($programId, $employeeId)) {
            return ['success' => false, 'message' => 'You are not a trainee in this program.'];
        }

        $sessionId = isset($input['session_id']) && (int) $input['session_id'] > 0 ? (int) $input['session_id'] : null;
        $dateRaw = trim((string) ($input['reflection_date'] ?? date('Y-m-d')));
        $dateTime = DateTimeImmutable::createFromFormat('Y-m-d', $dateRaw);
        if ($dateTime === false) {
            return ['success' => false, 'message' => 'Choose a valid reflection date.'];
        }

        $confidences = [];
        foreach (['confidence_before', 'confidence_after'] as $field) {
            $raw = $input[$field] ?? null;
            if ($raw === null || $raw === '') {
                $confidences[$field] = null;
                continue;
            }
            if (!is_scalar($raw) || !preg_match('/^[1-5]$/D', trim((string) $raw))) {
                return ['success' => false, 'message' => 'Confidence must be a whole number from 1 to 5.'];
            }
            $confidences[$field] = (int) trim((string) $raw);
        }

        $texts = [];
        foreach (['learned', 'blockers', 'help_needed'] as $field) {
            $value = trim((string) ($input[$field] ?? ''));
            if (mb_strlen($value) > 4000) {
                return ['success' => false, 'message' => 'One of the reflection fields is too long (max 4,000 characters).'];
            }
            $texts[$field] = $value !== '' ? $value : null;
        }
        if ($texts['learned'] === null && $texts['blockers'] === null && $texts['help_needed'] === null) {
            return ['success' => false, 'message' => 'Write at least one reflection note.'];
        }

        try {
            if ($sessionId !== null) {
                $stmt = $this->conn->prepare('SELECT 1 FROM ld_video_conference WHERE id = :id AND program_id = :program_id LIMIT 1');
                $stmt->execute([':id' => $sessionId, ':program_id' => $programId]);
                if (!$stmt->fetchColumn()) {
                    $sessionId = null;
                }
            }

            $stmt = $this->conn->prepare(
                "INSERT INTO ld_trainee_reflection
                    (program_id, employee_id, session_id, reflection_date, learned, blockers,
                     help_needed, confidence_before, confidence_after)
                 VALUES
                    (:program_id, :employee_id, :session_id, :reflection_date, :learned, :blockers,
                     :help_needed, :confidence_before, :confidence_after)"
            );
            $stmt->execute([
                ':program_id' => $programId,
                ':employee_id' => $employeeId,
                ':session_id' => $sessionId,
                ':reflection_date' => $dateTime->format('Y-m-d'),
                ':learned' => $texts['learned'],
                ':blockers' => $texts['blockers'],
                ':help_needed' => $texts['help_needed'],
                ':confidence_before' => $confidences['confidence_before'],
                ':confidence_after' => $confidences['confidence_after'],
            ]);

            return ['success' => true, 'message' => 'Reflection saved.', 'id' => (int) $this->conn->lastInsertId()];
        } catch (Throwable $e) {
            error_log('ProgramFeedback::saveReflection failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to save your reflection.'];
        }
    }

    public function reflectionsForProgram(int $programId, int $employeeId = 0): array
    {
        if ($programId <= 0) {
            return [];
        }

        try {
            $sql = "SELECT r.*, CONCAT_WS(' ', e.first_name, NULLIF(e.middle_name, ''), e.last_name) AS trainee_name
                      FROM ld_trainee_reflection r
                      JOIN em_employees e ON e.employee_id = r.employee_id
                     WHERE r.program_id = :program_id";
            $params = [':program_id' => $programId];
            if ($employeeId > 0) {
                $sql .= ' AND r.employee_id = :employee_id';
                $params[':employee_id'] = $employeeId;
            }
            $sql .= ' ORDER BY r.reflection_date DESC, r.id DESC LIMIT 100';

            $stmt = $this->conn->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('ProgramFeedback::reflectionsForProgram failed: ' . $e->getMessage());
            return [];
        }
    }

    private function fetchQuestions(?int $programId): array
    {
        $stmt = $this->conn->prepare(
            "SELECT id, question_key, category, question_type, question_text, is_required, sort_order
               FROM ld_feedback_question
              WHERE status = 'active' AND " . ($programId === null ? 'program_id IS NULL' : 'program_id = :program_id') . '
              ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute($programId === null ? [] : [':program_id' => $programId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function trainerScoresForFeedback(int $feedbackId): array
    {
        try {
            $stmt = $this->conn->prepare('SELECT trainer_id, score FROM ld_program_feedback_trainer_score WHERE feedback_id = :fid');
            $stmt->execute([':fid' => $feedbackId]);
            $scores = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $scores[(int) $row['trainer_id']] = (int) $row['score'];
            }
            return $scores;
        } catch (Throwable $e) {
            error_log('ProgramFeedback::trainerScoresForFeedback failed: ' . $e->getMessage());
            return [];
        }
    }

    private function answersForFeedback(int $feedbackId): array
    {
        try {
            $stmt = $this->conn->prepare('SELECT question_id, rating_value, text_value FROM ld_program_feedback_answer WHERE feedback_id = :fid');
            $stmt->execute([':fid' => $feedbackId]);
            $answers = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $answers[(int) $row['question_id']] = [
                    'rating' => $row['rating_value'] !== null ? (int) $row['rating_value'] : null,
                    'text' => $row['text_value'],
                ];
            }
            return $answers;
        } catch (Throwable $e) {
            error_log('ProgramFeedback::answersForFeedback failed: ' . $e->getMessage());
            return [];
        }
    }
}
