<div class="container">
    <div class="card">
        <div class="card-header">
            <h5>⚙️ <?= trans('roles.title') ?></h5><p class="text-muted"><?= trans('roles.description') ?></p>
        </div>
        <div class="card-body p-0">
            <div class="list-group list-group-flush">
                <?php if (!empty($roles)): ?>
                    <?php foreach ($roles as $role): ?>
                        <?php $this->renderPartial('admin/partials/role_row', ['role' => $role, 'systemRoles' => $systemRoles, 'licenceAssignerRoleIds' => $licenceAssignerRoleIds ?? []]); ?>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="p-4 text-center text-muted">
                        <?= trans('roles.empty') ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>


