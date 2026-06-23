<div class="row">
    <div class="col-12">
        <div class="card shadow-sm admin-card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-bank"></i> <?= trans('admin_settings.bank_title') ?></h5>
                <a href="/admin" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> <?= trans('action.back') ?? 'Back' ?>
                </a>
            </div>
            <div class="card-body">
                <form action="/admin/bank/update" method="POST">
    <?= csrf_field() ?>
                    <div class="mb-4">
                        <label for="credit_value_visible" class="form-label fw-bold"><?= trans('admin_settings.bank_credit_value') ?></label>
                        <input type="text" inputmode="numeric" class="form-control format-number" id="credit_value_visible" name="credit_value_visible" data-target="#credit_value" placeholder="<?= number_format((int)($credit_value ?? 1000), 0, '', '.') ?>" value="<?= number_format((int)($credit_value ?? 1000), 0, '', '.') ?>" required>
                        <input type="hidden" name="credit_value" id="credit_value" value="<?= (int)($credit_value ?? 1000) ?>">
                        <div class="form-text">
                            <?= trans('admin_settings.bank_credit_value_help') ?>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="tax_percentage" class="form-label fw-bold"><?= trans('admin_settings.bank_tax_percentage') ?></label>
                        <input type="number" step="0.01" class="form-control" id="tax_percentage" name="tax_percentage" value="<?= htmlspecialchars($tax_percentage ?? '0') ?>" required min="0" max="100">
                        <div class="form-text">
                            <?= trans('admin_settings.bank_tax_percentage_help') ?>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="transfer_tax_percentage" class="form-label fw-bold"><?= trans('admin_settings.bank_transfer_tax_percentage') ?></label>
                        <input type="number" step="0.01" class="form-control" id="transfer_tax_percentage" name="transfer_tax_percentage" value="<?= htmlspecialchars($transfer_tax_percentage ?? '0.5') ?>" required min="0" max="100">
                        <div class="form-text">
                            <?= trans('admin_settings.bank_transfer_tax_percentage_help') ?>
                        </div>
                    </div>

                    <div class="mb-4 form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="calculation_mode" name="calculation_mode" value="1" <?= (isset($calculation_mode) && $calculation_mode == '1') ? 'checked' : '' ?>>
                        <label class="form-check-label fw-bold" for="calculation_mode">
                            <?= trans('admin_settings.bank_calculation_mode') ?>
                        </label>
                        <div class="form-text">
                            <?= trans('admin_settings.bank_calculation_mode_help') ?>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="credit_divisor" class="form-label fw-bold"><?= trans('admin_settings.bank_credit_divisor') ?></label>
                        <input type="number" step="0.01" class="form-control" id="credit_divisor" name="credit_divisor" value="<?= htmlspecialchars($credit_divisor ?? '0') ?>" min="0" required>
                        <div class="form-text">
                            <?= trans('admin_settings.bank_credit_divisor_help') ?>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-bold"><?= trans('admin_settings.salary_eligible_roles') ?></label>
                        <div class="form-text mb-2">
                            <?= trans('admin_settings.salary_eligible_roles_help') ?>
                        </div>
                        <?php foreach ($availableRoles as $role): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="salary_roles[]"
                                   value="<?= htmlspecialchars($role['system_role'] ?? '') ?>"
                                   id="salary_role_<?= htmlspecialchars($role['system_role'] ?? '') ?>"
                                   <?= in_array($role['system_role'] ?? '', $salaryRoles) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="salary_role_<?= htmlspecialchars($role['system_role'] ?? '') ?>">
                                <?= htmlspecialchars($role['discord_role_name'] ?? ($role['system_role'] ?? 'Unknown')) ?>
                                <small class="text-muted">(<?= htmlspecialchars($role['system_role'] ?? '') ?>)</small>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <button type="submit" class="btn btn-primary d-flex align-items-center gap-2">
                        <span><i class="bi bi-save"></i> <?= trans('admin_settings.bank_save') ?></span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
