<?php
/**
 * Licence holders list (HTMX partial, refreshed after assign/revoke).
 *
 * The Revoke buttons are plain .revoke-btn buttons: the #revokeLicenceModal
 * confirm modal and its event-delegation JS live in templates/licences/index.php
 * (this partial is re-injected by HTMX, so handlers cannot be attached directly).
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
                    <button type="button" class="btn btn-sm btn-outline-danger revoke-btn"
                            data-licence-id="<?= (int)$licence['id'] ?>"
                            data-user-id="<?= (int)$holder['user_id'] ?>"
                            data-user-name="<?= htmlspecialchars($holder['user_username'] ?? ('#' . $holder['user_id'])) ?>">
                        <i class="bi bi-x-circle me-1"></i><?= trans('licences.revoke') ?>
                    </button>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>