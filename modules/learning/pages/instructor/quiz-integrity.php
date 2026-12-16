<?php
require_once dirname(__DIR__, 2) . '/classes/quizsession.php';
require_once dirname(__DIR__, 4) . '/database/db.php';

function qi_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function qi_truncate($value, int $max = 140): string
{
    $value = trim((string) $value);
    return mb_strlen($value) > $max ? mb_substr($value, 0, $max) . '…' : $value;
}

$actorId = (int) ($_SESSION['employee_id'] ?? 0);
$sessionRole = strtolower((string) ($_SESSION['learning_role'] ?? ''));
$isAdmin = $sessionRole === 'admin' || !empty($_SESSION['is_admin']) || !empty($_SESSION['admin_access']);
$quizId = (int) ($_GET['quiz_id'] ?? 0);
$sessionId = (int) ($_GET['session_id'] ?? 0);

$quizzes = [];
$sessions = [];
$detail = null;
$detailAnswers = [];
$detailEvents = [];
$integrityReady = false;
$loadError = '';
$detailDenied = false;

try {
    $pdo = (new Database())->getConnection();

    // Integrity features need the exam-events table + written-answer columns.
    $readyStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.TABLES
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ld_quiz_exam_event'"
    );
    $readyStmt->execute();
    $integrityReady = (int) $readyStmt->fetchColumn() > 0;

    $scopeWhere = $isAdmin ? '1 = 1' : 'c.instructor_id = :actor_id';
    $scopeParams = $isAdmin ? [] : [':actor_id' => $actorId];

    if ($sessionId > 0) {
        $detailStmt = $pdo->prepare(
            "SELECT qs.*, q.title AS quiz_title, c.title AS course_title, c.instructor_id AS course_instructor_id,
                    CONCAT_WS(' ', e.first_name, NULLIF(e.middle_name, ''), e.last_name) AS learner_name
               FROM ld_quiz_session qs
               LEFT JOIN ld_quiz q ON qs.item_type = 'quiz' AND q.id = qs.reference_id
               LEFT JOIN ld_evaluation ev ON qs.item_type = 'evaluation' AND ev.id = qs.reference_id
               LEFT JOIN ld_module m ON m.id = q.module_id
               LEFT JOIN ld_course c ON c.id = COALESCE(m.course_id, ev.course_id)
               LEFT JOIN em_employees e ON e.employee_id = qs.learner_id
              WHERE qs.id = :session_id LIMIT 1"
        );
        $detailStmt->execute([':session_id' => $sessionId]);
        $candidate = $detailStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        if (!$candidate || (!$isAdmin && (int) ($candidate['course_instructor_id'] ?? 0) !== $actorId)) {
            $detailDenied = true;
        } else {
            $detail = $candidate;
            $detail['quiz_title'] = $candidate['quiz_title'] ?? ($candidate['item_type'] === 'evaluation' ? 'Evaluation' : 'Quiz');

            $quizSession = new QuizSession($pdo);
            $detailEvents = $quizSession->listExamEvents($sessionId);

            $textCols = ', NULL AS text_answer, NULL AS grade_pct, NULL AS grader_comment';
            try {
                $colStmt = $pdo->prepare(
                    "SELECT 1 FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ld_quiz_session_answer' AND COLUMN_NAME = 'text_answer' LIMIT 1"
                );
                $colStmt->execute();
                if ($colStmt->fetchColumn()) {
                    $textCols = ', sa.text_answer, sa.grade_pct, sa.grader_comment';
                }
            } catch (Throwable $e) {
                // keep NULL placeholders
            }

            $ansStmt = $pdo->prepare(
                "SELECT sa.question_id, sa.selected_option_id, sa.answered_at,
                        q.question_text, q.question_type,
                        o.option_text AS selected_text, o.is_correct AS selected_is_correct
                        $textCols
                   FROM ld_quiz_session_answer sa
                   JOIN ld_quiz_question q ON q.id = sa.question_id
                   LEFT JOIN ld_quiz_question_option o ON o.id = sa.selected_option_id
                  WHERE sa.quiz_session_id = :session_id"
            );
            $ansStmt->execute([':session_id' => $sessionId]);
            $rawAnswers = $ansStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $paramsByQuestion = [];
            $orderIndex = [];
            foreach ((json_decode($detail['question_order'], true) ?: []) as $idx => $entry) {
                $orderIndex[(int) ($entry['question_id'] ?? 0)] = $idx;
                if (is_array($entry['params'] ?? null)) {
                    $paramsByQuestion[(int) ($entry['question_id'] ?? 0)] = $entry['params'];
                }
            }
            usort($rawAnswers, static function ($a, $b) use ($orderIndex) {
                return ($orderIndex[(int) $a['question_id']] ?? 9999) <=> ($orderIndex[(int) $b['question_id']] ?? 9999);
            });

            $previousAt = !empty($detail['started_at']) ? strtotime((string) $detail['started_at']) : null;
            foreach ($rawAnswers as $rawAnswer) {
                $answeredAt = !empty($rawAnswer['answered_at']) ? strtotime((string) $rawAnswer['answered_at']) : null;
                $delta = null;
                if ($answeredAt !== null && $previousAt !== null) {
                    $delta = $answeredAt - $previousAt;
                }
                if ($answeredAt !== null) {
                    $previousAt = $answeredAt;
                }
                $isText = in_array($rawAnswer['question_type'] ?? '', ['short_answer', 'long_answer'], true);
                $detailAnswers[] = [
                    'question_id' => (int) $rawAnswer['question_id'],
                    'question_text' => QuizSession::renderParameterizedText((string) $rawAnswer['question_text'], $paramsByQuestion[(int) $rawAnswer['question_id']] ?? null),
                    'question_type' => $rawAnswer['question_type'] ?? '',
                    'is_text' => $isText,
                    'selected_text' => $rawAnswer['selected_text'] ?? null,
                    'selected_is_correct' => !empty($rawAnswer['selected_is_correct']),
                    'text_answer' => $rawAnswer['text_answer'] ?? null,
                    'grade_pct' => isset($rawAnswer['grade_pct']) && $rawAnswer['grade_pct'] !== null ? (float) $rawAnswer['grade_pct'] : null,
                    'grader_comment' => $rawAnswer['grader_comment'] ?? null,
                    'answered_at' => $rawAnswer['answered_at'] ?? null,
                    'seconds_since_previous' => $delta,
                ];
            }
        }
    } elseif ($quizId > 0) {
        $stmt = $pdo->prepare(
            "SELECT qs.id, qs.status, qs.score, qs.passed, qs.started_at, qs.submitted_at,
                    COALESCE(q.title, ev.title) AS item_title,
                    CONCAT_WS(' ', e.first_name, NULLIF(e.middle_name, ''), e.last_name) AS learner_name,
                    (SELECT COUNT(*) FROM ld_quiz_exam_event ee
                      WHERE ee.quiz_session_id = qs.id AND ee.event_type LIKE 'strike_%') AS strike_count,
                    (SELECT COUNT(*) FROM ld_quiz_session_answer sa
                      JOIN ld_quiz_question qq ON qq.id = sa.question_id
                     WHERE sa.quiz_session_id = qs.id AND qq.question_type IN ('short_answer','long_answer')) AS text_questions
               FROM ld_quiz_session qs
               LEFT JOIN ld_quiz q ON qs.item_type = 'quiz' AND q.id = qs.reference_id
               LEFT JOIN ld_evaluation ev ON qs.item_type = 'evaluation' AND ev.id = qs.reference_id
               LEFT JOIN ld_module m ON m.id = q.module_id
               LEFT JOIN ld_course c ON c.id = COALESCE(m.course_id, ev.course_id)
               LEFT JOIN em_employees e ON e.employee_id = qs.learner_id
              WHERE qs.reference_id = :quiz_id AND $scopeWhere
              ORDER BY qs.started_at DESC LIMIT 100"
        );
        $stmt->execute($scopeParams + [':quiz_id' => $quizId]);
        $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } else {
        $stmt = $pdo->prepare(
            "SELECT q.id, q.title, c.title AS course_title,
                    (SELECT COUNT(*) FROM ld_quiz_session qs
                      WHERE qs.item_type = 'quiz' AND qs.reference_id = q.id) AS attempt_count,
                    (SELECT COUNT(*) FROM ld_quiz_session qs
                      WHERE qs.item_type = 'quiz' AND qs.reference_id = q.id AND qs.status = 'pending_review') AS pending_count
               FROM ld_quiz q
               JOIN ld_module m ON m.id = q.module_id
               JOIN ld_course c ON c.id = m.course_id
              WHERE $scopeWhere
              ORDER BY c.title ASC, q.title ASC LIMIT 200"
        );
        $stmt->execute($scopeParams);
        $quizzes = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
} catch (Throwable $e) {
    DbError::capture($e, 'instructor/quiz-integrity');
    $loadError = 'The integrity page could not load its data.';
}

