<?php
/**
 * Variabili attese:
 * @var array $role (Dati del ruolo: id, name, system_role, ...)
 * @var App\Enum\SystemRole[] $systemRoles (Lista enum)
 */
?>
<div class="list-group-item py-3" id="role-row-<?= $role['discord_role_id'] ?>">
    <form hx-post="/admin/roles/update" 
          hx-target="#role-row-<?= $role['discord_role_id'] ?>" 
          hx-swap="outerHTML" 
          class="row align-items-center g-2">
          
        <input type="hidden" name="role_id" value="<?= htmlspecialchars($role['discord_role_id']) ?>">
        
        <!-- Role Name -->
        <div class="col-12 col-md-4">
            <span class="d-block fw-bold"><?= htmlspecialchars($role['discord_role_name'] ?? 'Unknown') ?></span>
            <small class="text-muted"><?= htmlspecialchars($role['discord_role_id']) ?></small>
        </div>

        <!-- Config Selector -->
        <div class="col-12 col-md-6 position-relative">
            <!-- Spinner HTMX Indicator -->
            <div id="spinner-<?= $role['discord_role_id'] ?>" class="htmx-indicator position-absolute end-0 top-50 translate-middle-y me-4">
                <div class="spinner-grow spinner-grow-sm text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
            </div>
            
            <select name="sys_role" class="form-select" 
                    hx-trigger="change" 
                    hx-post="/admin/roles/update" 
                    hx-target="#role-row-<?= $role['discord_role_id'] ?>" 
                    hx-swap="outerHTML" 
                    hx-include="closest form"
                    hx-indicator="#spinner-<?= $role['discord_role_id'] ?>">
                <option value=""><?= trans('roles.no_special_access') ?></option>
                <?php foreach ($systemRoles as $sysRole): ?>
                    <option value="<?= $sysRole->value ?>" <?= ($role['system_role'] === $sysRole->value) ? 'selected' : '' ?>>
                        <?= $sysRole->label() ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Status Indicator -->
        <div class="col-12 col-md-2 text-end">
            <?php if (!empty($role['system_role'])): ?>
                <span class="badge bg-success"><?= trans('roles.active') ?></span>
            <?php else: ?>
                <span class="badge bg-secondary"><?= trans('roles.none') ?></span>
            <?php endif; ?>
        </div>
    </form>
</div>
