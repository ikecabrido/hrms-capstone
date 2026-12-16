<?php
include_once __DIR__ . '/../../../classes/Employee.php';
require_once dirname(__DIR__, 3) . '/classes/enrollment.php';
require_once dirname(__DIR__, 3) . '/classes/quizsession.php';
require_once dirname(__DIR__, 5) . '/database/db.php';

$employeeClass = new Employee();
$learnerId = (int) ($employeeClass->getEmployeeId() ?? 0);

$sessionId = (int) ($_GET['session_id'] ?? 0);
$courseId = (int) ($_GET['course_id'] ?? 0);
$session = null;
$quiz = null;
$questions = [];
$answers = [];
$score = null;
$passed = false;
$enrollment = null;
$moduleId = 0;
$currentPageType = 'quiz';
$currentPageId = 0;

try {
    $database = new Database();
    $pdo = $database->getConnection();

    $stmt = $pdo->prepare("SELECT * FROM ld_quiz_session WHERE id = :id AND learner_id = :lid LIMIT 1");
    $stmt->execute([':id' => $sessionId, ':lid' => $learnerId]);
    $session = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($session) {
        $quizId = (int) $session['reference_id'];
        $currentPageId = $quizId;

        $quizStmt = $pdo->prepare("
             SELECT q.id, q.title, q.passing_score,
                 q.show_answers_after_submit AS show_answers,
                   m.id AS module_id, m.title AS module_title, c.title AS course_title
            FROM ld_quiz q
            JOIN ld_module m ON m.id = q.module_id
            JOIN ld_course c ON c.id = m.course_id
            WHERE q.id = :id LIMIT 1
        ");
        $quizStmt->execute([':id' => $quizId]);
        $quiz = $quizStmt->fetch(PDO::FETCH_ASSOC);

        if ($quiz) {
            $moduleId = (int) $quiz['module_id'];
        }

        if (!$courseId) {
            $courseStmt = $pdo->prepare("SELECT m.course_id FROM ld_quiz q JOIN ld_module m ON m.id = q.module_id WHERE q.id = :qid LIMIT 1");
            $courseStmt->execute([':qid' => $quizId]);
            $courseId = (int) $courseStmt->fetchColumn();
        }

        if ($courseId) {
            $enrollmentObj = new Enrollment($pdo);
            $enrollment = $enrollmentObj->getByLearnerAndCourse($learnerId, $courseId);
        }

        $questionOrder = json_decode($session['question_order'], true) ?? [];

        foreach ($questionOrder as $qo) {
            $qId = (int) $qo['question_id'];
            $qStmt = $pdo->prepare("SELECT id, question_text, question_type FROM ld_quiz_question WHERE id = :id LIMIT 1");
            $qStmt->execute([':id' => $qId]);
            $qRow = $qStmt->fetch(PDO::FETCH_ASSOC);
            if (!$qRow) continue;

            $params = is_array($qo['params'] ?? null) ? $qo['params'] : null;
            $options = [];
            foreach (($qo['option_order'] ?? []) as $optId) {
                $oStmt = $pdo->prepare("SELECT id, option_text FROM ld_quiz_question_option WHERE id = :id AND question_id = :qid LIMIT 1");
                $oStmt->execute([':id' => (int) $optId, ':qid' => $qId]);
                $oRow = $oStmt->fetch(PDO::FETCH_ASSOC);
                if ($oRow) {
                    $oRow['option_text'] = QuizSession::renderParameterizedText((string) $oRow['option_text'], $params);
                    $options[] = $oRow;
                }
            }

            $questions[] = [
                'id' => $qId,
                'question_text' => QuizSession::renderParameterizedText((string) $qRow['question_text'], $params),
                'question_type' => $qRow['question_type'],
                'options' => $options,
            ];
        }

        $gradeColsAvailable = false;
        try {
            $colStmt = $pdo->prepare(
                "SELECT 1 FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ld_quiz_session_answer' AND COLUMN_NAME = 'text_answer' LIMIT 1"
            );
            $colStmt->execute();
            $gradeColsAvailable = (bool) $colStmt->fetchColumn();
        } catch (Throwable $e) {
            $gradeColsAvailable = false;
        }
        $gradeSelect = $gradeColsAvailable ? ', qsa.text_answer, qsa.grade_pct, qsa.grader_comment' : '';

        $ansStmt = $pdo->prepare("
            SELECT qsa.question_id, qsa.selected_option_id, qpo.option_text AS selected_text,
                   qpo.id AS correct_option_id, qq.question_type,
                   (SELECT qqpo2.option_text FROM ld_quiz_question_option qqpo2 WHERE qqpo2.question_id = qsa.question_id AND qqpo2.is_correct = 1 LIMIT 1) AS correct_text
                   $gradeSelect
            FROM ld_quiz_session_answer qsa
            LEFT JOIN ld_quiz_question_option qpo ON qpo.id = qsa.selected_option_id
            JOIN ld_quiz_question qq ON qq.id = qsa.question_id
            WHERE qsa.quiz_session_id = :sid
        ");
        $ansStmt->execute([':sid' => $sessionId]);
        $ansRows = $ansStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($ansRows as $ar) {
            $isTextQuestion = in_array($ar['question_type'] ?? '', ['short_answer', 'long_answer'], true);
            $gradePct = isset($ar['grade_pct']) && $ar['grade_pct'] !== null ? (float) $ar['grade_pct'] : null;
            $answers[(int) $ar['question_id']] = [
                'selected_option_id' => $ar['selected_option_id'] !== null ? (int) $ar['selected_option_id'] : null,
                'selected_text' => $ar['selected_text'] ?? 'Not answered',
                'correct_text' => $ar['correct_text'] ?? '',
                'is_correct' => $isTextQuestion
                    ? ($gradePct !== null && $gradePct >= 50)
                    : ($ar['selected_text'] === $ar['correct_text'] && $ar['selected_text'] !== null),
                'text_answer' => $ar['text_answer'] ?? null,
                'grade_pct' => $gradePct,
                'grader_comment' => $ar['grader_comment'] ?? null,
            ];
        }

        if ($session['score'] !== null) {
            $score = (float) $session['score'];
            $passed = $quiz && $quiz['passing_score'] && $score >= $quiz['passing_score'];
        }
    }
} catch (Throwable $e) {
    DbError::capture($e, 'learner/study-subpage/quiz-review');
    $session = null;
}

if (!$session || !$quiz) {
    echo '<div class="module-content"><div class="mode-card"><h2>Results Not Found</h2><p>Unable to load quiz results.</p>';
    echo '<a href="?page=learner/study" style="display:inline-block; margin-top:1rem; padding:0.6rem 1.2rem; background:var(--primary); color:#fff; border-radius:6px; text-decoration:none;">Back to Study</a></div></div>';
    return;
}
$correctCount = count(array_filter($answers, fn($a) => $a['is_correct']));
$totalCount = count($answers);
$isPendingReview = ($session['status'] ?? '') === 'pending_review';
?>

<div class="module-content">
<?php require_once __DIR__ . '/includes/course-sidebar.php'; ?>

    <div class="study-breadcrumb">
        <a href="?page=learner/study"><i class="fas fa-book-open"></i> My Study</a>
        <i class="fas fa-chevron-right sep"></i>
        <a href="?page=learner/study-subpage/course&course_id=<?= $courseId ?>"><?= htmlspecialchars($quiz['course_title']) ?></a>
        <i class="fas fa-chevron-right sep"></i>
        <span class="current">Quiz Results</span>
    </div>

    <!-- Score Card -->
    <div class="mode-card" style="max-width:700px; margin:0 auto 1.5rem; text-align:center; padding:2.5rem;">
        <div style="width:100px; height:100px; border-radius:50%; background:<?= $isPendingReview ? '#fff3cd' : ($passed ? '#d4edda' : '#f8d7da') ?>; color:<?= $isPendingReview ? '#856404' : ($passed ? '#155724' : '#721c24') ?>; display:flex; align-items:center; justify-content:center; margin:0 auto 1.5rem; border:4px solid <?= $isPendingReview ? '#ffc107' : ($passed ? '#28a745' : '#dc3545') ?>;">
            <i class="fas <?= $isPendingReview ? 'fa-hourglass-half' : ($passed ? 'fa-check' : 'fa-times') ?>" style="font-size:2.5rem;"></i>
        </div>
        <h1 style="margin:0 0 0.5rem 0; font-size:2rem;"><?= $isPendingReview ? 'Awaiting Trainer Grading' : ($passed ? 'Passed!' : 'Not Passed') ?></h1>
        <?php if ($isPendingReview): ?>
            <p style="color:#666; margin:0 0 1.5rem 0;">Your written answers are being graded by your trainer. Your final score will appear here once grading is complete.</p>
        <?php endif; ?>
        <p style="color:#666; margin:0 0 1.5rem 0;"><?= htmlspecialchars($quiz['title']) ?></p>

        <div style="display:flex; justify-content:center; gap:2rem; flex-wrap:wrap;">
            <div style="text-align:center;">
                <div style="font-size:2.5rem; font-weight:700; color:var(--primary);"><?= $score !== null ? round($score, 1) . '%' : 'N/A' ?></div>
                <div style="font-size:0.85rem; color:var(--text-muted);">Your Score</div>
            </div>
            <div style="text-align:center;">
                <div style="font-size:2.5rem; font-weight:700; color:var(--primary);"><?= $correctCount ?>/<?= $totalCount ?></div>
                <div style="font-size:0.85rem; color:var(--text-muted);">Correct Answers</div>
            </div>
            <div style="text-align:center;">
                <div style="font-size:2.5rem; font-weight:700; color:var(--primary);"><?= $quiz['passing_score'] ? $quiz['passing_score'] . '%' : 'N/A' ?></div>
                <div style="font-size:0.85rem; color:var(--text-muted);">Passing Score</div>
            </div>
        </div>
    </div>

    <?php if ($quiz['show_answers']): ?>
        <!-- Answer Review -->
        <div class="mode-card" style="max-width:700px; margin:0 auto;">
            <h2 style="margin-bottom:1.5rem;">Answer Review</h2>
            <?php foreach ($questions as $idx => $question):
                $ans = $answers[$question['id']] ?? null;
            ?>
                <div style="margin-bottom:1.5rem; padding:1.25rem; background:var(--surface, #fff); border:1px solid <?= ($ans && $ans['is_correct']) ? 'rgba(40,167,69,0.3)' : 'rgba(220,53,69,0.3)' ?>; border-radius:10px;">
                    <div style="display:flex; align-items:center; gap:0.75rem; margin-bottom:0.75rem;">
                        <span style="background:var(--primary); color:#fff; width:28px; height:28px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:0.8rem; flex-shrink:0;"><?= $idx + 1 ?></span>
                        <i class="fas <?= ($ans && $ans['is_correct']) ? 'fa-check-circle' : 'fa-times-circle' ?>" style="color:<?= ($ans && $ans['is_correct']) ? '#28a745' : '#dc3545' ?>; font-size:1.2rem;"></i>
                    </div>
                    <p style="font-weight:600; margin:0 0 0.75rem 0;"><?= htmlspecialchars($question['question_text']) ?></p>
                    <div style="padding:0.5rem 0.75rem; background:rgba(32,0,130,0.04); border-radius:6px; font-size:0.9rem; margin-bottom:0.3rem;">
                        <strong>Your answer:</strong> <?= htmlspecialchars(!empty($ans['text_answer']) ? $ans['text_answer'] : ($ans['selected_text'] ?? 'Not answered')) ?>
                    </div>
                    <?php if (($ans['grade_pct'] ?? null) !== null): ?>
                        <div style="padding:0.5rem 0.75rem; background:rgba(32,0,130,0.04); border-radius:6px; font-size:0.9rem; margin-bottom:0.3rem;">
                            <strong>Trainer grade:</strong> <?= htmlspecialchars(rtrim(rtrim(number_format((float) $ans['grade_pct'], 2, '.', ''), '0'), '.')) ?>%
                            <?php if (!empty($ans['grader_comment'])): ?> — <?= htmlspecialchars($ans['grader_comment']) ?><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!$ans['is_correct'] && !empty($ans['correct_text']) && empty($ans['text_answer'])): ?>
                        <div style="padding:0.5rem 0.75rem; background:rgba(40,167,69,0.08); border-radius:6px; font-size:0.9rem;">
                            <strong>Correct answer:</strong> <?= htmlspecialchars($ans['correct_text']) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div style="text-align:center; margin-top:1.5rem;">
        <a href="?page=learner/study-subpage/quiz&quiz_id=<?= $quiz['id'] ?>&course_id=<?= $courseId ?>" style="display:inline-flex; align-items:center; gap:0.5rem; padding:0.75rem 1.5rem; background:var(--primary); color:#fff; border-radius:8px; text-decoration:none; font-weight:600; margin-right:0.5rem;">
            <i class="fas fa-redo"></i> Retake Quiz
        </a>
        <a href="?page=learner/study-subpage/course&course_id=<?= $courseId ?>" style="display:inline-flex; align-items:center; gap:0.5rem; padding:0.75rem 1.5rem; background:var(--surface, #f0f0f0); border:1px solid rgba(32,0,130,0.12); border-radius:8px; text-decoration:none; font-weight:600; color:inherit;">
            <i class="fas fa-arrow-left"></i> Back to Course
        </a>
    </div>

<?php require_once __DIR__ . '/includes/course-sidebar-footer.php'; ?>
</div>

<script>
/* Submitting a quiz lands here — open the course panel so the learner can pick
   up the next item straight away. */
(function() {
    if (typeof studyOpenSidebar === 'function') studyOpenSidebar();
})();
</script>