$listingUrl = '?page=instructor/quiz-integrity';
$trainingUrl = '?page=instructor/training';
$strikeCount = 0;
foreach ($detailEvents as $event) {
    if (strpos((string) ($event['event_type'] ?? ''), 'strike_') === 0) {
        $strikeCount++;
    }
}
?>

<div class="module-content quiz-integrity-page">
    <div class="pm-topbar">
        <a class="pm-back" href="<?= qi_h($trainingUrl) ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to Training</a>
        <div class="pm-topbar-actions">
            <a class="pm-btn pm-btn-quiet" href="<?= qi_h($listingUrl) ?>"><i class="fas fa-list-check" aria-hidden="true"></i> All Quizzes</a>
        </div>
    </div>

    <?php if (!$integrityReady): ?>
        <div class="pm-notice is-warning" role="alert">
            <i class="fas fa-database" aria-hidden="true"></i>
            <div>
                <strong>Database update required.</strong>
                Apply <code>modules/learning/sql/add_quiz_exam_integrity_2026-12-15.sql</code>, then reload this page.
            </div>
        </div>
    <?php endif; ?>

    <?php if ($loadError !== ''): ?>
        <div class="pm-notice is-error" role="alert"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><?= qi_h($loadError) ?></div>
    <?php endif; ?>

    <?php if ($detailDenied): ?>
        <section class="pm-card">
            <h1>Attempt unavailable</h1>
            <p>This attempt could not be found, or it is outside your instructor scope.</p>
            <a class="pm-btn pm-btn-quiet" href="<?= qi_h($listingUrl) ?>">Back to all quizzes</a>
        </section>
    <?php elseif ($detail): ?>
        <section class="pm-card">
            <span class="pm-eyebrow">Quiz integrity</span>
            <h1><?= qi_h($detail['quiz_title'] ?? 'Quiz') ?> — <?= qi_h($detail['course_title'] ?? '') ?></h1>
            <p>
                Trainee: <strong><?= qi_h($detail['learner_name'] ?? ('#' . ($detail['learner_id'] ?? ''))) ?></strong> ·
                Status: <strong><?= qi_h(str_replace('_', ' ', (string) ($detail['status'] ?? ''))) ?></strong> ·
                Score: <strong><?= $detail['score'] !== null ? qi_h(rtrim(rtrim(number_format((float) $detail['score'], 2, '.', ''), '0'), '.') . '%') : '—' ?></strong> ·
                Started: <?= qi_h($detail['started_at'] ?? '—') ?> ·
                Submitted: <?= qi_h($detail['submitted_at'] ?? '—') ?> ·
                Exam strikes: <strong><?= (int) $strikeCount ?></strong>
            </p>
            <p style="color:#666;">Response-time flags and exam events are review aids for a trainer — they are not automatic proof of misconduct.</p>
        </section>

        <?php if ($detailEvents): ?>
            <section class="pm-card">
                <h2>Exam events</h2>
                <table class="pm-table">
                    <thead><tr><th>Time</th><th>Event</th><th>IP</th></tr></thead>
                    <tbody>
                        <?php foreach ($detailEvents as $event): ?>
                            <tr>
                                <td><?= qi_h($event['created_at'] ?? '') ?></td>
                                <td><?= qi_h(str_replace('_', ' ', (string) ($event['event_type'] ?? ''))) ?></td>
                                <td><?= qi_h($event['ip_address'] ?? '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <section class="pm-card">
            <h2>Answers &amp; timing</h2>
            <table class="pm-table">
                <thead>
                    <tr><th>#</th><th>Question</th><th>Answer</th><th>Result</th><th>Answered at</th><th>Seconds since previous</th><th>Flag</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($detailAnswers as $idx => $answer): ?>
                        <?php
                        $delta = $answer['seconds_since_previous'];
                        $flag = '';
                        if ($delta !== null && $delta <= 4 && ($answer['selected_text'] !== null || !empty($answer['text_answer']))) {
                            $flag = 'Very fast';
                        } elseif ($delta !== null && $delta >= 300) {
                            $flag = 'Long gap';
                        }
                        $resultLabel = $answer['is_text']
                            ? ($answer['grade_pct'] !== null ? number_format((float) $answer['grade_pct'], 0) . '% graded' : 'Awaiting grade')
                            : ($answer['selected_is_correct'] ? 'Correct' : 'Incorrect');
                        ?>
                        <tr>
                            <td><?= (int) ($idx + 1) ?></td>
                            <td>
                                <strong><?= qi_h(qi_truncate($answer['question_text'])) ?></strong><br />
                                <small><?= qi_h(str_replace('_', ' ', $answer['question_type'])) ?></small>
                            </td>
                            <td><?= qi_h(!empty($answer['text_answer']) ? qi_truncate($answer['text_answer'], 220) : qi_truncate($answer['selected_text'] ?? 'Not answered')) ?></td>
                            <td><?= qi_h($resultLabel) ?></td>
                            <td><?= qi_h($answer['answered_at'] ?? '—') ?></td>
                            <td><?= $delta !== null ? (int) $delta . 's' : '—' ?></td>
                            <td><?= $flag !== '' ? '<span class="pm-badge">' . qi_h($flag) . '</span>' : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <?php $textAnswers = array_values(array_filter($detailAnswers, static fn($a) => $a['is_text'])); ?>
        <?php if ($textAnswers): ?>
            <section class="pm-card">
                <h2>Written answers — grading</h2>
                <?php foreach ($textAnswers as $textAnswer): ?>
                    <form class="qi-grade-form" data-skip data-session-id="<?= (int) $detail['id'] ?>" data-question-id="<?= (int) $textAnswer['question_id'] ?>" style="border-top:1px solid #eee; padding-top:1rem; margin-top:1rem;">
                        <p><strong><?= qi_h(qi_truncate($textAnswer['question_text'], 200)) ?></strong></p>
                        <p style="white-space:pre-wrap; background:#f8f8fb; padding:0.75rem; border-radius:8px;"><?= qi_h($textAnswer['text_answer'] ?? 'Not answered') ?></p>
                        <div style="display:grid; grid-template-columns:180px 1fr; gap:0.75rem;">
                            <label class="pm-field">
                                <span>Grade % (0–100)</span>
                                <input class="pm-input" type="number" name="grade_pct" min="0" max="100" step="1" required value="<?= $textAnswer['grade_pct'] !== null ? (int) $textAnswer['grade_pct'] : '' ?>" />
                            </label>
                            <label class="pm-field">
                                <span>Feedback to trainee</span>
                                <textarea class="pm-input qi-grader-comment" name="grader_comment" rows="2"><?= qi_h($textAnswer['grader_comment'] ?? '') ?></textarea>
                            </label>
                        </div>
                        <div style="display:flex; gap:0.6rem; flex-wrap:wrap; margin-top:0.6rem;">
                            <button type="submit" class="pm-btn pm-btn-primary qi-grade-save"><i class="fas fa-check" aria-hidden="true"></i> Save grade</button>
                            <button type="button" class="pm-btn pm-btn-quiet qi-ai-draft"><i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> Draft feedback with AI</button>
                            <span class="qi-grade-status" style="color:#666;"></span>
                        </div>
                    </form>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <script>
        (function () {
            var csrfToken = window.CSRF_TOKEN || (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

            function toast(message, ok) {
                if (window.showToast) window.showToast(message, ok ? 'success' : 'error');
            }

            document.querySelectorAll('.qi-grade-form').forEach(function (form) {
                var sessionId = form.dataset.sessionId;
                var questionId = form.dataset.questionId;
                var statusEl = form.querySelector('.qi-grade-status');

                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    var body = new FormData(form);
                    body.set('session_id', sessionId);
                    body.set('question_id', questionId);
                    statusEl.textContent = 'Saving…';
                    fetch('pages/instructor/ajax/grade-quiz-text-answer.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrfToken },
                        body: body
                    }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
                      .then(function (result) {
                          if (!result.ok || !result.data.success) throw new Error(result.data.message || 'Unable to save the grade.');
                          statusEl.textContent = result.data.message || 'Saved.';
                          toast(result.data.message || 'Grade saved.', true);
                          if (!result.data.pending_review) {
                              setTimeout(function () { window.location.reload(); }, 800);
                          }
                      })
                      .catch(function (error) {
                          statusEl.textContent = '';
                          toast(error.message, false);
                      });
                });

                var draftBtn = form.querySelector('.qi-ai-draft');
                if (draftBtn) {
                    draftBtn.addEventListener('click', function () {
                        statusEl.textContent = 'Drafting…';
                        fetch('pages/admin/ai-assistant/ajax/trainer-assistant.php', {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrfToken },
                            body: JSON.stringify({ action: 'grade_comment_draft', session_id: parseInt(sessionId, 10), question_id: parseInt(questionId, 10) })
                        }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
                          .then(function (result) {
                              if (!result.ok || !result.data.success) throw new Error(result.data.error || result.data.message || 'AI draft unavailable.');
                              form.querySelector('.qi-grader-comment').value = result.data.reply || '';
                              statusEl.textContent = 'AI draft added — review before saving.';
                          })
                          .catch(function (error) {
                              statusEl.textContent = '';
                              toast(error.message, false);
                          });
                    });
                }
            });
        })();
        </script>
    <?php elseif ($quizId > 0): ?>
        <section class="pm-card">
            <h1>Attempts</h1>
            <?php if (!$sessions): ?>
                <p>No attempts recorded for this quiz yet.</p>
            <?php else: ?>
                <table class="pm-table">
                    <thead><tr><th>Trainee</th><th>Status</th><th>Score</th><th>Strikes</th><th>Written</th><th>Started</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($sessions as $listedSession): ?>
                            <tr>
                                <td><?= qi_h($listedSession['learner_name'] ?? ('#' . ($listedSession['learner_id'] ?? ''))) ?></td>
                                <td><?= qi_h(str_replace('_', ' ', (string) ($listedSession['status'] ?? ''))) ?></td>
                                <td><?= $listedSession['score'] !== null ? qi_h(qi_truncate($listedSession['score'], 8)) . '%' : '—' ?></td>
                                <td><?= (int) ($listedSession['strike_count'] ?? 0) ?></td>
                                <td><?= (int) ($listedSession['text_questions'] ?? 0) > 0 ? qi_h($listedSession['text_questions'] . ' written') : '—' ?></td>
                                <td><?= qi_h($listedSession['started_at'] ?? '') ?></td>
                                <td><a class="pm-btn pm-btn-quiet" href="?page=instructor/quiz-integrity&session_id=<?= (int) ($listedSession['id'] ?? 0) ?>">Review</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="pm-card">
            <span class="pm-eyebrow">Quiz integrity</span>
            <h1>Quiz Integrity &amp; Grading</h1>
            <p>Open a quiz to review attempts: per-question timing, exam-mode strikes, and written answers awaiting grades.</p>
        </section>

        <?php if (!$quizzes): ?>
            <section class="pm-card"><p>No quizzes found for your courses yet.</p></section>
        <?php else: ?>
            <div class="pm-grid">
                <?php foreach ($quizzes as $listedQuiz): ?>
                    <section class="pm-card">
                        <h3><?= qi_h($listedQuiz['title'] ?? '') ?></h3>
                        <p><?= qi_h($listedQuiz['course_title'] ?? '') ?> · <?= (int) ($listedQuiz['attempt_count'] ?? 0) ?> attempt(s)</p>
                        <?php if ((int) ($listedQuiz['pending_count'] ?? 0) > 0): ?>
                            <p><span class="pm-badge"><?= (int) $listedQuiz['pending_count'] ?> awaiting grading</span></p>
                        <?php endif; ?>
                        <a class="pm-btn pm-btn-quiet" href="?page=instructor/quiz-integrity&quiz_id=<?= (int) ($listedQuiz['id'] ?? 0) ?>">
                            View attempts <i class="fas fa-arrow-right" aria-hidden="true"></i>
                        </a>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
