<?php
/**
 * @var App\Model\User|null $user
 * @var array $pendingEventOperations
 * @var array $unassignedEvents
 */

$pendingEventOperations = $pendingEventOperations ?? [];
$unassignedEvents = $unassignedEvents ?? [];
$existingCount = count($pendingEventOperations);
$defaultSelection = '';

if ($existingCount === 1) {
    $defaultSelection = (string)($pendingEventOperations[0]['id'] ?? '');
} elseif ($existingCount === 0) {
    $defaultSelection = 'new';
}
?>
<div class="container-fluid p-0">
    <div class="row g-4 justify-content-center">
        <div class="col-md-6">
            <div class="card shadow-sm border-0 border-success" id="card_event_ui">
                <div class="card-header bg-success text-white" id="card_header_event">
                    <h5 class="mb-0"><i class="bi bi-calendar-event me-2"></i>Register Event Movement</h5>
                </div>
                <div class="card-body">
                    <form method="post" action="/bank/events/submit">
                        <?= csrf_field() ?>

                        <div class="mb-3">
                            <label class="form-label">Select Pending Event Operation</label>
                            <select name="operation_selection" id="operation_selection" class="form-select" required>
                                <?php if ($existingCount > 1): ?>
                                    <option value="" <?= $defaultSelection === '' ? 'selected' : '' ?>>Select an operation</option>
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

                                <option value="new" <?= $defaultSelection === 'new' ? 'selected' : '' ?>>Create new EVENT operation</option>
                            </select>
                            <div class="form-text">If you choose an existing operation, this movement will be added to it.</div>
                        </div>

                        <div class="mb-3" id="event_assignment_group" style="display:none;">
                            <label class="form-label">Assign to Event (Optional)</label>
                            <select name="event_id" class="form-select">
                                <option value="">No specific event (Sell Group)</option>
                                <?php foreach ($unassignedEvents as $ev): ?>
                                    <option value="<?= htmlspecialchars($ev['id']) ?>">
                                        <?= htmlspecialchars($ev['name']) ?> [<?= htmlspecialchars($ev['category_name']) ?>] (<?= date('Y-m-d', strtotime($ev['start_time'])) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">If you assign an event, the funds will be distributed only to its participants.</div>
                        </div>

                        <div id="movement_form_fields" style="display:none;">

                            <div class="mb-3">
                                <label class="form-label d-block">Movement Type</label>
                                <div class="btn-group w-100" role="group" aria-label="Movement type">
                                    <input type="radio" class="btn-check" name="movement_type" id="movement_profit" value="profit" checked>
                                    <label class="btn btn-outline-success" for="movement_profit">Profit</label>

                                    <input type="radio" class="btn-check" name="movement_type" id="movement_outgo" value="outgo">
                                    <label class="btn btn-outline-danger" for="movement_outgo">Expense</label>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Amount (aUEC)</label>
                                <div class="input-group">
                                    <span class="input-group-text text-success fw-bold" id="sign_display">+</span>
                                    <input type="text" inputmode="numeric" autocomplete="off" required class="form-control format-number" name="amount_visible" data-target="#amount_hidden" min="1">
                                    <input type="hidden" name="amount" id="amount_hidden">
                                    <span class="input-group-text">aUEC</span>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Notes (Optional)</label>
                                <input type="text" class="form-control" name="notes" placeholder="e.g. Event logistics cost / Event reward">
                            </div>

                            <div class="d-grid">
                                <button type="submit" class="btn btn-success fw-bold" id="submit_btn_event">Submit Profit</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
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
            cardHeader.className = 'card-header bg-success text-white';
            card.className = 'card shadow-sm border-0 border-success';
            submitBtn.className = 'btn btn-success fw-bold';
            submitBtn.textContent = 'Submit Profit';
        } else if (outgoRadio.checked) {
            signDisplay.textContent = '-';
            signDisplay.className = 'input-group-text text-danger fw-bold';
            cardHeader.className = 'card-header bg-danger text-white';
            card.className = 'card shadow-sm border-0 border-danger';
            submitBtn.className = 'btn btn-danger fw-bold';
            submitBtn.textContent = 'Submit Expense';
        }
    }

    profitRadio.addEventListener('change', updateMovementUI);
    outgoRadio.addEventListener('change', updateMovementUI);
    updateMovementUI();
});
</script>
