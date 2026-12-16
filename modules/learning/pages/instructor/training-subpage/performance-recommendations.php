<?php
require_once dirname(__DIR__, 3) . '/classes/trainingrecommendation.php';
require_once dirname(__DIR__, 5) . '/database/db.php';

function pr_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$actorId = (int) ($_SESSION['employee_id'] ?? 0);
$sessionRole = strtolower((string) ($_SESSION['learning_role'] ?? ''));
$isAdmin = $sessionRole === 'admin' || !empty($_SESSION['is_admin']) || !empty($_SESSION['admin_access']);
$statusFilter = trim((string) ($_GET['status'] ?? ''));
if ($statusFilter !== '' && !in_array($statusFilter, TrainingRecommendation::STATUSES, true)) {
    $statusFilter = '';
}

$recommendations = [];
$countsByStatus = array_fill_keys(TrainingRecommendation::STATUSES, 0);
$syncedOnLoad = 0;
$loadError = '';

try {
    $pdo = (new Database())->getConnection();
    $service = new TrainingRecommendation($pdo);
    $syncedOnLoad = $service->syncFromEnrollments($actorId, $isAdmin);
    foreach (TrainingRecommendation::STATUSES as $statusName) {
        $countsByStatus[$statusName] = count($service->listForViewer($actorId, $isAdmin, $statusName));
    }
    $recommendations = $service->listForViewer($actorId, $isAdmin, $statusFilter);
} catch (Throwable $e) {
    DbError::capture($e, 'instructor/training-subpage/performance-recommendations');
    $loadError = 'Performance recommendations could not be loaded.';
}

$trainingUrl = '?page=instructor/training';
$recognitionUrl = '?page=instructor/training-subpage/recognition-unlocks';
$statusLabels = [
    'recommended' => 'Recommended',
    'invited' => 'Invited',
    'enrolled' => 'Enrolled',
    'completed' => 'Completed',
    'declined' => 'Declined',
];
?>

<div class="module-content performance-recommendations-page">
    <div class="pm-topbar">
        <a class="pm-back" href="<?= pr_h($trainingUrl) ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to Training</a>
        <div class="pm-topbar-actions">
            <a class="pm-btn pm-btn-quiet" href="<?= pr_h($recognitionUrl) ?>"><i class="fas fa-award" aria-hidden="true"></i> Recognition Rewards</a>
            <button type="button" class="pm-btn pm-btn-quiet" id="pr-sync-btn"><i class="fas fa-rotate" aria-hidden="true"></i> Sync statuses</button>
        </div>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="pm-notice is-error" role="alert"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><?= pr_h($loadError) ?></div>
    <?php endif; ?>

    <section class="pm-card">
        <span class="pm-eyebrow">Performance → Learning</span>
        <h1>Performance Recommendations</h1>
        <p>Training recommended from employee appraisals in Performance Management. Statuses sync from
           enrollments<?php if ($syncedOnLoad > 0): ?> (<?= (int) $syncedOnLoad ?> updated just now)<?php endif; ?>.
           Completion data flows back to Performance via the training-completion API.</p>
        <p>
            <?php foreach ($statusLabels as $statusName => $statusLabel): ?>
                <a class="pm-badge<?= $statusFilter === $statusName ? '' : ' is-quiet' ?>" href="?page=instructor/training-subpage/performance-recommendations&status=<?= pr_h($statusName) ?>">
                    <?= pr_h($statusLabel) ?> (<?= (int) $countsByStatus[$statusName] ?>)
                </a>
            <?php endforeach; ?>
            <?php if ($statusFilter !== ''): ?>
                <a class="pm-badge is-quiet" href="?page=instructor/training-subpage/performance-recommendations">All</a>
            <?php endif; ?>
        </p>
    </section>

    <section class="pm-card">
        <?php if (!$recommendations): ?>
            <p>No recommendations<?php if ($statusFilter !== ''): ?> with status “<?= pr_h($statusLabels[$statusFilter] ?? $statusFilter) ?>”<?php endif; ?> yet.
               Approved recommendations from Performance Management will appear here automatically.</p>
        <?php else: ?>
            <table class="pm-table">
                <thead>
                    <tr><th>Employee</th><th>Development area</th><th>Course</th><th>Priority</th><th>Source</th><th>Status</th><th>Enrollment</th><th>Received</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recommendations as $recommendation): ?>
                        <tr>
                            <td><strong><?= pr_h($recommendation['employee_name'] ?? ('#' . ($recommendation['employee_id'] ?? ''))) ?></strong></td>
                            <td><?= pr_h($recommendation['development_area'] ?? '') ?></td>
                            <td><?= pr_h($recommendation['course_title'] ?? ('#' . ($recommendation['course_id'] ?? ''))) ?></td>
                            <td><?= pr_h(ucfirst(strtolower((string) ($recommendation['priority_level'] ?? '')))) ?></td>
                            <td><?= pr_h($recommendation['source'] ?? '') ?></td>
                            <td><span class="pm-badge"><?= pr_h($statusLabels[$recommendation['status']] ?? $recommendation['status'] ?? '') ?></span></td>
                            <td><?= pr_h(str_replace('_', ' ', (string) ($recommendation['enrollment_status'] ?? '—'))) ?></td>
                            <td><?= pr_h($recommendation['created_at'] ?? '') ?></td>
                            <td>
                                <?php if (($recommendation['status'] ?? '') === 'recommended'): ?>
                                    <button type="button" class="pm-btn pm-btn-primary pr-action-btn" data-action="invite" data-id="<?= (int) ($recommendation['id'] ?? 0) ?>">
                                        <i class="fas fa-paper-plane" aria-hidden="true"></i> Invite
                                    </button>
                                <?php endif; ?>
                                <?php if (in_array($recommendation['status'] ?? '', ['recommended', 'invited'], true)): ?>
                                    <button type="button" class="pm-btn pm-btn-quiet pr-action-btn" data-action="decline" data-id="<?= (int) ($recommendation['id'] ?? 0) ?>">Decline</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<script>
(function () {
    var csrfToken = window.CSRF_TOKEN || (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function postAction(action, id, button) {
        var body = new URLSearchParams({ action: action, id: id || 0 });
        if (button) button.disabled = true;
        fetch('pages/instructor/training-subpage/ajax/manage-performance-recommendation.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrfToken },
            body: body
        }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
          .then(function (result) {
              if (!result.ok || !result.data.success) throw new Error(result.data.message || 'Unable to update the recommendation.');
              if (window.showToast) window.showToast(result.data.message, 'success');
              setTimeout(function () { window.location.reload(); }, 600);
          })
          .catch(function (error) {
              if (button) button.disabled = false;
              if (window.showToast) window.showToast(error.message, 'error');
          });
    }

    document.querySelectorAll('.pr-action-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            postAction(btn.dataset.action, btn.dataset.id, btn);
        });
    });

    var syncBtn = document.getElementById('pr-sync-btn');
    if (syncBtn) {
        syncBtn.addEventListener('click', function () { postAction('sync', 0, syncBtn); });
    }
})();
</script>
