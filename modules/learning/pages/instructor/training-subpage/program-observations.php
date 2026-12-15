<?php
require_once dirname(__DIR__, 3) . '/classes/program.php';
require_once dirname(__DIR__, 3) . '/classes/programfeedback.php';
require_once dirname(__DIR__, 3) . '/classes/trainingobservation.php';
require_once dirname(__DIR__, 5) . '/database/db.php';

function po_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function po_date($value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '—';
    }
    $timestamp = strtotime($value);
    return $timestamp === false ? $value : date('M j, Y g:i A', $timestamp);
}

$programId = (int) ($_GET['id'] ?? 0);
$traineeFilter = (int) ($_GET['employee_id'] ?? 0);
$actorId = (int) ($_SESSION['employee_id'] ?? 0);
$sessionRole = strtolower((string) ($_SESSION['learning_role'] ?? ''));
$isAdmin = $sessionRole === 'admin' || !empty($_SESSION['is_admin']) || !empty($_SESSION['admin_access']);

$programService = null;
$observationService = null;
$feedbackService = null;
$schemaReady = false;
$program = null;
$programs = [];
$programObservationTotals = [];
$participants = [];
$counts = [];
$skills = [];
$sessions = [];
$observations = [];
$reflections = [];
$allowed = true;
$loadError = '';

