<?php
include_once __DIR__ . '/../../../classes/Employee.php';
require_once dirname(__DIR__, 3) . '/classes/programfeedback.php';
require_once dirname(__DIR__, 3) . '/classes/trainingobservation.php';
require_once dirname(__DIR__, 5) . '/database/db.php';

function lpf_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function lpf_score_options($selected): string
{
    $labels = [1 => '1 — Needs improvement', 2 => '2 — Developing', 3 => '3 — Meets expectations', 4 => '4 — Strong', 5 => '5 — Excellent'];
    $html = '<option value="">Not rated</option>';
    foreach ($labels as $value => $label) {
        $html .= '<option value="' . $value . '"' . ((string) $selected === (string) $value ? ' selected' : '') . '>' . lpf_h($label) . '</option>';
    }
    return $html;
}

$employeeClass = new Employee();
$learnerId = (int) ($employeeClass->getEmployeeId() ?? 0);

$programId = (int) ($_GET['program_id'] ?? 0);
$program = null;
$courses = [];
$videoConfs = [];

try {
    $database = new Database();
    $pdo = $database->getConnection();

    // Fetch program with instructor
    $stmt = $pdo->prepare("
        SELECT p.id, p.instructor_id, p.title, p.description, p.status, p.created_at,
               CONCAT(emp.first_name, ' ', emp.last_name) AS instructor_name
        FROM ld_program p
        LEFT JOIN em_employees emp ON emp.employee_id = p.instructor_id
        WHERE p.id = :id AND p.status = 'active'
        LIMIT 1
    ");
    $stmt->execute([':id' => $programId]);
    $program = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($program) {
        // Get courses linked via learning_path_item (item_type = 'course' in paths that reference this program)
        // Or courses linked to this program via video_conference
        $confStmt = $pdo->prepare("
            SELECT vc.id AS conf_id, vc.title, vc.scheduled_at, vc.duration_minutes, vc.platform, vc.meeting_link,
                   c.id AS course_id, c.title AS course_title
            FROM ld_video_conference vc
            LEFT JOIN ld_course c ON c.id = vc.course_id
            WHERE vc.program_id = :pid AND vc.status = 'scheduled'
            ORDER BY vc.scheduled_at ASC
        ");
        $confStmt->execute([':pid' => $programId]);
        $videoConfs = $confStmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    DbError::capture($e, 'learner/catalog-subpage/program');
    $program = null;
}

// Participant-only feedback, reflections, and observations shared with this trainee.
$isParticipant = false;
$feedbackSchemaReady = false;
$myFeedback = null;
$feedbackQuestions = [];
$feedbackTrainers = [];
$myReflections = [];
$sharedObservations = [];

if ($program && $learnerId > 0) {
    try {
        $feedbackService = new ProgramFeedback($pdo);
        $feedbackSchemaReady = $feedbackService->schemaReady();
        if ($feedbackSchemaReady && $feedbackService->participantRow((int) $program['id'], $learnerId)) {
            $isParticipant = true;
            $myFeedback = $feedbackService->getForParticipant((int) $program['id'], $learnerId);
            $feedbackQuestions = $feedbackService->questionsForProgram((int) $program['id']);
            $feedbackTrainers = $feedbackService->assignedTrainers((int) $program['id']);
            $myReflections = $feedbackService->reflectionsForProgram((int) $program['id'], $learnerId);

            $observationService = new TrainingObservation($pdo);
            if ($observationService->schemaReady()) {
                $sharedObservations = $observationService->listSharedForTrainee((int) $program['id'], $learnerId);
            }
        }
    } catch (Throwable $e) {
        DbError::capture($e, 'learner/catalog-subpage/program-feedback');
    }
}

if (!$program) {
    echo '<div class="module-content"><div class="mode-card"><h2>Program Not Found</h2><p>The program you are looking for does not exist or is no longer available.</p>';
    echo '</div></div>';
    return;
}
?>

<div class="module-content">
    <div style="margin-bottom:1.5rem;">
        
    </div>

    <!-- Program Header -->
    <div class="mode-card" style="margin-bottom:1.5rem;">
        <div style="display:flex; gap:2rem; align-items:flex-start; flex-wrap:wrap;">
            <div style="width:80px; height:80px; border-radius:14px; background:linear-gradient(135deg, rgba(16,120,40,0.85), rgba(46,184,92,0.7)); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                <i class="fas fa-layer-group" style="color:#fff; font-size:2rem;"></i>
            </div>
            <div style="flex:1 1 300px; min-width:0;">
                <div style="display:flex; gap:0.5rem; margin-bottom:0.75rem; flex-wrap:wrap;">
                    <span class="pill" style="background:linear-gradient(135deg, rgba(16,120,40,0.85), rgba(46,184,92,0.7)); color:#fff;">Program</span>
                    <span class="pill" style="background:#d4edda; color:#155724;">Active</span>
                </div>
                <h1 style="margin:0 0 0.75rem 0; font-size:1.8rem; color:#222;"><?= htmlspecialchars($program['title']) ?></h1>
                <?php if ($program['description']): ?>
                    <p style="color:#555; line-height:1.7; margin:0 0 1.5rem 0;"><?= nl2br(htmlspecialchars($program['description'])) ?></p>
                <?php endif; ?>

                <div style="display:flex; gap:1.5rem; flex-wrap:wrap;">
                    <?php if (!empty($program['instructor_name'])): ?>
                        <div style="display:flex; align-items:center; gap:0.5rem;">
                            <i class="fas fa-user-tie" style="color:var(--primary);"></i>
                            <div>
                                <div style="font-size:0.75rem; color:#999; text-transform:uppercase;">Coordinator</div>
                                <div style="font-weight:600; color:#333;"><a href="<?= htmlspecialchars(LearningProfileLink::url((int) $program['instructor_id'], 'instructor'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($program['instructor_name']) ?></a></div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div style="display:flex; align-items:center; gap:0.5rem;">
                        <i class="fas fa-calendar" style="color:#6c757d;"></i>
                        <div>
                            <div style="font-size:0.75rem; color:#999; text-transform:uppercase;">Created</div>
                            <div style="font-weight:600; color:#333;"><?= date('M j, Y', strtotime($program['created_at'])) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scheduled Sessions -->
    <div class="mode-card">
        <h2 style="margin-bottom:0.5rem;">Scheduled Sessions</h2>
        <p style="color:#666; margin:0 0 1.5rem 0;">Upcoming online training sessions for this program.</p>

        <?php if (empty($videoConfs)): ?>
            <div style="text-align:center; padding:3rem; color:#999;">
                <i class="fas fa-video" style="font-size:2rem; margin-bottom:0.75rem; display:block;"></i>
                No scheduled sessions for this program yet.
            </div>
        <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:1rem;">
                <?php foreach ($videoConfs as $conf): ?>
                    <div style="background:#f9f9f9; border:1px solid #e8e8e8; border-radius:10px; padding:1.25rem;">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:1rem;">
                            <div style="flex:1;">
                                <h3 style="margin:0 0 0.5rem 0; font-size:1rem; color:#222;">
                                    <i class="fas fa-video" style="color:#dc3545; margin-right:0.4rem;"></i>
                                    <?= htmlspecialchars($conf['title']) ?>
                                </h3>
                                <div style="display:flex; gap:1rem; font-size:0.85rem; color:#666; flex-wrap:wrap;">
                                    <span><i class="fas fa-calendar-alt" style="margin-right:4px;"></i><?= date('M j, Y g:i A', strtotime($conf['scheduled_at'])) ?></span>
                                    <?php if ($conf['duration_minutes']): ?>
                                        <span><i class="fas fa-hourglass-half" style="margin-right:4px;"></i><?= $conf['duration_minutes'] ?> min</span>
                                    <?php endif; ?>
                                    <span><i class="fas fa-globe" style="margin-right:4px;"></i><?= ucfirst(str_replace('_', ' ', $conf['platform'])) ?></span>
                                </div>
                            </div>
                            <?php if ($conf['meeting_link']): ?>
                                
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($isParticipant): ?>
        <?php if ($sharedObservations): ?>
            <div class="mode-card" style="margin-bottom:1.5rem;">
                <h2 style="margin-bottom:0.5rem;">Observations shared with you</h2>
                <p style="color:#666; margin-bottom:1rem;">Notes your trainer chose to share from this training.</p>
                <?php foreach ($sharedObservations as $sharedObservation): ?>
                    <div style="border:1px solid #eee; border-radius:10px; padding:1rem; margin-bottom:0.75rem;">
                        <p style="color:#666; font-size:0.85rem;">
                            <?= lpf_h($sharedObservation['trainer_name'] ?? '') ?> · <?= lpf_h($sharedObservation['observed_at'] ?? '') ?>
                        </p>
                        <?php if (!empty($sharedObservation['activity'])): ?>
                            <p><strong>Activity:</strong> <?= lpf_h($sharedObservation['activity']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($sharedObservation['competencies'])): ?>
                            <p>
                                <?php foreach ($sharedObservation['competencies'] as $competency): ?>
                                    <span class="pill"><?= lpf_h($competency['skill_name'] ?? '') ?>: <?= lpf_h(str_replace('_', ' ', (string) ($competency['rating'] ?? ''))) ?></span>
                                <?php endforeach; ?>
                            </p>
                        <?php endif; ?>
                        <?php if (!empty($sharedObservation['strengths'])): ?>
                            <p><strong>Strengths:</strong> <?= lpf_h($sharedObservation['strengths']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($sharedObservation['gaps'])): ?>
                            <p><strong>To develop:</strong> <?= lpf_h($sharedObservation['gaps']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($sharedObservation['follow_up_action'])): ?>
                            <p><strong>Follow-up:</strong> <?= lpf_h($sharedObservation['follow_up_action']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="mode-card" style="margin-bottom:1.5rem;" id="lpf-feedback-card">
            <h2 style="margin-bottom:0.5rem;">Your feedback about this training</h2>
            <p style="color:#666; margin-bottom:1rem;">
                Help us improve this program and support your trainer. Your answers are confidential:
                trainers only see averages and comments once at least 5 trainees have responded.
                <?php if (($myFeedback['status'] ?? '') === 'submitted'): ?>
                    <strong>You have submitted feedback — you can still update it.</strong>
                <?php endif; ?>
            </p>
            <form id="lpf-feedback-form" data-skip>
                <input type="hidden" name="program_id" value="<?= (int) $program['id'] ?>" />
                <?php foreach (ProgramFeedback::DIMENSIONS as $field => $label): ?>
                    <label style="display:block; margin-bottom:0.9rem;">
                        <span style="display:block; font-weight:600; margin-bottom:0.25rem;"><?= lpf_h($label) ?></span>
                        <select name="<?= lpf_h($field) ?>" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;">
                            <?= lpf_score_options($myFeedback[$field] ?? '') ?>
                        </select>
                    </label>
                <?php endforeach; ?>

                <label style="display:block; margin-bottom:0.9rem;">
                    <span style="display:block; font-weight:600; margin-bottom:0.25rem;">Would you recommend this training to a colleague?</span>
                    <select name="would_recommend" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;">
                        <option value="">Choose…</option>
                        <option value="1" <?= (string) ($myFeedback['would_recommend'] ?? '') === '1' ? 'selected' : '' ?>>Yes</option>
                        <option value="0" <?= (string) ($myFeedback['would_recommend'] ?? '') === '0' ? 'selected' : '' ?>>No</option>
                    </select>
                </label>

                <?php foreach ($feedbackTrainers as $trainer): ?>
                    <label style="display:block; margin-bottom:0.9rem;">
                        <span style="display:block; font-weight:600; margin-bottom:0.25rem;">Rate trainer: <?= lpf_h($trainer['full_name'] ?? '') ?></span>
                        <select name="trainer_scores[<?= (int) ($trainer['employee_id'] ?? 0) ?>]" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;">
                            <?= lpf_score_options($myFeedback['trainer_scores'][(int) ($trainer['employee_id'] ?? 0)] ?? '') ?>
                        </select>
                    </label>
                <?php endforeach; ?>

                <?php foreach ($feedbackQuestions as $question): ?>
                    <?php $qid = (int) ($question['id'] ?? 0); $answer = $myFeedback['answers'][$qid] ?? null; ?>
                    <label style="display:block; margin-bottom:0.9rem;">
                        <span style="display:block; font-weight:600; margin-bottom:0.25rem;"><?= lpf_h($question['question_text'] ?? '') ?></span>
                        <?php if (($question['question_type'] ?? '') === 'likert_1_5'): ?>
                            <select name="answers[<?= $qid ?>][rating]" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;">
                                <?= lpf_score_options($answer['rating'] ?? '') ?>
                            </select>
                        <?php elseif (($question['question_type'] ?? '') === 'yes_no'): ?>
                            <select name="answers[<?= $qid ?>][text]" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;">
                                <option value="">Choose…</option>
                                <option value="yes" <?= ($answer['text'] ?? '') === 'yes' ? 'selected' : '' ?>>Yes</option>
                                <option value="no" <?= ($answer['text'] ?? '') === 'no' ? 'selected' : '' ?>>No</option>
                            </select>
                        <?php else: ?>
                            <textarea name="answers[<?= $qid ?>][text]" rows="3" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;"><?= lpf_h($answer['text'] ?? '') ?></textarea>
                        <?php endif; ?>
                    </label>
                <?php endforeach; ?>

                <label style="display:block; margin-bottom:0.9rem;">
                    <span style="display:block; font-weight:600; margin-bottom:0.25rem;">What worked well?</span>
                    <textarea name="what_worked" rows="3" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;"><?= lpf_h($myFeedback['what_worked'] ?? '') ?></textarea>
                </label>
                <label style="display:block; margin-bottom:0.9rem;">
                    <span style="display:block; font-weight:600; margin-bottom:0.25rem;">What should improve?</span>
                    <textarea name="what_to_improve" rows="3" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;"><?= lpf_h($myFeedback['what_to_improve'] ?? '') ?></textarea>
                </label>
                <label style="display:block; margin-bottom:0.9rem;">
                    <span style="display:block; font-weight:600; margin-bottom:0.25rem;">Anything else?</span>
                    <textarea name="additional_comments" rows="2" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;"><?= lpf_h($myFeedback['additional_comments'] ?? '') ?></textarea>
                </label>

                <div style="display:flex; gap:0.75rem; flex-wrap:wrap;">
                    <button type="submit" class="pm-btn pm-btn-quiet" id="lpf-feedback-draft-btn">Save draft</button>
                    <button type="submit" class="pm-btn pm-btn-primary" id="lpf-feedback-submit-btn" name="submitted" value="1">
                        <i class="fas fa-paper-plane" aria-hidden="true"></i> Submit feedback
                    </button>
                </div>
            </form>
        </div>

        <div class="mode-card" style="margin-bottom:1.5rem;">
            <h2 style="margin-bottom:0.5rem;">Reflection</h2>
            <p style="color:#666; margin-bottom:1rem;">Note what you learned, what blocks you, and where you want help. Your trainers can see this.</p>
            <form id="lpf-reflection-form" data-skip>
                <input type="hidden" name="program_id" value="<?= (int) $program['id'] ?>" />
                <label style="display:block; margin-bottom:0.9rem;">
                    <span style="display:block; font-weight:600; margin-bottom:0.25rem;">Date</span>
                    <input type="date" name="reflection_date" value="<?= lpf_h(date('Y-m-d')) ?>" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;" />
                </label>
                <label style="display:block; margin-bottom:0.9rem;">
                    <span style="display:block; font-weight:600; margin-bottom:0.25rem;">Session (optional)</span>
                    <select name="session_id" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;">
                        <option value="">Not session-bound</option>
                        <?php foreach ($videoConfs as $conf): ?>
                            <option value="<?= (int) ($conf['conf_id'] ?? 0) ?>"><?= lpf_h($conf['title'] ?? 'Session') ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label style="display:block; margin-bottom:0.9rem;">
                    <span style="display:block; font-weight:600; margin-bottom:0.25rem;">What I learned</span>
                    <textarea name="learned" rows="3" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;"></textarea>
                </label>
                <label style="display:block; margin-bottom:0.9rem;">
                    <span style="display:block; font-weight:600; margin-bottom:0.25rem;">Blockers</span>
                    <textarea name="blockers" rows="2" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;"></textarea>
                </label>
                <label style="display:block; margin-bottom:0.9rem;">
                    <span style="display:block; font-weight:600; margin-bottom:0.25rem;">Help I need</span>
                    <textarea name="help_needed" rows="2" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;"></textarea>
                </label>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:0.75rem; margin-bottom:0.9rem;">
                    <label style="display:block;">
                        <span style="display:block; font-weight:600; margin-bottom:0.25rem;">Confidence before (1–5)</span>
                        <select name="confidence_before" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;"><?= lpf_score_options('') ?></select>
                    </label>
                    <label style="display:block;">
                        <span style="display:block; font-weight:600; margin-bottom:0.25rem;">Confidence now (1–5)</span>
                        <select name="confidence_after" style="width:100%; padding:0.55rem; border-radius:8px; border:1px solid #ccc;"><?= lpf_score_options('') ?></select>
                    </label>
                </div>
                <button type="submit" class="pm-btn pm-btn-primary" id="lpf-reflection-btn">
                    <i class="fas fa-save" aria-hidden="true"></i> Save reflection
                </button>
            </form>

            <?php if ($myReflections): ?>
                <h3 style="margin:1.25rem 0 0.5rem;">Your past reflections</h3>
                <?php foreach ($myReflections as $reflection): ?>
                    <div style="border-top:1px solid #eee; padding:0.75rem 0;">
                        <p style="color:#666; font-size:0.85rem;"><?= lpf_h($reflection['reflection_date'] ?? '') ?></p>
                        <?php if (!empty($reflection['learned'])): ?><p><strong>Learned:</strong> <?= lpf_h($reflection['learned']) ?></p><?php endif; ?>
                        <?php if (!empty($reflection['blockers'])): ?><p><strong>Blockers:</strong> <?= lpf_h($reflection['blockers']) ?></p><?php endif; ?>
                        <?php if (!empty($reflection['help_needed'])): ?><p><strong>Help needed:</strong> <?= lpf_h($reflection['help_needed']) ?></p><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <script>
        (function () {
            var csrfToken = window.CSRF_TOKEN || (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
            var submitAsDraft = true;

            function bindForm(formId, url, buttonId, successReload) {
                var form = document.getElementById(formId);
                if (!form) return;
                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    var button = document.getElementById(buttonId);
                    var original = button ? button.innerHTML : '';
                    if (button) { button.disabled = true; }
                    var body = new FormData(form);
                    if (formId === 'lpf-feedback-form' && !submitAsDraft) {
                        body.set('submitted', '1');
                    }
                    fetch(url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrfToken },
                        body: body
                    })
                    .then(function (response) { return response.json().then(function (data) { return { ok: response.ok, data: data }; }); })
                    .then(function (result) {
                        if (!result.ok || !result.data.success) {
                            throw new Error(result.data.message || result.data.error || 'Unable to save.');
                        }
                        if (window.showToast) window.showToast(result.data.message || 'Saved.', 'success');
                        if (successReload) setTimeout(function () { window.location.reload(); }, 700);
                    })
                    .catch(function (error) {
                        if (window.showToast) window.showToast(error.message || 'Unable to save.', 'error');
                    })
                    .finally(function () {
                        if (button) { button.disabled = false; button.innerHTML = original; }
                    });
                });
            }

            var draftBtn = document.getElementById('lpf-feedback-draft-btn');
            var submitBtn = document.getElementById('lpf-feedback-submit-btn');
            if (draftBtn) draftBtn.addEventListener('click', function () { submitAsDraft = true; });
            if (submitBtn) submitBtn.addEventListener('click', function () { submitAsDraft = false; });

            bindForm('lpf-feedback-form', 'pages/learner/catalog-subpage/ajax/save-program-feedback.php', 'lpf-feedback-submit-btn', true);
            bindForm('lpf-reflection-form', 'pages/learner/catalog-subpage/ajax/save-trainee-reflection.php', 'lpf-reflection-btn', true);
        })();
        </script>
    <?php endif; ?>
</div>
