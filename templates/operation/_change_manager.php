<?php
/**
 * @var \App\Model\Operation $operation
 * @var array $permissions
 * @var string $currentUri
 * @var bool $canChangeManager
 */

use App\Enum\SystemRole;
use App\Service\RoleService;

$canChangeManager = $canChangeManager ?? false;
$currentUri = $currentUri ?? $_SERVER['REQUEST_URI'] ?? '';

// Fetch users for the dropdown
$userService = new \App\Service\UserService();
$allUsers = $userService->findAll();

// Pre-compute each user's system roles (Banker/Captain) for JS filtering
$roleService = new RoleService();
$userRoleMap = []; // userId => ['banker' => bool, 'captain' => bool]
foreach ($allUsers as $u) {
    $rolesArray = $u->getRolesArray();
    $userRoleMap[$u->id] = [
        'banker'  => $roleService->hasSystemRole($rolesArray, SystemRole::BANKER),
        'captain' => $roleService->hasSystemRole($rolesArray, SystemRole::CAPTAIN),
    ];
}
?>
<?php if ($canChangeManager): ?>
<!-- Change Manager Button -->
<div class="mb-3">
    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#changeManagerModal">
        <i class="bi bi-person-gear me-1"></i> <?= trans('operations.change_manager') ?>
    </button>
</div>

<!-- Change Manager Modal -->
<div class="modal fade" id="changeManagerModal" tabindex="-1" aria-labelledby="changeManagerModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="changeManagerModalLabel">
                    <i class="bi bi-person-gear me-1"></i> <?= trans('operations.change_manager_title') ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= trans('common.close') ?>"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info">
                    <small><?= trans('operations.change_manager_desc') ?></small>
                </div>

                <form method="post" action="/operation/manage" id="changeManagerForm">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                    <input type="hidden" name="action" value="change_manager">
                    <input type="hidden" name="operation_id" value="<?= (int)$operation->id ?>">
                    <input type="hidden" name="return_path" value="<?= htmlspecialchars($currentUri) ?>">

                    <div class="mb-3">
                        <label class="form-label"><?= trans('operations.change_manager_select_user') ?></label>
                        <select class="form-select" name="new_manager_user_id" id="changeManagerUserSelect">
                            <option value="">-- <?= trans('operations.change_manager_select_user') ?> --</option>
                            <?php foreach ($allUsers as $u): ?>
                                <option value="<?= (int)$u->id ?>"
                                    data-banker="<?= $userRoleMap[$u->id]['banker'] ? '1' : '0' ?>"
                                    data-captain="<?= $userRoleMap[$u->id]['captain'] ? '1' : '0' ?>">
                                    <?= htmlspecialchars($u->username ?? ('#' . $u->id)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><?= trans('operations.change_manager_select_role') ?></label>
                        <select class="form-select" name="new_manager_role" id="changeManagerRoleSelect">
                            <option value="">-- <?= trans('operations.change_manager_select_role') ?> --</option>
                            <option value="unit_role"><?= trans('operations.change_manager_role_personal') ?></option>
                            <option value="banker" id="roleOptionBanker"><?= SystemRole::BANKER->label() ?></option>
                            <option value="captain" id="roleOptionCaptain"><?= SystemRole::CAPTAIN->label() ?></option>
                        </select>
                    </div>

                    <div class="alert alert-warning d-none" id="changeManagerWarning"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <button type="submit" form="changeManagerForm" class="btn btn-primary" id="btnChangeManager">
                    <span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true" style="display:none;" id="changeManagerSpinner"></span>
                    <span id="changeManagerBtnText"><?= trans('operations.change_manager_confirm') ?></span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const userSelect = document.getElementById('changeManagerUserSelect');
    const roleSelect = document.getElementById('changeManagerRoleSelect');
    const warning = document.getElementById('changeManagerWarning');
    const form = document.getElementById('changeManagerForm');
    const btn = document.getElementById('btnChangeManager');
    const spinner = document.getElementById('changeManagerSpinner');
    const btnText = document.getElementById('changeManagerBtnText');

    if (form) {
        // Filter role dropdown based on selected user's actual system roles
        function filterRoleOptions() {
            const selectedOption = userSelect.options[userSelect.selectedIndex];
            if (!selectedOption || !selectedOption.value) {
                // No user selected: disable Banker and Captain, keep Personal
                document.getElementById('roleOptionBanker').disabled = true;
                document.getElementById('roleOptionCaptain').disabled = true;
                return;
            }
            const hasBanker = selectedOption.getAttribute('data-banker') === '1';
            const hasCaptain = selectedOption.getAttribute('data-captain') === '1';

            const bankerOption = document.getElementById('roleOptionBanker');
            const captainOption = document.getElementById('roleOptionCaptain');

            bankerOption.disabled = !hasBanker;
            captainOption.disabled = !hasCaptain;

            // If currently selected role is now disabled, reset selection
            if (roleSelect.value === 'banker' && !hasBanker) {
                roleSelect.value = '';
            }
            if (roleSelect.value === 'captain' && !hasCaptain) {
                roleSelect.value = '';
            }
        }

        userSelect.addEventListener('change', filterRoleOptions);
        // Trigger on page load (in case there's a default selection)
        filterRoleOptions();

        form.addEventListener('submit', function(e) {
            const userId = userSelect.value;
            const roleId = roleSelect.value;

            let valid = true;
            let msg = '';

            if (!userId) {
                valid = false;
                msg = '<?= trans('operations.change_manager_select_user') ?>';
            } else if (!roleId) {
                valid = false;
                msg = '<?= trans('operations.change_manager_select_role') ?>';
            }

            if (!valid) {
                e.preventDefault();
                warning.textContent = msg;
                warning.classList.remove('d-none');
                return;
            }

            // Show spinner
            spinner.style.display = 'inline-block';
            btnText.textContent = '<?= trans('operations.change_manager_saving') ?>';
            btn.disabled = true;
        });
    }
});
</script>
<?php endif; ?>