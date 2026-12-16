<?php
require_once dirname(__DIR__, 3) . '/classes/recognitionunlock.php';
require_once dirname(__DIR__, 5) . '/database/db.php';

function ru_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$actorId = (int) ($_SESSION['employee_id'] ?? 0);
$sessionRole = strtolower((string) ($_SESSION['learning_role'] ?? ''));
$isAdmin = $sessionRole === 'admin' || !empty($_SESSION['is_admin']) || !empty($_SESSION['admin_access']);
$statusFilter = trim((string) ($_GET['status'] ?? ''));
if ($statusFilter !== '' && !in_array($statusFilter, RecognitionUnlock::STATUSES, true)) {
    $statusFilter = '';
}

$unlocks = [];
$countsByStatus = array_fill_keys(RecognitionUnlock::STATUSES, 0);
$syncedOnLoad = 0;
$loadError = '';

try {
    $pdo = (new Database())->getConnection();
    $service = new RecognitionUnlock($pdo);
    $syncedOnLoad = $service->syncFromEnrollments($actorId, $isAdmin);
    foreach (RecognitionUnlock::STATUSES as $statusName) {
        $countsByStatus[$statusName] = count($service->listForViewer($actorId, $isAdmin, $statusName));
    }
    $unlocks = $service->listForViewer($actorId, $isAdmin, $statusFilter);
} catch (Throwable $e) {
    DbError::capture($e, 'instructor/training-subpage/recognition-unlocks');
    $loadError = 'Recognition rewards could not be loaded.';
}

$trainingUrl = '?page=instructor/training';
$performanceUrl = '?page=instructor/training-subpage/performance-recommendations';
$statusLabels = [
    'unlocked' => 'Unlocked',
    'redeemed' => 'Redeemed',
    'expired' => 'Expired',
];
?>

<div class="module-content recognition-unlocks-page">
    <div class="pm-topbar">
        <a class="pm-back" href="<?= ru_h($trainingUrl) ?>"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to Training</a>
        <div class="pm-topbar-actions">
            <a class="pm-btn pm-btn-quiet" href="<?= ru_h($performanceUrl) ?>"><i class="fas fa-briefcase" aria-hidden="true"></i> Performance Recommendations</a>
            <button type="button" class="pm-btn pm-btn-quiet" id="ru-sync-btn"><i class="fas fa-rotate" aria-hidden="true"></i> Sync statuses</button>
        </div>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="pm-notice is-error" role="alert"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><?= ru_h($loadError) ?></div>
    <?php endif; ?>

    <section class="pm-card">
        <span class="pm-eyebrow">Engagement → Learning</span>
        <h1>Recognition Rewards</h1>
        <p>Reward courses unlocked by approved recognitions in Employee Engagement<?php if ($syncedOnLoad > 0): ?> (<?= (int) $syncedOnLoad ?> synced just now)<?php endif; ?>.
           Redeeming sends the trainee their course invitation; rewards for courses they already take redeem automatically.</p>
        <p>
            <?php foreach ($statusLabels as $statusName => $statusLabel): ?>
                <a class="pm-badge<?= $statusFilter === $statusName ? '' : ' is-quiet' ?>" href="?page=instructor/training-subpage/recognition-unlocks&status=<?= ru_h($statusName) ?>">
                    <?= ru_h($statusLabel) ?> (<?= (int) $countsByStatus[$statusName] ?>)
                </a>
            <?php endforeach; ?>
            <?php if ($statusFilter !== ''): ?>
                <a class="pm-badge is-quiet" href="?page=instructor/training-subpage/recognition-unlocks">All</a>
            <?php endif; ?>
        </p>
    </section>

    <section class="pm-card">
        <?php if (!$unlocks): ?>
            <p>No recognition rewards<?php if ($statusFilter !== ''): ?> with status “<?= ru_h($statusLabels[$statusFilter] ?? $statusFilter) ?>”<?php endif; ?> yet.
               Approved recognitions from Employee Engagement will appear here automatically.</p>
        <?php else: ?>
            <table class="pm-table">
                <thead>
                    <tr><th>Employee</th><th>Category</th><th>Reward course</th><th>Status</th><th>Unlocked</th><th>Redeemed</th><th>Enrollment</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($unlocks as $unlock): ?>
                        <tr>
                            <td><strong><?= ru_h($unlock['learner_name'] ?? ('#' . ($unlock['learner_id'] ?? ''))) ?></strong></td>
                            <td><?= ru_h($unlock['recognition_category'] ?? '') ?></td>
                            <td><?= ru_h($unlock['course_title'] ?? ('#' . ($unlock['course_id'] ?? ''))) ?></td>
                            <td><span class="pm-badge"><?= ru_h($statusLabels[$unlock['status']] ?? $unlock['status'] ?? '') ?></span></td>
                            <td><?= ru_h($unlock['unlocked_at'] ?? '') ?></td>
                            <td><?= ru_h($unlock['redeemed_at'] ?? '—') ?></td>
                            <td><?= ru_h(str_replace('_', ' ', (string) ($unlock['enrollment_status'] ?? '—'))) ?></td>
                            <td>
                                <?php if (($unlock['status'] ?? '') === 'unlocked'): ?>
                                    <button type="button" class="pm-btn pm-btn-primary ru-action-btn" data-action="redeem" data-id="<?= (int) ($unlock['id'] ?? 0) ?>">
                                        <i class="fas fa-gift" aria-hidden="true"></i> Redeem
                                    </button>
                                    <button type="button" class="pm-btn pm-btn-quiet ru-action-btn" data-action="expire" data-id="<?= (int) ($unlock['id'] ?? 0) ?>">Expire</button>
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
        fetch('pages/instructor/training-subpage/ajax/manage-recognition-unlock.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrfToken },
            body: body
        }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
          .then(function (result) {
              if (!result.ok || !result.data.success) throw new Error(result.data.message || 'Unable to update the reward.');
              if (window.showToast) window.showToast(result.data.message, 'success');
              setTimeout(function () { window.location.reload(); }, 600);
          })
          .catch(function (error) {
              if (button) button.disabled = false;
              if (window.showToast) window.showToast(error.message, 'error');
          });
    }

    document.querySelectorAll('.ru-action-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            postAction(btn.dataset.action, btn.dataset.id, btn);
        });
    });

    var syncBtn = document.getElementById('ru-sync-btn');
    if (syncBtn) {
        syncBtn.addEventListener('click', function () { postAction('sync', 0, syncBtn); });
    }
})();
</script>
