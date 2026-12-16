<?php

include_once __DIR__ . '/../../../database/db.php';

class QuizSession
{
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

    /**
     * Starts a new attempt for a quiz OR evaluation.
     * - Enforces max_attempts.
     * - Randomizes question order + option order, locks it into the session.
     * - Applies question_count pooling if set (fewer questions than the full bank).
     */
    public function start(int $learnerId, string $itemType, int $referenceId): array
    {
        if (!in_array($itemType, ['quiz', 'evaluation'], true)) {
            return ['success' => false, 'message' => 'Invalid item type.'];
        }

        $item = $this->getParentItem($itemType, $referenceId);

        if (!$item) {
            return ['success' => false, 'message' => ucfirst($itemType) . ' not found.'];
        }

        // In-progress session already exists — resume it instead of starting a new one.
        $existingInProgress = $this->getActiveSession($learnerId, $itemType, $referenceId);
        if ($existingInProgress) {
            $existingDuration = $existingInProgress['duration_seconds'];
            if ($existingDuration !== null && (int) $existingDuration <= 0) {
                $existingDuration = null;
            }

            return [
                'success' => true,
                'message' => 'Resuming existing attempt.',
                'session_id' => (int) $existingInProgress['id'],
                'duration_seconds' => $existingDuration,
                'started_at' => $existingInProgress['started_at'],
                'question_order' => json_decode($existingInProgress['question_order'], true),
            ];
        }

        $maxAttempts = (int) ($item['max_attempts'] ?? 2);
        $attemptCount = $this->countFinishedAttempts($learnerId, $itemType, $referenceId);

        if ($attemptCount >= $maxAttempts) {
            return ['success' => false, 'message' => "You've used all {$maxAttempts} attempts for this " . $itemType . '.'];
        }

        $questions = $this->getQuestionPool($itemType, $referenceId);

        if (empty($questions)) {
            return ['success' => false, 'message' => 'This ' . $itemType . ' has no questions yet.'];
        }

        $questionCount = $item['question_count'] ?? null;
        if ($questionCount !== null && (int) $questionCount > 0 && (int) $questionCount < count($questions)) {
            shuffle($questions);
            $questions = array_slice($questions, 0, (int) $questionCount);
        }

        shuffle($questions);

        $questionOrder = [];
        foreach ($questions as $question) {
            $options = $this->getOptionsForQuestion((int) $question['id']);
            $optionIds = array_column($options, 'id');
            shuffle($optionIds);

            $questionOrder[] = [
                'question_id' => (int) $question['id'],
                'option_order' => array_map('intval', $optionIds),
                // Per-session values for {n}/{n2}/{n:10:99}/{d:1.5:9.5} tokens
                // in question/option text (parameterized questions).
                'params' => $this->generateQuestionParams(
                    (string) ($question['question_text'] ?? ''),
                    array_column($options, 'option_text')
                ),
            ];
        }

        $durationSeconds = $item['duration_seconds'] !== null && (int) $item['duration_seconds'] > 0
            ? (int) $item['duration_seconds']
            : null;

        $stmt = $this->conn->prepare(
            'INSERT INTO ld_quiz_session (learner_id, item_type, reference_id, duration_seconds, question_order, status)
             VALUES (:learner_id, :item_type, :reference_id, :duration_seconds, :question_order, :status)'
        );
        $stmt->execute([
            ':learner_id' => $learnerId,
            ':item_type' => $itemType,
            ':reference_id' => $referenceId,
            ':duration_seconds' => $durationSeconds,
            ':question_order' => json_encode($questionOrder),
            ':status' => 'in_progress',
        ]);

        $sessionId = (int) $this->conn->lastInsertId();

        // Pre-create blank answer rows so the navigator can show "unanswered" immediately.
        $insertAnswer = $this->conn->prepare(
            'INSERT INTO ld_quiz_session_answer (quiz_session_id, question_id) VALUES (:session_id, :question_id)'
        );
        foreach ($questionOrder as $q) {
            $insertAnswer->execute([':session_id' => $sessionId, ':question_id' => $q['question_id']]);
        }

        return [
            'success' => true,
            'message' => 'Attempt started.',
            'session_id' => $sessionId,
            'duration_seconds' => $durationSeconds,
            'started_at' => date('Y-m-d H:i:s'),
            'question_order' => $questionOrder,
        ];
    }

/**
 * Autosave one answer as the learner works through the quiz — does not finalize anything.
 */
public function saveAnswer(
    int $sessionId,
    int $learnerId,
    int $questionId,
    ?int $selectedOptionId,
    ?string $textAnswer = null
): array {
    $session = $this->getOwnedSession($sessionId, $learnerId);

    if (!$session) {
        return [
            'success' => false,
            'message' => 'Session not found.'
        ];
    }

    if ($session['status'] !== 'in_progress') {
        return [
            'success' => false,
            'message' => 'This attempt is no longer active.'
        ];
    }

    if ($this->isExpired($session)) {
        $this->autoSubmit($sessionId, $learnerId);

        return [
            'success' => false,
            'message' => 'Time is up. This attempt has been auto-submitted.'
        ];
    }

    /*
     * ---------------------------------------------------------
     * Verify that the question belongs to this session's quiz.
     * ---------------------------------------------------------
     */
    $questionStmt = $this->conn->prepare(
        'SELECT id, question_type
         FROM ld_quiz_question
         WHERE id = :question_id
           AND item_type = :item_type
           AND reference_id = :reference_id
           AND status = \'active\'
         LIMIT 1'
    );

    $questionStmt->execute([
        ':question_id' => $questionId,
        ':item_type' => $session['item_type'],
        ':reference_id' => $session['reference_id'],
    ]);

    $question = $questionStmt->fetch(PDO::FETCH_ASSOC);

    if (!$question) {
        return [
            'success' => false,
            'message' => 'Question does not belong to this quiz.'
        ];
    }

    /*
     * ---------------------------------------------------------
     * Verify that the question is part of this specific
     * randomized quiz session.
     * ---------------------------------------------------------
     */
    $questionOrder = json_decode(
        $session['question_order'],
        true
    );

    if (!is_array($questionOrder)) {
        return [
            'success' => false,
            'message' => 'Invalid quiz session question order.'
        ];
    }

    $questionInSession = false;

    foreach ($questionOrder as $item) {
        if (
            isset($item['question_id']) &&
            (int) $item['question_id'] === $questionId
        ) {
            $questionInSession = true;
            break;
        }
    }

    if (!$questionInSession) {
        return [
            'success' => false,
            'message' => 'Question is not part of this quiz attempt.'
        ];
    }

    // Written (free-text) answers: stored as text once the grading columns
    // from add_quiz_exam_integrity_2026-12-15.sql have been applied.
    if (in_array($question['question_type'] ?? '', ['short_answer', 'long_answer'], true)) {
        if (!$this->answerTextColumnsAvailable()) {
            return [
                'success' => false,
                'message' => 'Written answers are not available yet. Ask an administrator to apply the quiz database update.'
            ];
        }

        $textAnswer = trim((string) $textAnswer);
        if (mb_strlen($textAnswer) > 5000) {
            return [
                'success' => false,
                'message' => 'Your answer is too long (max 5,000 characters).'
            ];
        }

        $textStmt = $this->conn->prepare(
            'UPDATE ld_quiz_session_answer
             SET text_answer = :text_answer, selected_option_id = NULL, answered_at = NOW()
             WHERE quiz_session_id = :session_id AND question_id = :question_id'
        );
        $textStmt->execute([
            ':text_answer' => $textAnswer !== '' ? $textAnswer : null,
            ':session_id' => $sessionId,
            ':question_id' => $questionId,
        ]);

        return [
            'success' => true,
            'message' => 'Answer saved.',
            'session_id' => $sessionId,
            'question_id' => $questionId,
            'selected_option_id' => null,
            'text_answer' => $textAnswer !== '' ? $textAnswer : null,
        ];
    }

    /*
     * ---------------------------------------------------------
     * If an option was supplied, verify that it belongs to
     * this question.
     * ---------------------------------------------------------
     */
    if ($selectedOptionId !== null) {
        $optionStmt = $this->conn->prepare(
            'SELECT id
             FROM ld_quiz_question_option
             WHERE id = :option_id
               AND question_id = :question_id
             LIMIT 1'
        );

        $optionStmt->execute([
            ':option_id' => $selectedOptionId,
            ':question_id' => $questionId,
        ]);

        if (!$optionStmt->fetch(PDO::FETCH_ASSOC)) {
            return [
                'success' => false,
                'message' => 'Selected option does not belong to this question.'
            ];
        }
    }

    /*
     * ---------------------------------------------------------
     * Save answer.
     * ---------------------------------------------------------
     */
    $clearTextSql = $this->answerTextColumnsAvailable() ? ', text_answer = NULL' : '';
    $stmt = $this->conn->prepare(
        'UPDATE ld_quiz_session_answer
         SET selected_option_id = :selected_option_id' . $clearTextSql . ',
             answered_at = NOW()
         WHERE quiz_session_id = :session_id
           AND question_id = :question_id'
    );

    $stmt->execute([
        ':selected_option_id' => $selectedOptionId,
        ':session_id' => $sessionId,
        ':question_id' => $questionId,
    ]);

    /*
     * rowCount() may be zero when the submitted answer is the
     * same as the existing answer. Therefore verify the row
     * exists before reporting failure.
     */
    if ($stmt->rowCount() === 0) {
        $answerStmt = $this->conn->prepare(
            'SELECT id
             FROM ld_quiz_session_answer
             WHERE quiz_session_id = :session_id
               AND question_id = :question_id
             LIMIT 1'
        );

        $answerStmt->execute([
            ':session_id' => $sessionId,
            ':question_id' => $questionId,
        ]);

        if (!$answerStmt->fetch(PDO::FETCH_ASSOC)) {
            return [
                'success' => false,
                'message' => 'Question answer record not found.'
            ];
        }
    }

    return [
        'success' => true,
        'message' => 'Answer saved.',
        'session_id' => $sessionId,
        'question_id' => $questionId,
        'selected_option_id' => $selectedOptionId
    ];
}

