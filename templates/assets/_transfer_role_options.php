<?php
/**
 * Partial: <option> elements for the transfer target-role <select>.
 * Rendered by AssetController::transferRoles() via HTMX.
 *
 * @var array<App\Enum\SystemRole> $targetUserRoles  Hangar roles the selected target user holds
 */
use App\Enum\SystemRole;
?>
<option value=""><?= trans('assets.personal_hangar_no_role') ?></option>
<?php foreach ($targetUserRoles as $role): ?>
    <option value="<?= htmlspecialchars($role->value) ?>"><?= htmlspecialchars($role->label()) ?></option>
<?php endforeach; ?>