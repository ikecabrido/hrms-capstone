<?php
require_once dirname(__DIR__, 3) . '/classes/program.php';
require_once dirname(__DIR__, 3) . '/classes/programfeedback.php';
require_once dirname(__DIR__, 5) . '/database/db.php';

function pfb_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function pfb_score_label($value): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    return number_format((float) $value, 1) . ' / 5';
}

$programId = (int) ($_GET['id'] ?? 0);
$actorId = (int) ($_SESSION['employee_id'] ?? 0);
$sessionRole = strtolower((string) ($_SESSION['learning_role'] ?? ''));
$isAdmin = $sessionRole === 'admin' || !empty($_SESSION['is_admin']) || !empty($_SESSION['admin_access']);

$programService = null;
$feedbackService = null;
$schemaReady = false;
$program = null;
$programs = [];
$listingSummaries = [];
$summary = null;
$questionSummary = [];
$trainers = [];
$allowed = true;
$loadError = '';

try {
    $pdo = (new Database())->getConnection();
    $programService = new Program($pdo);
    $feedbackService = new ProgramFeedback($pdo);
    $schemaReady = $programService->schemaReady() && $feedbackService->schemaReady();
    $programs = $programService->getAccessiblePrograms($actorId, $isAdmin);

    if ($programId > 0) {
        $program = $programService->getById($programId);
        if (!$program) {
            $allowed = false;
        } else {
            $allowed = $programService->canEvaluate($programId, $actorId, $isAdmin);
            if ($allowed && $feedbackService->schemaReady()) {
                $summary = $feedbackService->summary($programId, $isAdmin);
                $questionSummary = $feedbackService->questionSummary($programId, $isAdmin);
                $trainers = $feedbackService->assignedTrainers($programId);
            }
        }
    } else {
        foreach ($programs as $listedProgram) {
            $listedId = (int) ($listedProgram['id'] ?? 0);
            if ($listedId > 0 && $feedbackService->schemaReady()) {
                $listedSummary = $feedbackService->summary($listedId, $isAdmin);
                $listingSummaries[$listedId] = [
                    'submitted' => $listedSummary['submitted'],
                    'participants' => $listedSummary['participants'],
                    'response_rate' => $listedSummary['response_rate'],
                    'overall' => $listedSummary['averages']['overall_satisfaction'] ?? null,
                ];
            }
        }
    }
} catch (Throwable $e) {
    DbError::capture($e, 'instructor/training-subpage/program-feedback');
    $loadError = 'The feedback page could not load its data.';
}

$listingUrl = '?page=instructor/training-subpage/program-feedback';
$trainingUrl = '?page=instructor/training';
$evaluationsUrl = '?page=instructor/training-subpage/program-evaluations' . ($programId > 0 ? '&id=' . $programId : '');
$observationsUrl = '?page=instructor/training-subpage/program-observations' . ($programId > 0 ? '&id=' . $programId : '');
$minGroup = ProgramFeedback::MIN_GROUP;
?>

