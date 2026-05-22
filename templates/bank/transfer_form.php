<?php
/**
 * @var string $backUrl
 * @var string $pageTitle
 * @var string $cardTheme
 * @var float $taxPercentage
 * @var array $transferOptions
 * @var array $userLists
 * @var bool $hasConvertButton
 */
?>
<div class="container-fluid p-0">
    <div class="row g-4 justify-content-center">
        <div class="col-md-6">
            <div class="card mb-4 shadow-sm border-0 border-<?= htmlspecialchars($cardTheme) ?>">
                <div class="card-header bg-<?= htmlspecialchars($cardTheme) ?> text-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="bi bi-arrow-left-right me-2"></i>Transfer Form</h5>
                    <?php if (!empty($backUrl)): ?>
                        <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-sm btn-light">Back</a>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <form method="post" action="/bank/transfer">
                        <?= csrf_field() ?>
                        <input type="hidden" name="backUrl" value="<?= htmlspecialchars($backUrl ?? '/bank') ?>">
                        <div class="mb-3">
                            <label class="form-label">Transfer Type</label>
                            <select name="transfer_type" class="form-select" id="transfer_type_select" onchange="updateTargetUsers()">
                                <option value="" disabled selected>Select Type...</option>
                                <?php foreach($transferOptions as $val => $label): ?>
                                    <option value="<?= htmlspecialchars($val) ?>"><?= htmlspecialchars($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Target User</label>
                            <select name="target_user_id" class="form-select" id="target_user_select" required disabled>
                                <option value="">Select transfer type first...</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Amount (aUEC) <small class="text-muted" id="tax_hint">- Tax: <?= number_format($taxPercentage ?? 0, 1) ?>%</small></label>
                            <div class="input-group">
                                <?php if ($hasConvertButton): ?>
                                    <input type="text"  inputmode="numeric" autocomplete="off" required class="form-control format-number" id="visible_amount" name="amount_visible" data-target="#hidden_amount" min="1">
                                    <button type="button" class="btn btn-warning fw-bold" id="btn_convert">Convert</button>
                                <?php else: ?>
                                    <input type="text" inputmode="numeric" autocomplete="off" required class="form-control format-number" name="amount_visible" data-target="#hidden_amount" min="1">
                                <?php endif; ?>
                                <span class="input-group-text">aUEC</span>
                            </div>
                            <input type="hidden" name="amount" id="hidden_amount">
                            <?php if ($hasConvertButton): ?>
                                <input type="hidden" name="action_type" value="convert">
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Notes (Optional)</label>
                            <input type="text" class="form-control" name="notes" placeholder="e.g. Trade profit">
                        </div>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-<?= htmlspecialchars($cardTheme) ?> <?= $cardTheme === 'info' ? 'text-white' : '' ?> fw-bold" id="btn_transfer" <?= $hasConvertButton ? 'disabled' : '' ?>>Transfer</button>
                        </div>
                    </form>
                    
                    <script>
                    const taxPercentage = <?= json_encode((float)($taxPercentage ?? 0)) ?>;
                    const hasConvertButton = <?= current($hasConvertButton ? [1] : [0]) ? 'true' : 'false' ?>;
                    
                    <?php if ($hasConvertButton): ?>
                    document.getElementById('btn_convert')?.addEventListener('click', function() {
                        const visibleAmountInput = document.getElementById('visible_amount');
                        const hiddenAmountInput = document.getElementById('hidden_amount');
                        const transferBtn = document.getElementById('btn_transfer');
                        
                        const rawValue = visibleAmountInput.value.replace(/[^0-9]/g, '');
                        const gross = parseInt(rawValue, 10);
                        if (isNaN(gross) || gross <= 0) {
                            alert('Please enter a valid amount.');
                            return;
                        }
                        
                        const taxAmount = Math.round(gross * (taxPercentage / 100));
                        const net = gross - taxAmount;
                        
                        hiddenAmountInput.value = gross;
                        visibleAmountInput.value = String(net).replace(/\B(?=(\d{3})+(?!\d))/g, ".");
                        visibleAmountInput.readOnly = true;
                        this.disabled = true;
                        transferBtn.disabled = false;
                    });
                    <?php endif; ?>

                    const userLists = <?= json_encode($userLists ?? []) ?>;

                    function updateTargetUsers() {
                        const typeSelect = document.getElementById('transfer_type_select').value;
                        const targetSelect = document.getElementById('target_user_select');
                        
                        targetSelect.innerHTML = '<option value="">Select target user...</option>';
                        targetSelect.disabled = false;
                        
                        let list = userLists[typeSelect] || [];
                        
                        if (list.length === 0) {
                            targetSelect.innerHTML = '<option value="">No eligible users found</option>';
                            targetSelect.disabled = true;
                            return;
                        }
                        
                        list.forEach(user => {
                            const option = document.createElement('option');
                            option.value = user.id;
                            option.textContent = user.username;
                            targetSelect.appendChild(option);
                        });
                    }
                    </script>
                </div>
            </div>
        </div>
    </div>
</div>
