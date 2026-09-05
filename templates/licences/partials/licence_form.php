<?php
/**
 * Licence create/edit modal (ADMIN only).
 *
 * Variables:
 * @var array<int, array<string, mixed>> $availableVehicles non-concept vehicles (id, name)
 * @var array<int, string> $careers distinct careers (auto filter)
 * @var array<int, string> $roles   distinct roles (auto filter)
 * @var array<int, string> $sizeClasses size_class int => label key suffix (LicenceService::SIZE_CLASSES)
 */
?>
<div class="modal fade" id="licenceFormModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="licence-form-title"><?= trans('licences.new_licence') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="licence-form" method="post" action="/licences/create">
                <?php require __DIR__ . '/../../partials/form_csrf.php'; ?>
                <div class="modal-body">
                    <input type="hidden" name="licence_id" id="licence-id" value="">

                    <div class="row g-3">
                        <div class="col-md-3">
                            <label for="licence-code" class="form-label"><?= trans('licences.code') ?></label>
                            <input type="text" class="form-control" id="licence-code" name="code"
                                   maxlength="8" placeholder="A1" required>
                            <small class="text-muted"><?= trans('licences.code_help') ?></small>
                        </div>
                        <div class="col-md-9">
                            <label for="licence-name" class="form-label"><?= trans('licences.name') ?></label>
                            <input type="text" class="form-control" id="licence-name" name="name"
                                   maxlength="100" required>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label for="licence-description" class="form-label"><?= trans('licences.description') ?></label>
                        <textarea class="form-control" id="licence-description" name="description" rows="2" maxlength="2000"></textarea>
                    </div>

                    <div class="mt-3">
                        <label for="licence-icon" class="form-label"><?= trans('licences.icon') ?></label>
                        <div class="d-flex align-items-center gap-2">
                            <select class="form-select" id="licence-icon" name="icon" style="max-width: 280px;">
                                <?php
                                $icons = [
                                    'bi-card-checklist' => null,
                                    'bi-rocket-takeoff' => null,
                                    'bi-airplane' => null,
                                    'bi-airplane-engines' => null,
                                    'bi-truck' => null,
                                    'bi-truck-front' => null,
                                    'bi-car-front' => null,
                                    'bi-speedometer2' => null,
                                    'bi-joystick' => null,
                                    'bi-gear' => null,
                                    'bi-shield-check' => null,
                                    'bi-patch-check' => null,
                                    'bi-award' => null,
                                    'bi-star' => null,
                                    'bi-lightning-charge' => null,
                                    'bi-box-seam' => null,
                                    'bi-life-preserver' => null,
                                    'bi-compass' => null,
                                    'bi-geo-alt' => null,
                                    'bi-key' => null,
                                    'bi-tools' => null,
                                    'bi-fuel-pump' => null,
                                    'bi-broadcast' => null,
                                    'bi-cpu' => null,
                                ];
                                foreach (array_keys($icons) as $iconClass):
                                ?>
                                    <option value="<?= $iconClass ?>"><?= $iconClass ?></option>
                                <?php endforeach; ?>
                            </select>
                            <i id="licence-icon-preview" class="bi bi-card-checklist fs-3"></i>
                        </div>
                        <small class="text-muted"><?= trans('licences.icon_help') ?></small>
                    </div>

                    <hr class="my-4">

                    <!-- Assignment type: manual list OR auto filters -->
                    <div class="mb-3">
                        <label class="form-label fw-bold"><?= trans('licences.type') ?></label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="assignment_type" id="type-manual"
                                   value="manual" checked>
                            <label class="form-check-label" for="type-manual"><?= trans('licences.type_manual') ?></label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="assignment_type" id="type-auto"
                                   value="auto">
                            <label class="form-check-label" for="type-auto"><?= trans('licences.type_auto') ?></label>
                        </div>
                        <small class="text-muted"><?= trans('licences.type_help') ?></small>
                    </div>

                    <!-- MANUAL: vehicle list (pattern: loadouts_fps_form weapons) -->
                    <div id="licence-mode-manual">
                        <label class="form-label fw-bold"><?= trans('licences.vehicles') ?></label>
                        <div id="vehiclesContainer" class="mb-2"></div>

                        <div class="position-relative autocomplete-wrap">
                            <input type="text"
                                   class="form-control autocomplete-input"
                                   id="vehicle-input"
                                   placeholder="<?= trans('licences.search_vehicle') ?>"
                                   autocomplete="off"
                                   data-dropdown="#dd-licence-vehicles"
                                   data-hidden="#vehicle-input-hidden">
                            <input type="hidden" id="vehicle-input-hidden" value="">
                            <div class="dropdown-menu autocomplete-dropdown w-100"
                                 id="dd-licence-vehicles"
                                 style="max-height: 220px; overflow-y: auto;">
                                <?php foreach ($availableVehicles as $v): ?>
                                    <a href="#" class="dropdown-item autocomplete-option py-1"
                                       data-id="<?= (int)$v['id'] ?>"
                                       data-name="<?= htmlspecialchars($v['name']) ?>">
                                        <?= htmlspecialchars($v['name']) ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <button type="button" class="btn btn-secondary mt-2" onclick="addVehicle()">
                            <i class="bi bi-plus-lg me-1"></i><?= trans('licences.add_vehicle') ?>
                        </button>
                        <small class="text-muted d-block mt-1"><?= trans('licences.manual_help') ?></small>
                    </div>

                    <!-- AUTO: career/role/size filters -->
                    <div id="licence-mode-auto" style="display: none;">
                        <div class="alert alert-warning small py-2">
                            <i class="bi bi-info-circle me-1"></i><?= trans('licences.auto_help') ?>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-4">
                                <span class="fw-bold small text-uppercase text-muted"><?= trans('licences.careers') ?></span>
                                <div class="mt-1" style="max-height: 180px; overflow-y: auto;">
                                    <?php foreach ($careers as $career): ?>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="career_filter[]"
                                                   value="<?= htmlspecialchars($career) ?>"
                                                   id="f-career-<?= md5($career) ?>">
                                            <label class="form-check-label small" for="f-career-<?= md5($career) ?>">
                                                <?= htmlspecialchars($career) ?>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <span class="fw-bold small text-uppercase text-muted"><?= trans('licences.roles') ?></span>
                                <div class="mt-1" style="max-height: 180px; overflow-y: auto;">
                                    <?php foreach ($roles as $role): ?>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="role_filter[]"
                                                   value="<?= htmlspecialchars($role) ?>"
                                                   id="f-role-<?= md5($role) ?>">
                                            <label class="form-check-label small" for="f-role-<?= md5($role) ?>">
                                                <?= htmlspecialchars($role) ?>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <span class="fw-bold small text-uppercase text-muted"><?= trans('licences.sizes') ?></span>
                                <div class="mt-1">
                                    <?php foreach ($sizeClasses as $sizeInt => $sizeKey): ?>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="size_filter[]"
                                                   value="<?= (int)$sizeInt ?>"
                                                   id="f-size-<?= (int)$sizeInt ?>">
                                            <label class="form-check-label small" for="f-size-<?= (int)$sizeInt ?>">
                                                <?= trans('licences.size_' . $sizeKey) ?>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <div id="auto-preview"
                             hx-get="/licences/preview"
                             hx-trigger="refresh-preview from:body"
                             hx-include="closest form">
                            <div class="alert alert-secondary small py-2 mt-3">
                                <div class="spinner-grow spinner-grow-sm me-1" role="status"></div>
                                <?= trans('licences.preview_help') ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('app.cancel') ?></button>
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-save me-1"></i><?= trans('app.save') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>