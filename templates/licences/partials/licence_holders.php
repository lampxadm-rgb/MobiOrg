<?php
/**
 * Licence holders list (HTMX partial, refreshed after assign/revoke).
 *
 * Variables:
 * @var array<string, mixed>|null $licence licence row (or null)
 * @var array<int, array<string, mixed>> $holders holder rows:
 *      user_id, user_username, user_display_name, assigner_username, assigned_at
 */
use App\Service\LicenceService;

$licenceService = new LicenceService();
?>
<?php if ($holders === []): ?>
    <div class="text-muted small py-2"><?= trans('licences.no_holders') ?></div>
<?php else: ?>
    <div class="list-group list-group-flush">
        <?php foreach ($holders as $holder): ?>
            <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
                <div>
                    <span class="fw-bold"><?= htmlspecialchars($holder['user_username'] ?? ('#' . $holder['user_id'])) ?></span>
                    <?php if (!empty($holder['user_display_name'])): ?>
                        <span class="text-muted small ms-1"><?= htmlspecialchars($holder['user_display_name']) ?></span>
                    <?php endif; ?>
                    <div class="text-muted small">
                        <?= trans('licences.assigned_by') ?>: <?= htmlspecialchars($holder['assigner_username'] ?? '—') ?>
                        · <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string)$holder['assigned_at']))) ?>
                    </div>
                </div>
                <?php if (($licence['id'] ?? 0) > 0): ?>
                    <form method="post" action="/licences/revoke" class="d-inline"
                          onsubmit="return confirm(<?= htmlspecialchars(json_encode(trans('licences.confirm_revoke'), JSON_UNESCAPED_UNICODE)) ?>)">
                        <?php require __DIR__ . '/../../partials/form_csrf.php'; ?>
                        <input type="hidden" name="licence_id" value="<?= (int)$licence['id'] ?>">
                        <input type="hidden" name="user_id" value="<?= (int)$holder['user_id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-x-circle me-1"></i><?= trans('licences.revoke') ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>