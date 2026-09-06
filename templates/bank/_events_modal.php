<?php
/**
 * Events movement modal partial (HTMX-fetched into #modal-container).
 *
 * @var string $returnPath
 * @var array $pendingEventOperations
 * @var array $unassignedEvents
 * @var string|null $error
 */

$returnPath             = $returnPath ?? '';
$error                  = $error ?? null;
$pendingEventOperations = $pendingEventOperations ?? [];
$unassignedEvents       = $unassignedEvents ?? [];
$existingCount          = count($pendingEventOperations);
$defaultSelection       = '';

if ($existingCount === 1) {
    $defaultSelection = (string)($pendingEventOperations[0]['id'] ?? '');
} elseif ($existingCount === 0) {
    $defaultSelection = 'new';
}
?>
<div class="modal fade" id="eventsModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow" id="card_event_ui">
            <div class="modal-header bg-success text-white" id="card_header_event">
                <h5 class="modal-title"><i class="bi bi-calendar-event me-2"></i><?= trans('bank.events_card') ?></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form hx-post="/bank/events/submit" hx-target="#modal-container" id="bank-events-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES) ?>">
                    <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath, ENT_QUOTES) ?>">
                    <?php if (!empty($error)): ?>
                        <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label"><?= trans('bank.select_pending_event_op') ?></label>
                        <select name="operation_selection" id="operation_selection" class="form-select" required>
                            <?php if ($existingCount > 1): ?>
                                <option value="" <?= $defaultSelection === '' ? 'selected' : '' ?>><?= trans('bank.select_operation') ?></option>
                            <?php endif; ?>

                            <?php foreach ($pendingEventOperations as $op): ?>
                                <?php
                                $opId = (int)($op['id'] ?? 0);
                                $opDate = !empty($op['created_at']) ? date('Y-m-d H:i', strtotime((string)$op['created_at'])) : 'n/a';
                                $opBy = (string)($op['created_by_username'] ?? 'unknown');
                                $opTxCount = (int)($op['tx_count'] ?? 0);
                                $opEventName = !empty($op['event_name']) ? ' | Event: ' . $op['event_name'] : '';
                                ?>
                                <option value="<?= $opId ?>" <?= $defaultSelection === (string)$opId ? 'selected' : '' ?>>
                                    #<?= $opId ?> - <?= htmlspecialchars($opDate) ?> - Crt: <?= htmlspecialchars($opBy) ?> (<?= $opTxCount ?> tx)<?= htmlspecialchars($opEventName) ?>
                                </option>
                            <?php endforeach; ?>

                            <option value="new" <?= $defaultSelection === 'new' ? 'selected' : '' ?>><?= trans('bank.create_new_event_op') ?></option>
                        </select>
                        <div class="form-text"><?= trans('bank.event_op_hint') ?></div>
                    </div>

                    <div class="mb-3" id="event_assignment_group" style="display:none;">
                        <label class="form-label"><?= trans('bank.assign_to_event') ?></label>
                        <select name="event_id" class="form-select">
                            <option value=""><?= trans('bank.no_specific_event') ?></option>
                            <?php foreach ($unassignedEvents as $ev): ?>
                                <option value="<?= htmlspecialchars($ev['id']) ?>">
                                    <?= htmlspecialchars($ev['name']) ?> [<?= htmlspecialchars($ev['category_name']) ?>] (<?= date('Y-m-d', strtotime($ev['start_time'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text"><?= trans('bank.event_assign_hint') ?></div>
                    </div>

                    <div id="movement_form_fields" style="display:none;">
                        <div class="mb-3">
                            <label class="form-label d-block"><?= trans('bank.movement_type') ?></label>
                            <div class="btn-group w-100" role="group" aria-label="Movement type">
                                <input type="radio" class="btn-check" name="movement_type" id="movement_profit" value="profit" checked>
                                <label class="btn btn-outline-success" for="movement_profit"><?= trans('bank.profit') ?></label>

                                <input type="radio" class="btn-check" name="movement_type" id="movement_outgo" value="outgo">
                                <label class="btn btn-outline-danger" for="movement_outgo"><?= trans('bank.expense') ?></label>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= trans('bank.amount_auec') ?></label>
                            <div class="input-group">
                                <span class="input-group-text text-success fw-bold" id="sign_display">+</span>
                                <input type="text" inputmode="numeric" autocomplete="off" required class="form-control format-number" name="amount_visible" data-target="#amount_hidden" min="1">
                                <input type="hidden" name="amount" id="amount_hidden">
                                <span class="input-group-text">aUEC</span>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= trans('bank.notes_optional') ?></label>
                            <input type="text" class="form-control" name="notes" placeholder="<?= htmlspecialchars(trans('bank.event_notes_placeholder'), ENT_QUOTES) ?>">
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('common.cancel') ?></button>
                <button type="submit" form="bank-events-form" class="btn btn-success fw-bold" id="submit_btn_event">
                    <span class="spinner-grow spinner-grow-sm d-none" role="status" aria-hidden="true"></span>
                    <?= trans('bank.submit_profit') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const selection = document.getElementById('operation_selection');
    const fields = document.getElementById('movement_form_fields');
    const eventGroup = document.getElementById('event_assignment_group');

    if (!selection || !fields) {
        return;
    }

    const updateVisibility = () => {
        fields.style.display = selection.value ? '' : 'none';
        if (eventGroup) {
            eventGroup.style.display = selection.value === 'new' ? '' : 'none';
        }
    };

    selection.addEventListener('change', updateVisibility);
    updateVisibility();

    // Dynamic color UI based on movement type
    const profitRadio = document.getElementById('movement_profit');
    const outgoRadio = document.getElementById('movement_outgo');
    const signDisplay = document.getElementById('sign_display');
    const cardHeader = document.getElementById('card_header_event');
    const card = document.getElementById('card_event_ui');
    const submitBtn = document.getElementById('submit_btn_event');

    function updateMovementUI() {
        if (profitRadio.checked) {
            signDisplay.textContent = '+';
            signDisplay.className = 'input-group-text text-success fw-bold';
            cardHeader.className = 'modal-header bg-success text-white';
            card.className = 'modal-content border-0 shadow';
            submitBtn.className = 'btn btn-success fw-bold';
            submitBtn.innerHTML = '<span class="spinner-grow spinner-grow-sm d-none" role="status" aria-hidden="true"></span> <?= addslashes(trans('bank.submit_profit')) ?>';
        } else if (outgoRadio.checked) {
            signDisplay.textContent = '-';
            signDisplay.className = 'input-group-text text-danger fw-bold';
            cardHeader.className = 'modal-header bg-danger text-white';
            card.className = 'modal-content border-0 shadow';
            submitBtn.className = 'btn btn-danger fw-bold';
            submitBtn.innerHTML = '<span class="spinner-grow spinner-grow-sm d-none" role="status" aria-hidden="true"></span> <?= addslashes(trans('bank.submit_expense')) ?>';
        }
    }

    profitRadio.addEventListener('change', updateMovementUI);
    outgoRadio.addEventListener('change', updateMovementUI);
    updateMovementUI();
})();
</script>