try {
    $pdo = (new Database())->getConnection();
    $programService = new Program($pdo);
    $observationService = new TrainingObservation($pdo);
    $feedbackService = new ProgramFeedback($pdo);
    $schemaReady = $programService->schemaReady() && $observationService->schemaReady();
    $programs = $programService->getAccessiblePrograms($actorId, $isAdmin);

    if ($programId > 0) {
        $program = $programService->getById($programId);
        if (!$program) {
            $allowed = false;
        } else {
            $allowed = $programService->canEvaluate($programId, $actorId, $isAdmin);
            if ($allowed && $observationService->schemaReady()) {
                $participants = $programService->getParticipants($programId);
                $counts = $observationService->participantCounts($programId);
                $skills = $programService->getSkills($programId);
                $observations = $observationService->listForProgram($programId, $actorId, $isAdmin, $traineeFilter);
                if ($feedbackService->schemaReady()) {
                    $reflections = $feedbackService->reflectionsForProgram($programId, $traineeFilter);
                }

                try {
                    $stmt = $pdo->prepare(
                        "SELECT id, title, scheduled_at FROM ld_video_conference
                          WHERE program_id = :program_id ORDER BY scheduled_at ASC"
                    );
                    $stmt->execute([':program_id' => $programId]);
                    $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                } catch (Throwable $e) {
                    $sessions = [];
                }
            }
        }
    } elseif ($observationService->schemaReady()) {
        foreach ($programs as $listedProgram) {
            $listedId = (int) ($listedProgram['id'] ?? 0);
            if ($listedId <= 0) {
                continue;
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM ld_training_observation WHERE program_id = :program_id');
            $stmt->execute([':program_id' => $listedId]);
            $programObservationTotals[$listedId] = (int) $stmt->fetchColumn();
        }
    }
} catch (Throwable $e) {
    DbError::capture($e, 'instructor/training-subpage/program-observations');
    $loadError = 'The observations page could not load its data.';
}

$listingUrl = '?page=instructor/training-subpage/program-observations';
$trainingUrl = '?page=instructor/training';
$evaluationsUrl = '?page=instructor/training-subpage/program-evaluations' . ($programId > 0 ? '&id=' . $programId : '');
$feedbackUrl = '?page=instructor/training-subpage/program-feedback' . ($programId > 0 ? '&id=' . $programId : '');
$ratingLabels = [
    '' => 'Not observed',
    'not_yet' => 'Not yet',
    'developing' => 'Developing',
    'competent' => 'Competent',
    'strong' => 'Strong',
];
?>

<div class="module-content program-observations-page">
    <div class="pm-topbar">
        <a class="pm-back" href="<?= po_h($trainingUrl) ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to Training</a>
        <div class="pm-topbar-actions">
            <?php if ($programId > 0 && $program && $allowed): ?>
                <a class="pm-btn pm-btn-quiet" href="<?= po_h($evaluationsUrl) ?>"><i class="fas fa-clipboard-check" aria-hidden="true"></i> Trainee Evaluations</a>
                <a class="pm-btn pm-btn-quiet" href="<?= po_h($feedbackUrl) ?>"><i class="fas fa-comments" aria-hidden="true"></i> Trainee Feedback</a>
            <?php endif; ?>
            <a class="pm-btn pm-btn-quiet" href="<?= po_h($listingUrl) ?>"><i class="fas fa-list-check" aria-hidden="true"></i> All Programs</a>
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
        <div class="pm-notice is-error" role="alert"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><?= po_h($loadError) ?></div>
    <?php endif; ?>

    <?php if ($programId <= 0): ?>
        <section class="pm-card">
            <span class="pm-eyebrow">Structured observation</span>
            <h1>Trainee Observations</h1>
            <p>Open a program to record what you observe trainees doing during sessions, rate them
               against the program skills, and follow up. Observations are private to you until you share one.</p>
        </section>

        <?php if (!$programs): ?>
            <section class="pm-card">
                <h2>No programs yet</h2>
                <p>Programs you train will appear here.</p>
            </section>
        <?php else: ?>
            <div class="pm-grid">
                <?php foreach ($programs as $listedProgram): ?>
                    <?php $listedId = (int) ($listedProgram['id'] ?? 0); ?>
                    <section class="pm-card">
                        <h3><?= po_h($listedProgram['title'] ?? ('Program #' . $listedId)) ?></h3>
                        <p><?= (int) ($programObservationTotals[$listedId] ?? 0) ?> observation(s) recorded</p>
                        <a class="pm-btn pm-btn-quiet" href="?page=instructor/training-subpage/program-observations&id=<?= $listedId ?>">
                            Open observations <i class="fas fa-arrow-right" aria-hidden="true"></i>
                        </a>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php elseif (!$program || !$allowed): ?>
        <section class="pm-card">
            <h1>Observations unavailable</h1>
            <p>This program could not be found, or you are not assigned to train it.</p>
            <a class="pm-btn pm-btn-quiet" href="<?= po_h($listingUrl) ?>">Back to all programs</a>
        </section>
    <?php else: ?>
        <section class="pm-card">
            <span class="pm-eyebrow">Structured observation</span>
            <h1><?= po_h($program['title'] ?? 'Program') ?> — Observations</h1>
            <p>Record observations during sessions. Competency ratings here evidence the final trainee assessment.</p>
            <?php if ($traineeFilter > 0): ?>
                <p>
                    Showing one trainee.
                    <a href="?page=instructor/training-subpage/program-observations&id=<?= (int) $programId ?>">Show all trainees</a>
                </p>
            <?php endif; ?>
        </section>

        <section class="pm-card">
            <h2>Trainees</h2>
            <?php if (!$participants): ?>
                <p>No trainees are assigned to this program yet.</p>
            <?php else: ?>
                <table class="pm-table">
                    <thead>
                        <tr><th>Trainee</th><th>Department</th><th>Observations</th><th>Latest</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($participants as $participant): ?>
                            <?php $pid = (int) ($participant['employee_id'] ?? 0); $count = $counts[$pid] ?? null; ?>
                            <tr>
                                <td><strong><?= po_h($participant['full_name'] ?? ('#' . $pid)) ?></strong></td>
                                <td><?= po_h($participant['department_name'] ?? '—') ?></td>
                                <td><?= (int) ($count['count'] ?? 0) ?></td>
                                <td><?= po_h(po_date($count['latest_at'] ?? '')) ?></td>
                                <td>
                                    <a class="pm-btn pm-btn-quiet" href="?page=instructor/training-subpage/program-observations&id=<?= (int) $programId ?>&employee_id=<?= $pid ?>">
                                        View
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <section class="pm-card" id="po-add-card">
            <h2>Record an observation</h2>
            <form id="po-add-form" data-skip>
                <input type="hidden" name="program_id" value="<?= (int) $programId ?>" />
                <div class="pm-eval-modal-grid">
                    <label class="pm-field">
                        <span>Trainee</span>
                        <select class="pm-input" name="employee_id" required>
                            <option value="">Select a trainee</option>
                            <?php foreach ($participants as $participant): ?>
                                <option value="<?= (int) ($participant['employee_id'] ?? 0) ?>" <?= $traineeFilter === (int) ($participant['employee_id'] ?? 0) ? 'selected' : '' ?>>
                                    <?= po_h($participant['full_name'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="pm-field">
                        <span>Session (optional)</span>
                        <select class="pm-input" name="session_id">
                            <option value="">Not session-bound</option>
                            <?php foreach ($sessions as $session): ?>
                                <option value="<?= (int) ($session['id'] ?? 0) ?>">
                                    <?= po_h(($session['title'] ?? 'Session') . ' · ' . po_date($session['scheduled_at'] ?? '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="pm-field">
                        <span>Observed at</span>
                        <input class="pm-input" type="datetime-local" name="observed_at" value="<?= po_h(date('Y-m-d\TH:i')) ?>" required />
                    </label>
                    <label class="pm-field">
                        <span>Visibility</span>
                        <select class="pm-input" name="visibility">
                            <option value="trainer_only">Private to me</option>
                            <option value="shared_with_trainee">Shared with trainee</option>
                        </select>
                    </label>
                    <label class="pm-field">
                        <span>Activity observed</span>
                        <input class="pm-input" type="text" name="activity" maxlength="255" placeholder="e.g. Group troubleshooting exercise" />
                    </label>
                    <label class="pm-field">
                        <span>Location</span>
                        <input class="pm-input" type="text" name="location" maxlength="255" placeholder="Room / online session" />
                    </label>
                </div>

                <?php if ($skills): ?>
                    <h3>Competency ratings</h3>
                    <p>Rate only what you actually observed.</p>
                    <div class="pm-eval-modal-grid">
                        <?php foreach ($skills as $skill): ?>
                            <label class="pm-field">
                                <span><?= po_h($skill['name'] ?? '') ?></span>
                                <select class="pm-input" name="competencies[<?= (int) ($skill['id'] ?? 0) ?>]">
                                    <?php foreach ($ratingLabels as $value => $label): ?>
                                        <option value="<?= po_h($value) ?>"><?= po_h($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <label class="pm-field">
                    <span>Strengths observed</span>
                    <textarea class="pm-input" name="strengths" rows="3" placeholder="What did the trainee do well?"></textarea>
                </label>
                <label class="pm-field">
                    <span>Gaps / things to develop</span>
                    <textarea class="pm-input" name="gaps" rows="3" placeholder="What needs follow-up?"></textarea>
                </label>
                <label class="pm-field">
                    <span>Follow-up action</span>
                    <textarea class="pm-input" name="follow_up_action" rows="2" placeholder="Coaching, practice task, refresher, mentoring…"></textarea>
                </label>

                <div class="ld-modal-actions">
                    <button type="submit" class="pm-btn pm-btn-primary" id="po-add-submit">
                        <i class="fas fa-eye" aria-hidden="true"></i> Save Observation
                    </button>
                </div>
            </form>
        </section>

        <section class="pm-card">
            <h2>Observation timeline</h2>
            <?php if (!$observations): ?>
                <p>No observations recorded yet for this view.</p>
            <?php else: ?>
                <?php foreach ($observations as $observation): ?>
                    <article class="pm-observation-card">
                        <p class="pm-feedback-author">
                            <?= po_h($observation['trainee_name'] ?? '') ?> · observed by <?= po_h($observation['trainer_name'] ?? '') ?> · <?= po_h(po_date($observation['observed_at'] ?? '')) ?>
                            <?php if (($observation['visibility'] ?? '') === 'shared_with_trainee'): ?>
                                <span class="pm-badge">Shared with trainee</span>
                            <?php else: ?>
                                <span class="pm-badge is-quiet">Private</span>
                            <?php endif; ?>
                        </p>
                        <?php if (!empty($observation['activity'])): ?>
                            <p><strong>Activity:</strong> <?= po_h($observation['activity']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($observation['competencies'])): ?>
                            <p>
                                <?php foreach ($observation['competencies'] as $competency): ?>
                                    <span class="pm-badge"><?= po_h($competency['skill_name'] ?? '') ?>: <?= po_h(str_replace('_', ' ', (string) ($competency['rating'] ?? ''))) ?></span>
                                <?php endforeach; ?>
                            </p>
                        <?php endif; ?>
                        <?php if (!empty($observation['strengths'])): ?>
                            <p><strong>Strengths:</strong> <?= po_h($observation['strengths']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($observation['gaps'])): ?>
                            <p><strong>Gaps:</strong> <?= po_h($observation['gaps']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($observation['follow_up_action'])): ?>
                            <p><strong>Follow-up:</strong> <?= po_h($observation['follow_up_action']) ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <?php if ($reflections): ?>
            <section class="pm-card">
                <h2>Trainee reflections</h2>
                <?php foreach ($reflections as $reflection): ?>
                    <article class="pm-observation-card">
                        <p class="pm-feedback-author"><?= po_h($reflection['trainee_name'] ?? '') ?> · <?= po_h($reflection['reflection_date'] ?? '') ?></p>
                        <?php if (!empty($reflection['learned'])): ?><p><strong>Learned:</strong> <?= po_h($reflection['learned']) ?></p><?php endif; ?>
                        <?php if (!empty($reflection['blockers'])): ?><p><strong>Blockers:</strong> <?= po_h($reflection['blockers']) ?></p><?php endif; ?>
                        <?php if (!empty($reflection['help_needed'])): ?><p><strong>Help needed:</strong> <?= po_h($reflection['help_needed']) ?></p><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <script>
        (function () {
            var form = document.getElementById('po-add-form');
            if (!form) return;
            var csrfToken = window.CSRF_TOKEN || (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

            form.addEventListener('submit', function (event) {
                event.preventDefault();
                var submit = document.getElementById('po-add-submit');
                var original = submit ? submit.innerHTML : '';
                if (submit) {
                    submit.disabled = true;
                    submit.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Saving...';
                }

                fetch('pages/instructor/training-subpage/ajax/save-training-observation.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': csrfToken
                    },
                    body: new FormData(form)
                })
                .then(function (response) { return response.json().then(function (data) { return { ok: response.ok, data: data }; }); })
                .then(function (result) {
                    if (!result.ok || !result.data.success) {
                        throw new Error(result.data.message || result.data.error || 'Unable to save the observation.');
                    }
                    if (window.showToast) window.showToast(result.data.message || 'Observation saved.', 'success');
                    setTimeout(function () { window.location.reload(); }, 700);
                })
                .catch(function (error) {
                    if (window.showToast) window.showToast(error.message || 'Unable to save the observation.', 'error');
                    console.error('Observation save failed:', error);
                })
                .finally(function () {
                    if (submit) {
                        submit.disabled = false;
                        submit.innerHTML = original;
                    }
                });
            });
        })();
        </script>
    <?php endif; ?>
</div>