    /**
     * Toggles "mark for review" on a question — independent of whether it's answered.
     */
    public function markForReview(int $sessionId, int $learnerId, int $questionId, bool $marked): array
    {
        $session = $this->getOwnedSession($sessionId, $learnerId);

        if (!$session) {
            return ['success' => false, 'message' => 'Session not found.'];
        }

        $stmt = $this->conn->prepare(
            'UPDATE ld_quiz_session_answer SET is_marked_for_review = :marked
             WHERE quiz_session_id = :session_id AND question_id = :question_id'
        );
        $stmt->execute([
            ':marked' => $marked ? 1 : 0,
            ':session_id' => $sessionId,
            ':question_id' => $questionId,
        ]);

        return ['success' => true, 'message' => $marked ? 'Marked for review.' : 'Unmarked.'];
    }

    /**
     * Answered/unanswered/marked state for every question — powers the number-grid navigator.
     */
    public function getStatus(int $sessionId, int $learnerId): array
    {
        $session = $this->getOwnedSession($sessionId, $learnerId);

        if (!$session) {
            return ['success' => false, 'message' => 'Session not found.'];
        }

        $textColumn = $this->answerTextColumnsAvailable() ? ', text_answer' : '';
        $stmt = $this->conn->prepare(
            'SELECT question_id, selected_option_id, is_marked_for_review' . $textColumn . '
             FROM ld_quiz_session_answer WHERE quiz_session_id = :session_id'
        );
        $stmt->execute([':session_id' => $sessionId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $questionOrder = json_decode($session['question_order'], true) ?? [];
        $orderIndex = array_column($questionOrder, 'question_id');

        $items = array_map(function ($row) {
            return [
                'question_id' => (int) $row['question_id'],
                'answered' => $row['selected_option_id'] !== null
                    || (isset($row['text_answer']) && trim((string) $row['text_answer']) !== ''),
                'is_marked_for_review' => (bool) $row['is_marked_for_review'],
            ];
        }, $rows);

        usort($items, function ($a, $b) use ($orderIndex) {
            return array_search($a['question_id'], $orderIndex) <=> array_search($b['question_id'], $orderIndex);
        });

        $remainingSeconds = $this->getRemainingSeconds($session);

        return [
            'success' => true,
            'status' => $session['status'],
            'remaining_seconds' => $remainingSeconds,
            'items' => $items,
            'strike_count' => $this->examEventCount($sessionId),
        ];
    }

    /**
     * Final submission — locks the session, scores it, and (for Quiz) marks the
     * parent lesson-equivalent item complete via Progress. Caller (the AJAX file)
     * is responsible for calling Progress::markComplete() afterward using the
     * item_type/reference_id and enrollment_id it already has in scope.
     */
    public function submit(int $sessionId, int $learnerId): array
    {
        $session = $this->getOwnedSession($sessionId, $learnerId);

        if (!$session) {
            return ['success' => false, 'message' => 'Session not found.'];
        }

        if ($session['status'] !== 'in_progress') {
            if (in_array($session['status'], ['submitted', 'expired', 'pending_review'], true)) {
                return $this->getFinalizedResult($session);
            }

            return ['success' => false, 'message' => 'This attempt has already been submitted.'];
        }

        if ($this->isExpired($session)) {
            return $this->autoSubmit($sessionId, $learnerId);
        }

        return $this->finalizeSession($session);
    }

    /**
     * Server-side fallback when the timer runs out — force-submits whatever
     * was answered so far. Same finalize logic as a normal submit.
     */
    public function autoSubmit(int $sessionId, int $learnerId): array
    {
        $session = $this->getOwnedSession($sessionId, $learnerId);

        if (!$session) {
            return ['success' => false, 'message' => 'Session not found or already finalized.'];
        }

        if ($session['status'] !== 'in_progress') {
            if (in_array($session['status'], ['submitted', 'expired', 'pending_review'], true)) {
                return $this->getFinalizedResult($session);
            }

            return ['success' => false, 'message' => 'Session not found or already finalized.'];
        }

        return $this->finalizeSession($session, true);
    }

    /**
     * Post-submission breakdown per question. Only returns data if:
     *  1. the session belongs to the requesting learner, AND
     *  2. the session is finalized (not in_progress), AND
     *  3. the parent quiz/evaluation has show_answers_after_submit = true.
     */
    public function getResult(int $sessionId, int $learnerId): array
    {
        $session = $this->getOwnedSession($sessionId, $learnerId);

        if (!$session) {
            return ['success' => false, 'message' => 'Session not found.'];
        }

        if ($session['status'] === 'in_progress') {
            return ['success' => false, 'message' => 'This attempt has not been submitted yet.'];
        }

        $item = $this->getParentItem($session['item_type'], $session['reference_id']);
        $passingScore = $item['passing_score'] ?? null;
        $passed = $session['passed'] !== null
            ? (bool) $session['passed']
            : ($passingScore === null || (float) ($session['score'] ?? 0) >= (float) $passingScore);
        if (($session['status'] ?? '') === 'pending_review') {
            $passed = null;
        }

        if (empty($item['show_answers_after_submit'])) {
            return [
                'success' => true,
                'blind' => true,
                'score' => $session['score'],
                'passed' => $passed,
                'message' => 'Answer review is not enabled for this ' . $session['item_type'] . '.',
            ];
        }

        $gradeCols = $this->answerTextColumnsAvailable()
            ? ', sa.text_answer, sa.grade_pct, sa.grader_comment'
            : '';
        $stmt = $this->conn->prepare(
            'SELECT sa.question_id, sa.selected_option_id, q.question_text, q.question_type' . $gradeCols . '
             FROM ld_quiz_session_answer sa
             JOIN ld_quiz_question q ON q.id = sa.question_id
             WHERE sa.quiz_session_id = :session_id'
        );
        $stmt->execute([':session_id' => $sessionId]);
        $answers = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $paramsByQuestion = [];
        foreach ((json_decode($session['question_order'], true) ?: []) as $orderEntry) {
            if (isset($orderEntry['question_id'], $orderEntry['params']) && is_array($orderEntry['params'])) {
                $paramsByQuestion[(int) $orderEntry['question_id']] = $orderEntry['params'];
            }
        }

        $breakdown = [];
        foreach ($answers as $answer) {
            $questionId = (int) $answer['question_id'];
            $params = $paramsByQuestion[$questionId] ?? null;
            $isText = in_array($answer['question_type'] ?? '', ['short_answer', 'long_answer'], true);
            $options = $this->getOptionsForQuestion($questionId);
            $correctOption = null;
            foreach ($options as $opt) {
                if (!empty($opt['is_correct'])) {
                    $correctOption = (int) $opt['id'];
                    break;
                }
            }

            $breakdown[] = [
                'question_id' => $questionId,
                'question_type' => $answer['question_type'] ?? 'single_choice',
                'question_text' => self::renderParameterizedText((string) $answer['question_text'], $params),
                'options' => array_map(function ($o) use ($params) {
                    return [
                        'id' => (int) $o['id'],
                        'option_text' => self::renderParameterizedText((string) $o['option_text'], $params),
                    ];
                }, $options),
                'selected_option_id' => $answer['selected_option_id'] !== null ? (int) $answer['selected_option_id'] : null,
                'correct_option_id' => $correctOption,
                'is_correct' => $isText
                    ? null
                    : ($answer['selected_option_id'] !== null && (int) $answer['selected_option_id'] === $correctOption),
                'text_answer' => $answer['text_answer'] ?? null,
                'grade_pct' => isset($answer['grade_pct']) && $answer['grade_pct'] !== null ? (float) $answer['grade_pct'] : null,
                'grader_comment' => $answer['grader_comment'] ?? null,
            ];
        }

        return [
            'success' => true,
            'blind' => false,
            'score' => $session['score'],
            'passed' => $passed,
            'questions' => $breakdown,
        ];
    }

    public function getLatestScore(int $learnerId, string $itemType, int $referenceId): ?array
    {
        $stmt = $this->conn->prepare(
            "SELECT * FROM ld_quiz_session
             WHERE learner_id = :learner_id AND item_type = :item_type AND reference_id = :reference_id
               AND status IN ('submitted','expired')
             ORDER BY submitted_at DESC LIMIT 1"
        );
        $stmt->execute([
            ':learner_id' => $learnerId,
            ':item_type' => $itemType,
            ':reference_id' => $referenceId,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    // ------------------------------------------------------------------
    // Internal helpers
    // ------------------------------------------------------------------

    private function finalizeSession(array $session, bool $expired = false): array
    {
        $sessionId = (int) $session['id'];
        $computed = $this->computeScore($session);
        $total = $computed['total'];

        $item = $this->getParentItem($session['item_type'], $session['reference_id']);
        $passingScore = $item['passing_score'] ?? null;

        // Quizzes with ungraded written answers wait for trainer grading;
        // score/passed stay null until every written answer is graded.
        if ($computed['pending_text'] > 0) {
            $update = $this->conn->prepare(
                'UPDATE ld_quiz_session
                 SET status = :status, submitted_at = NOW(), score = NULL, passed = NULL
                 WHERE id = :id'
            );
            $update->execute([':status' => 'pending_review', ':id' => $sessionId]);

            return [
                'success' => true,
                'message' => 'Attempt submitted — your written answers are awaiting trainer grading.',
                'pending_review' => true,
                'score' => null,
                'passed' => null,
                'total_items' => $total,
                'correct_items' => (int) round($computed['points']),
            ];
        }

        $score = $total > 0 ? round(($computed['points'] / $total) * 100, 2) : 0.0;
        $passed = $passingScore === null || $score >= (float) $passingScore;
        $status = $expired ? 'expired' : 'submitted';

        $update = $this->conn->prepare(
            'UPDATE ld_quiz_session
             SET status = :status, submitted_at = NOW(), score = :score, passed = :passed
             WHERE id = :id'
        );
        $update->execute([
            ':status' => $status,
            ':score' => $score,
            ':passed' => $passed ? 1 : 0,
            ':id' => $sessionId,
        ]);

        // Also record into the simple attempt log used by Analytics/Results summaries.
        // ld_quiz_attempt is a quiz-only summary (quiz_id is NOT NULL and every
        // reader joins it back to ld_quiz), so evaluations are tracked through
        // their ld_quiz_session row instead of being written here with a null id.
        $summarySaved = true;
        if ($session['item_type'] === 'quiz') {
            $summarySaved = $this->recordQuizAttempt($session, $score, $total, $passed);
        }

        $result = [
            'success' => true,
            'message' => $expired ? 'Time expired — attempt auto-submitted.' : 'Attempt submitted.',
            'score' => $score,
            'passed' => $passed,
            'total_items' => $total,
            'correct_items' => (int) round($computed['points']),
        ];

        if ($session['item_type'] === 'quiz' && !$summarySaved) {
            $result['warning'] = 'The quiz was submitted, but its reporting summary could not be saved.';
        }

        return $result;
    }

    /**
     * Points across gradable answers. Choice questions score 1/0 via the
     * correct option; written questions (quiz only) score grade_pct/100 once
     * a trainer has graded them. Evaluations keep legacy choice scoring.
     */
    private function computeScore(array $session): array
    {
        $sessionId = (int) $session['id'];
        $isQuiz = ($session['item_type'] ?? '') === 'quiz';
        $gradeCols = $this->answerTextColumnsAvailable();
        $select = 'sa.selected_option_id, o.is_correct, q.question_type'
            . ($gradeCols ? ', sa.grade_pct' : '');

        $stmt = $this->conn->prepare(
            "SELECT $select
             FROM ld_quiz_session_answer sa
             LEFT JOIN ld_quiz_question_option o ON o.id = sa.selected_option_id
             JOIN ld_quiz_question q ON q.id = sa.question_id
             WHERE sa.quiz_session_id = :session_id"
        );
        $stmt->execute([':session_id' => $sessionId]);
        $answers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $points = 0.0;
        $choiceCorrect = 0;
        $textTotal = 0;
        $textGraded = 0;
        foreach ($answers as $answer) {
            $isText = in_array($answer['question_type'] ?? '', ['short_answer', 'long_answer'], true);
            if ($isQuiz && $isText) {
                $textTotal++;
                if (isset($answer['grade_pct']) && $answer['grade_pct'] !== null) {
                    $textGraded++;
                    $points += ((float) $answer['grade_pct']) / 100;
                }
            } elseif (!empty($answer['is_correct'])) {
                $choiceCorrect++;
                $points += 1;
            }
        }

        return [
            'total' => count($answers),
            'points' => $points,
            'choice_correct' => $choiceCorrect,
            'text_total' => $textTotal,
            'text_graded' => $textGraded,
            'pending_text' => $textTotal - $textGraded,
        ];
    }

    /**
     * Grade one written answer (0-100%). When the last written answer is
     * graded the session is finalized: score/passed are set and the attempt
     * summary row is recorded. Caller must authorize the grader.
     */
    public function gradeTextAnswer(int $sessionId, int $questionId, float $gradePct, ?string $comment, int $graderId): array
    {
        if ($gradePct < 0 || $gradePct > 100) {
            return ['success' => false, 'message' => 'Grade must be between 0 and 100.'];
        }
        if (!$this->answerTextColumnsAvailable()) {
            return ['success' => false, 'message' => 'Written-answer grading is not available yet. Ask an administrator to apply the quiz database update.'];
        }

        $session = $this->getSessionById($sessionId);
        if (!$session) {
            return ['success' => false, 'message' => 'Session not found.'];
        }
        if (!in_array($session['status'], ['pending_review', 'submitted', 'expired'], true)) {
            return ['success' => false, 'message' => 'This attempt cannot be graded yet.'];
        }

        $checkStmt = $this->conn->prepare(
            "SELECT sa.id FROM ld_quiz_session_answer sa
             JOIN ld_quiz_question q ON q.id = sa.question_id
             WHERE sa.quiz_session_id = :session_id AND sa.question_id = :question_id
               AND q.question_type IN ('short_answer','long_answer') LIMIT 1"
        );
        $checkStmt->execute([':session_id' => $sessionId, ':question_id' => $questionId]);
        if (!$checkStmt->fetchColumn()) {
            return ['success' => false, 'message' => 'This is not a written answer in this attempt.'];
        }

        $comment = $comment !== null ? trim($comment) : '';
        if (mb_strlen($comment) > 4000) {
            return ['success' => false, 'message' => 'Grader comment is too long (max 4,000 characters).'];
        }

        $stmt = $this->conn->prepare(
            'UPDATE ld_quiz_session_answer
             SET grade_pct = :grade, grader_id = :grader, grader_comment = :comment, graded_at = NOW()
             WHERE quiz_session_id = :session_id AND question_id = :question_id'
        );
        $stmt->execute([
            ':grade' => $gradePct,
            ':grader' => $graderId,
            ':comment' => $comment !== '' ? $comment : null,
            ':session_id' => $sessionId,
            ':question_id' => $questionId,
        ]);

        $computed = $this->computeScore($session);
        $freshSession = $this->getSessionById($sessionId) ?: $session;

        if ($computed['pending_text'] > 0) {
            return [
                'success' => true,
                'message' => 'Written answer graded. ' . $computed['pending_text'] . ' still awaiting grading.',
                'pending_review' => true,
                'pending_text_count' => $computed['pending_text'],
                'score' => null,
                'passed' => null,
            ];
        }

        $total = $computed['total'];
        $score = $total > 0 ? round(($computed['points'] / $total) * 100, 2) : 0.0;
        $item = $this->getParentItem($freshSession['item_type'], $freshSession['reference_id']);
        $passingScore = $item['passing_score'] ?? null;
        $passed = $passingScore === null || $score >= (float) $passingScore;
        $finalStatus = ($freshSession['status'] ?? '') === 'expired' ? 'expired' : 'submitted';

        $update = $this->conn->prepare(
            'UPDATE ld_quiz_session SET status = :status, score = :score, passed = :passed WHERE id = :id'
        );
        $update->execute([
            ':status' => $finalStatus,
            ':score' => $score,
            ':passed' => $passed ? 1 : 0,
            ':id' => $sessionId,
        ]);

        $summarySaved = true;
        if ($freshSession['item_type'] === 'quiz') {
            // Refresh the summary row with the final score.
            try {
                $this->conn->prepare('DELETE FROM ld_quiz_attempt WHERE quiz_session_id = :sid')
                    ->execute([':sid' => $sessionId]);
            } catch (Throwable $e) {
                error_log('[learning] Quiz attempt summary refresh failed for session ' . $sessionId . ': ' . $e->getMessage());
            }
            $summarySaved = $this->recordQuizAttempt($freshSession, $score, $total, $passed);
        }

        return [
            'success' => true,
            'message' => 'Written answer graded — attempt finalized.',
            'pending_review' => false,
            'pending_text_count' => 0,
            'score' => $score,
            'passed' => $passed,
            'summary_saved' => $summarySaved,
        ];
    }

    /**
     * One question for the taker UI. Only the requested question (with
     * per-session parameter substitution) ever reaches the browser; future
     * questions stay on the server until asked for.
     */
    public function getQuestionForSession(int $sessionId, int $learnerId, int $index): array
    {
        $session = $this->getOwnedSession($sessionId, $learnerId);
        if (!$session) {
            return ['success' => false, 'message' => 'Session not found.'];
        }
        if ($session['status'] !== 'in_progress') {
            return ['success' => false, 'message' => 'This attempt is no longer active.'];
        }
        if ($this->isExpired($session)) {
            $this->autoSubmit($sessionId, $learnerId);
            return ['success' => false, 'message' => 'Time is up. This attempt has been auto-submitted.'];
        }

        $questionOrder = json_decode($session['question_order'], true) ?: [];
        $total = count($questionOrder);
        if ($index < 0 || $index >= $total) {
            return ['success' => false, 'message' => 'Question index out of range.'];
        }

        $entry = $questionOrder[$index];
        $questionId = (int) ($entry['question_id'] ?? 0);
        $params = is_array($entry['params'] ?? null) ? $entry['params'] : null;

        $stmt = $this->conn->prepare(
            "SELECT id, question_type, question_text FROM ld_quiz_question
             WHERE id = :id AND status = 'active' LIMIT 1"
        );
        $stmt->execute([':id' => $questionId]);
        $question = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$question) {
            return ['success' => false, 'message' => 'Question not found.'];
        }

        $isText = in_array($question['question_type'], ['short_answer', 'long_answer'], true);
        $options = [];
        if (!$isText) {
            foreach ($entry['option_order'] ?? [] as $optionId) {
                $optStmt = $this->conn->prepare(
                    'SELECT id, option_text FROM ld_quiz_question_option WHERE id = :id AND question_id = :qid LIMIT 1'
                );
                $optStmt->execute([':id' => (int) $optionId, ':qid' => $questionId]);
                $option = $optStmt->fetch(PDO::FETCH_ASSOC);
                if ($option) {
                    $options[] = [
                        'id' => (int) $option['id'],
                        'text' => self::renderParameterizedText((string) $option['option_text'], $params),
                    ];
                }
            }
        }

        $textColumn = $this->answerTextColumnsAvailable() ? ', text_answer' : '';
        $ansStmt = $this->conn->prepare(
            'SELECT selected_option_id, is_marked_for_review' . $textColumn . '
             FROM ld_quiz_session_answer
             WHERE quiz_session_id = :session_id AND question_id = :question_id LIMIT 1'
        );
        $ansStmt->execute([':session_id' => $sessionId, ':question_id' => $questionId]);
        $answer = $ansStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'success' => true,
            'index' => $index,
            'total' => $total,
            'question' => [
                'id' => (int) $question['id'],
                'type' => $question['question_type'],
                'text' => self::renderParameterizedText((string) $question['question_text'], $params),
            ],
            'options' => $options,
            'answer' => [
                'selected_option_id' => isset($answer['selected_option_id']) && $answer['selected_option_id'] !== null ? (int) $answer['selected_option_id'] : null,
                'text_answer' => $answer['text_answer'] ?? null,
                'is_marked_for_review' => (bool) ($answer['is_marked_for_review'] ?? false),
            ],
            'remaining_seconds' => $this->getRemainingSeconds($session),
        ];
    }

    /** Persist an exam-mode event; strike counts are authoritative server-side. */
    public function logExamEvent(int $sessionId, int $learnerId, string $type, ?array $details = null, ?string $ip = null): array
    {
        $allowedTypes = [
            'exam_started', 'honor_accepted', 'fullscreen_denied',
            'strike_tab_hidden', 'strike_blur', 'strike_fullscreen_exit', 'strike_copy_attempt',
        ];
        if (!in_array($type, $allowedTypes, true)) {
            return ['success' => false, 'message' => 'Invalid exam event type.'];
        }

        $session = $this->getOwnedSession($sessionId, $learnerId);
        if (!$session) {
            return ['success' => false, 'message' => 'Session not found.'];
        }
        if ($session['status'] !== 'in_progress') {
            return ['success' => false, 'message' => 'This attempt is no longer active.'];
        }

        try {
            $stmt = $this->conn->prepare(
                'INSERT INTO ld_quiz_exam_event (quiz_session_id, learner_id, event_type, details, ip_address)
                 VALUES (:session_id, :learner_id, :type, :details, :ip)'
            );
            $stmt->execute([
                ':session_id' => $sessionId,
                ':learner_id' => $learnerId,
                ':type' => $type,
                ':details' => $details ? json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
                ':ip' => $ip,
            ]);
        } catch (Throwable $e) {
            error_log('QuizSession::logExamEvent failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Exam events are not available yet. Ask an administrator to apply the quiz database update.'];
        }

        return [
            'success' => true,
            'strike_count' => $this->examEventCount($sessionId),
            'max_strikes' => 3,
        ];
    }

    public function examEventCount(int $sessionId): int
    {
        try {
            $stmt = $this->conn->prepare(
                "SELECT COUNT(*) AS c FROM ld_quiz_exam_event
                  WHERE quiz_session_id = :session_id AND event_type LIKE 'strike_%'"
            );
            $stmt->execute([':session_id' => $sessionId]);
            return (int) $stmt->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }

    public function listExamEvents(int $sessionId): array
    {
        try {
            $stmt = $this->conn->prepare(
                'SELECT id, event_type, details, ip_address, created_at
                   FROM ld_quiz_exam_event
                  WHERE quiz_session_id = :session_id
                  ORDER BY created_at ASC, id ASC'
            );
            $stmt->execute([':session_id' => $sessionId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('QuizSession::listExamEvents failed: ' . $e->getMessage());
            return [];
        }
    }

    private function getSessionById(int $sessionId): ?array
    {
        $stmt = $this->conn->prepare('SELECT * FROM ld_quiz_session WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $sessionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private ?bool $answerTextColumnsCache = null;

    private function answerTextColumnsAvailable(): bool
    {
        if ($this->answerTextColumnsCache !== null) {
            return $this->answerTextColumnsCache;
        }
        try {
            $stmt = $this->conn->prepare(
                "SELECT 1 FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ld_quiz_session_answer' AND COLUMN_NAME = 'text_answer' LIMIT 1"
            );
            $stmt->execute();
            return $this->answerTextColumnsCache = (bool) $stmt->fetchColumn();
        } catch (Throwable $e) {
            return $this->answerTextColumnsCache = false;
        }
    }

    private function getFinalizedResult(array $session): array
    {
        $answerStmt = $this->conn->prepare(
            'SELECT sa.selected_option_id, o.is_correct
             FROM ld_quiz_session_answer sa
             LEFT JOIN ld_quiz_question_option o ON o.id = sa.selected_option_id
             WHERE sa.quiz_session_id = :session_id'
        );
        $answerStmt->execute([':session_id' => (int) $session['id']]);
        $answers = $answerStmt->fetchAll(PDO::FETCH_ASSOC);

        $total = count($answers);
        $correct = 0;
        foreach ($answers as $answer) {
            if (!empty($answer['is_correct'])) {
                $correct++;
            }
        }

        $item = $this->getParentItem($session['item_type'], (int) $session['reference_id']);
        $passingScore = $item['passing_score'] ?? null;
        $passed = $session['passed'] !== null
            ? (bool) $session['passed']
            : ($passingScore === null || (float) ($session['score'] ?? 0) >= (float) $passingScore);

        $isPendingReview = ($session['status'] ?? '') === 'pending_review';
        $summarySaved = true;
        if ($session['item_type'] === 'quiz' && !$isPendingReview) {
            $summarySaved = $this->recordQuizAttempt(
                $session,
                (float) ($session['score'] ?? 0),
                $total,
                $passed
            );
        }

        $result = [
            'success' => true,
            'message' => $isPendingReview
                ? 'Attempt submitted — your written answers are awaiting trainer grading.'
                : 'Attempt submitted.',
            'pending_review' => $isPendingReview,
            'score' => $isPendingReview ? null : ($session['score'] !== null ? (float) $session['score'] : 0.0),
            'passed' => $isPendingReview ? null : $passed,
            'total_items' => $total,
            'correct_items' => $correct,
        ];

        if ($session['item_type'] === 'quiz' && !$summarySaved) {
            $result['warning'] = 'The quiz was submitted, but its reporting summary could not be saved.';
        }

        return $result;
    }

    private function recordQuizAttempt(array $session, float $score, int $total, ?bool $passed): bool
    {
        $sessionId = (int) $session['id'];

        try {
            $existing = $this->conn->prepare(
                'SELECT id FROM ld_quiz_attempt WHERE quiz_session_id = :session_id LIMIT 1'
            );
            $existing->execute([':session_id' => $sessionId]);
            $existingId = $existing->fetchColumn();
            if ($existingId) {
                if (($session['passed'] ?? null) === null) {
                    $repair = $this->conn->prepare(
                        'UPDATE ld_quiz_attempt SET passed = :passed WHERE id = :id'
                    );
                    $repair->execute([
                        ':passed' => $passed ? 1 : 0,
                        ':id' => $existingId,
                    ]);
                }

                return true;
            }

            $attempt = $this->conn->prepare(
                'INSERT INTO ld_quiz_attempt (learner_id, quiz_id, quiz_session_id, score, total_items, passed)
                 VALUES (:learner_id, :quiz_id, :quiz_session_id, :score, :total_items, :passed)'
            );
            $attempt->execute([
                ':learner_id' => $session['learner_id'],
                ':quiz_id' => $session['reference_id'],
                ':quiz_session_id' => $sessionId,
                ':score' => $score,
                ':total_items' => $total,
                ':passed' => $passed ? 1 : 0,
            ]);

            return true;
        } catch (PDOException $e) {
            error_log('[learning] Quiz attempt summary could not be saved for session ' . $sessionId . ': ' . $e->getMessage());

            return false;
        }
    }

    private function getParentItem(string $itemType, int $referenceId): ?array
    {
        $table = $itemType === 'quiz' ? 'ld_quiz' : 'ld_evaluation';

        $stmt = $this->conn->prepare("SELECT * FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $referenceId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function getQuestionPool(string $itemType, int $referenceId): array
    {
        $stmt = $this->conn->prepare(
            "SELECT * FROM ld_quiz_question
             WHERE item_type = :item_type AND reference_id = :reference_id AND status = 'active'"
        );
        $stmt->execute([':item_type' => $itemType, ':reference_id' => $referenceId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function getOptionsForQuestion(int $questionId): array
    {
        $stmt = $this->conn->prepare('SELECT * FROM ld_quiz_question_option WHERE question_id = :question_id');
        $stmt->execute([':question_id' => $questionId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function getActiveSession(int $learnerId, string $itemType, int $referenceId): ?array
    {
        $stmt = $this->conn->prepare(
            "SELECT * FROM ld_quiz_session
             WHERE learner_id = :learner_id AND item_type = :item_type AND reference_id = :reference_id
               AND status = 'in_progress'
             LIMIT 1"
        );
        $stmt->execute([
            ':learner_id' => $learnerId,
            ':item_type' => $itemType,
            ':reference_id' => $referenceId,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function getOwnedSession(int $sessionId, int $learnerId): ?array
    {
        $stmt = $this->conn->prepare('SELECT * FROM ld_quiz_session WHERE id = :id AND learner_id = :learner_id LIMIT 1');
        $stmt->execute([':id' => $sessionId, ':learner_id' => $learnerId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    private function countFinishedAttempts(int $learnerId, string $itemType, int $referenceId): int
    {
        $stmt = $this->conn->prepare(
            "SELECT COUNT(*) FROM ld_quiz_session
             WHERE learner_id = :learner_id AND item_type = :item_type AND reference_id = :reference_id
               AND status IN ('submitted','expired','pending_review')"
        );
        $stmt->execute([
            ':learner_id' => $learnerId,
            ':item_type' => $itemType,
            ':reference_id' => $referenceId,
        ]);

        return (int) $stmt->fetchColumn();
    }

    private function isExpired(array $session): bool
    {
        if ($session['duration_seconds'] === null || (int) $session['duration_seconds'] <= 0) {
            return false; // untimed evaluation
        }

        $elapsed = time() - strtotime($session['started_at']);

        return $elapsed > (int) $session['duration_seconds'];
    }

    /**
     * Generate per-session values for parameterized tokens ({n}, {n2},
     * {n:10:99}, {d:1.5:9.5}) found in question/option text. The same token
     * name within one question always resolves to the same value.
     */
    private function generateQuestionParams(string $questionText, array $optionTexts): array
    {
        $params = [];
        foreach (array_merge([$questionText], $optionTexts) as $text) {
            if (!preg_match_all('/\{([a-zA-Z][a-zA-Z0-9_]*)(?::(-?\d+(?:\.\d+)?):(-?\d+(?:\.\d+)?))?\}/', (string) $text, $matches, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($matches as $token) {
                $name = $token[1];
                if (array_key_exists($name, $params)) {
                    continue;
                }
                $lo = $token[2] ?? '';
                $hi = $token[3] ?? '';
                $isDecimal = ($lo !== '' && strpos($lo, '.') !== false)
                    || ($hi !== '' && strpos($hi, '.') !== false)
                    || preg_match('/^d/i', $name) === 1;
                if ($isDecimal) {
                    $min = $lo !== '' ? (float) $lo : 1.0;
                    $max = $hi !== '' ? (float) $hi : 9.0;
                    if ($max < $min) {
                        [$min, $max] = [$max, $min];
                    }
                    $steps = (int) min(100000, round(($max - $min) * 10));
                    $params[$name] = round($min + mt_rand(0, max(0, $steps)) / 10, 1);
                } else {
                    $min = $lo !== '' ? (int) $lo : 2;
                    $max = $hi !== '' ? (int) $hi : 99;
                    if ($max < $min) {
                        [$min, $max] = [$max, $min];
                    }
                    $params[$name] = mt_rand($min, $max);
                }
            }
        }

        return $params;
    }

    /** Substitute generated values into authored {token} placeholders. */
    public static function renderParameterizedText(string $text, ?array $params): string
    {
        if (!$params) {
            return $text;
        }

        return preg_replace_callback(
            '/\{([a-zA-Z][a-zA-Z0-9_]*)(?::(-?\d+(?:\.\d+)?):(-?\d+(?:\.\d+)?))?\}/',
            static function ($matches) use ($params) {
                $name = $matches[1];
                if (!array_key_exists($name, $params)) {
                    return $matches[0];
                }
                $value = $params[$name];
                if (is_int($value)) {
                    return (string) $value;
                }
                $formatted = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
                return $formatted === '-0' ? '0' : $formatted;
            },
            $text
        );
    }

    private function getRemainingSeconds(array $session): ?int
    {
        if ($session['duration_seconds'] === null || (int) $session['duration_seconds'] <= 0) {
            return null;
        }

        $elapsed = time() - strtotime($session['started_at']);
        $remaining = (int) $session['duration_seconds'] - $elapsed;

        return max(0, $remaining);
    }
}