<?php
/**
 * @var array $eligibleUsers
 */
?>
<div class="container-fluid p-0">
    <div class="row g-4 justify-content-center">
        <div class="col-md-6">
            <div class="card shadow-sm border-0 border-success">
                <div class="card-header bg-success text-white" id="card_header_ui">
                    <h5 class="mb-0"><i class="bi bi-cash-stack me-2"></i>Manage Funds</h5>
                </div>
                <div class="card-body">
                    <form method="post" action="/bank/admin/manage-funds/submit">
                        <?= csrf_field() ?>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Transaction Type</label>
                                <input type="text" class="form-control" value="ADJUSTMENT" disabled>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Action</label>
                                <select name="sign" class="form-select" id="action_sign" onchange="updateSignUI()">
                                    <option value="+">Add Funds (+)</option>
                                    <option value="-">Remove Funds (-)</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Target User</label>
                            <select name="target_user_id" class="form-select" id="target_user" required onchange="updateRoles()">
                                <option value="" disabled selected>Select User...</option>
                                <?php foreach ($eligibleUsers as $eu): ?>
                                    <option value="<?= $eu['id'] ?>" data-roles='<?= json_encode($eu['roles']) ?>'>
                                        <?= htmlspecialchars($eu['username']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Target Role (Account)</label>
                            <select name="target_role" class="form-select" id="target_role" required disabled>
                                <option value="">Select User First...</option>
                            </select>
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
                        <div class="d-grid">
                            <button type="submit" class="btn btn-success fw-bold" id="submit_btn">Confirm Adjustment</button>
                        </div>
                    </form>
                    
                    <script>
                    function updateSignUI() {
                        const sign = document.getElementById('action_sign').value;
                        const signDisplay = document.getElementById('sign_display');
                        const header = document.getElementById('card_header_ui');
                        const card = header.parentElement;
                        const btn = document.getElementById('submit_btn');
                        
                        if (sign === '+') {
                            signDisplay.textContent = '+';
                            signDisplay.className = 'input-group-text text-success fw-bold';
                            
                            header.className = 'card-header bg-success text-white';
                            card.className = 'card shadow-sm border-0 border-success';
                            
                            btn.className = 'btn btn-success fw-bold';
                            btn.textContent = 'Add Funds';
                        } else {
                            signDisplay.textContent = '-';
                            signDisplay.className = 'input-group-text text-danger fw-bold';
                            
                            header.className = 'card-header bg-danger text-white';
                            card.className = 'card shadow-sm border-0 border-danger';
                            
                            btn.className = 'btn btn-danger fw-bold';
                            btn.textContent = 'Remove Funds';
                        }
                    }
                    
                    function updateRoles() {
                        const selectUser = document.getElementById('target_user');
                        const selectRole = document.getElementById('target_role');
                        const selectedOption = selectUser.options[selectUser.selectedIndex];
                        
                        if (!selectedOption.value) {
                            selectRole.innerHTML = '<option value="">Select User First...</option>';
                            selectRole.disabled = true;
                            return;
                        }
                        
                        const roles = JSON.parse(selectedOption.getAttribute('data-roles'));
                        selectRole.innerHTML = '';
                        
                        if (roles.length > 0) {
                            roles.forEach(role => {
                                const opt = document.createElement('option');
                                opt.value = role;
                                opt.textContent = role.charAt(0).toUpperCase() + role.slice(1);
                                selectRole.appendChild(opt);
                            });
                            selectRole.disabled = false;
                        } else {
                            selectRole.innerHTML = '<option value="">No eligible roles</option>';
                            selectRole.disabled = true;
                        }
                    }
                    </script>
                </div>
            </div>
        </div>
    </div>
</div>
