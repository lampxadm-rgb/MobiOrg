<?php
/**
 * @var array $user
 */
use App\Enum\TransactionType;
?>
<div class="container-fluid p-0">
    <div class="row g-4 justify-content-center">
        <div class="col-md-6">
            <div class="card shadow-sm border-0 border-primary">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="bi bi-plus-circle me-2"></i>Donate to <?= htmlspecialchars(config("app.name")) ?></h5>
                </div>
                <div class="card-body">
                    <form method="post" action="/bank/donate/submit">
                        <?= csrf_field() ?>
                        <input type="hidden" name="type" value="<?= TransactionType::DONATION->value ?>">
                        <div class="mb-3">
                            <label class="form-label">Amount (aUEC)</label>
                            <div class="input-group">
                                <input type="text" inputmode="numeric" autocomplete="off" required class="form-control format-number" name="amount_visible" data-target="#amount_hidden" min="1">
                                <input type="hidden" name="amount" id="amount_hidden">
                                <span class="input-group-text">aUEC</span>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Notes (Optional)</label>
                            <input type="text" class="form-control" name="notes" placeholder="e.g. Donation for new ship">
                        </div>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary fw-bold">Submit Transaction</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