<div class="module-content program-feedback-page">
    <div class="pm-topbar">
        <a class="pm-back" href="<?= pfb_h($trainingUrl) ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to Training</a>
        <div class="pm-topbar-actions">
            <?php if ($programId > 0 && $program && $allowed): ?>
                <a class="pm-btn pm-btn-quiet" href="<?= pfb_h($evaluationsUrl) ?>"><i class="fas fa-clipboard-check" aria-hidden="true"></i> Trainee Evaluations</a>
                <a class="pm-btn pm-btn-quiet" href="<?= pfb_h($observationsUrl) ?>"><i class="fas fa-eye" aria-hidden="true"></i> Observations</a>
            <?php endif; ?>
            <a class="pm-btn pm-btn-quiet" href="<?= pfb_h($listingUrl) ?>"><i class="fas fa-list-check" aria-hidden="true"></i> All Programs</a>
        </div>
    </div>

    <?php if (!$schemaReady): ?>
        <div class="pm-notice is-warning" role="alert">
            <i class="fas fa-database" aria-hidden="true"></i>
            <div>
                <strong>Database update required.</strong>
                Apply <code>modules/learning/sql/add_trainee_feedback_observation_2026-12-15.sql</code> from
                Admin &gt; Moderation &gt; Export LD Database &gt; Apply schema file, then reload this page.
            </div>
        </div>
    <?php endif; ?>

    <?php if ($loadError !== ''): ?>
        <div class="pm-notice is-error" role="alert"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><?= pfb_h($loadError) ?></div>
    <?php endif; ?>

    <?php if ($programId <= 0): ?>
        <section class="pm-card">
            <span class="pm-eyebrow">Trainee feedback</span>
            <h1>Program Feedback</h1>
            <p>See what trainees said about each program run. Averages and comments appear once at least
               <?= (int) $minGroup ?> trainees have responded, so feedback stays confidential in small groups.</p>
        </section>

        <?php if (!$programs): ?>
            <section class="pm-card">
                <h2>No programs yet</h2>
                <p>Programs you train will appear here.</p>
            </section>
        <?php else: ?>
            <div class="pm-grid">
                <?php foreach ($programs as $listedProgram): ?>
                    <?php $listedId = (int) ($listedProgram['id'] ?? 0); $listed = $listingSummaries[$listedId] ?? null; ?>
                    <section class="pm-card">
                        <h3><?= pfb_h($listedProgram['title'] ?? ('Program #' . $listedId)) ?></h3>
                        <?php if ($listed): ?>
                            <p>
                                <?= (int) $listed['submitted'] ?>/<?= (int) $listed['participants'] ?> responded
                                (<?= number_format((float) $listed['response_rate'], 0) ?>%) ·
                                Overall: <?= pfb_score_label($listed['overall']) ?>
                            </p>
                        <?php else: ?>
                            <p>Feedback is not available for this program yet.</p>
                        <?php endif; ?>
                        <a class="pm-btn pm-btn-quiet" href="?page=instructor/training-subpage/program-feedback&id=<?= $listedId ?>">
                            View feedback <i class="fas fa-arrow-right" aria-hidden="true"></i>
                        </a>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php elseif (!$program || !$allowed): ?>
        <section class="pm-card">
            <h1>Feedback unavailable</h1>
            <p>This program could not be found, or you are not assigned to train it.</p>
            <a class="pm-btn pm-btn-quiet" href="<?= pfb_h($listingUrl) ?>">Back to all programs</a>
        </section>
    <?php elseif ($summary !== null): ?>
        <section class="pm-card">
            <span class="pm-eyebrow">Trainee feedback</span>
            <h1><?= pfb_h($program['title'] ?? 'Program') ?></h1>
            <p>
                <strong><?= (int) $summary['submitted'] ?>/<?= (int) $summary['participants'] ?></strong> trainees responded
                (<?= number_format((float) $summary['response_rate'], 0) ?>%).
                <?php if ($summary['suppressed']): ?>
                    Averages and comments stay hidden until at least <?= (int) $minGroup ?> trainees respond.
                <?php elseif ($isAdmin): ?>
                    Administrator view — individual comments are attributed.
                <?php endif; ?>
            </p>
        </section>

        <section class="pm-card">
            <h2><i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> AI feedback digest</h2>
            <p>Summarize what trainees valued and what to improve next run. Draft only — nothing is saved or sent.
               Instructors need the &ldquo;Allow trainer access&rdquo; AI setting enabled by an administrator.</p>
            <button type="button" class="pm-btn pm-btn-quiet" id="pfb-ai-digest-btn" data-program-id="<?= (int) $programId ?>">
                <i class="fas fa-comments" aria-hidden="true"></i> Summarize feedback with AI
            </button>
            <pre id="pfb-ai-result" hidden style="white-space:pre-wrap; margin-top:1rem;"></pre>
        </section>

        <section class="pm-grid">
            <div class="pm-card">
                <h3>Overall satisfaction</h3>
                <p class="pm-big-score"><?= pfb_score_label($summary['averages']['overall_satisfaction'] ?? null) ?></p>
                <?php if ($summary['would_recommend_pct'] !== null): ?>
                    <p><?= number_format((float) $summary['would_recommend_pct'], 0) ?>% would recommend this training</p>
                <?php endif; ?>
            </div>
            <div class="pm-card">
                <h3>Dimension averages</h3>
                <table class="pm-table">
                    <tbody>
                        <?php foreach (ProgramFeedback::DIMENSIONS as $field => $label): ?>
                            <tr>
                                <td><?= pfb_h($label) ?></td>
                                <td><?= pfb_score_label($summary['averages'][$field] ?? null) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php if ($trainers && $summary['trainer_averages']): ?>
            <section class="pm-card">
                <h2>Per-trainer scores</h2>
                <table class="pm-table">
                    <thead>
                        <tr><th>Trainer</th><th>Responses</th><th>Average</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($summary['trainer_averages'] as $trainerAverage): ?>
                            <tr>
                                <td><?= pfb_h($trainerAverage['trainer_name']) ?></td>
                                <td><?= (int) $trainerAverage['responses'] ?></td>
                                <td><?= pfb_score_label($trainerAverage['average']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <section class="pm-card">
            <h2>What trainees said</h2>
            <?php if ($summary['suppressed']): ?>
                <p>Comments appear after at least <?= (int) $minGroup ?> trainees have responded.</p>
            <?php elseif (!$summary['comments'] && !$questionSummary): ?>
                <p>No written comments yet.</p>
            <?php else: ?>
                <?php foreach ($summary['comments'] as $comment): ?>
                    <article class="pm-feedback-comment">
                        <p class="pm-feedback-author"><?= pfb_h($comment['trainee_name']) ?> · <?= pfb_h($comment['submitted_at'] ?? '') ?></p>
                        <?php if (!empty($comment['what_worked'])): ?>
                            <p><strong>Worked well:</strong> <?= pfb_h($comment['what_worked']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($comment['what_to_improve'])): ?>
                            <p><strong>Improve:</strong> <?= pfb_h($comment['what_to_improve']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($comment['additional_comments'])): ?>
                            <p><?= pfb_h($comment['additional_comments']) ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>

                <?php foreach ($questionSummary as $questionEntry): ?>
                    <div class="pm-feedback-question">
                        <h3><?= pfb_h($questionEntry['question']['question_text'] ?? '') ?></h3>
                        <?php if (($questionEntry['question']['question_type'] ?? '') === 'likert_1_5'): ?>
                            <p>Average: <?= pfb_score_label($questionEntry['average']) ?> (<?= (int) $questionEntry['responses'] ?> responses)</p>
                        <?php endif; ?>
                        <?php foreach ($questionEntry['texts'] as $text): ?>
                            <p>“<?= pfb_h($text) ?>”</p>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <script>
        (function () {
            var btn = document.getElementById('pfb-ai-digest-btn');
            if (!btn) return;
            var csrfToken = window.CSRF_TOKEN || (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
            btn.addEventListener('click', function () {
                var out = document.getElementById('pfb-ai-result');
                var original = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Summarizing...';
                fetch('pages/admin/ai-assistant/ajax/trainer-assistant.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrfToken },
                    body: JSON.stringify({ action: 'feedback_digest', program_id: parseInt(btn.dataset.programId || '0', 10) })
                }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
                  .then(function (result) {
                      if (!result.ok || !result.data.success) throw new Error(result.data.error || result.data.message || 'The digest could not be prepared.');
                      out.textContent = result.data.reply || '';
                      out.hidden = false;
                  })
                  .catch(function (error) {
                      if (window.showToast) window.showToast(error.message, 'error');
                  })
                  .finally(function () {
                      btn.disabled = false;
                      btn.innerHTML = original;
                  });
            });
        })();
        </script>
    <?php endif; ?>
</div>
