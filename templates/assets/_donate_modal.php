<?php
/**
 * @var \App\Model\Asset $asset
 */
$isItem = $asset->asset_type === \App\Enum\AssetType::ITEM;
$step   = $isItem ? '1' : '0.001';
$maxQty = $asset->quantity;
?>
<div class="modal fade" id="donateModal" tabindex="-1" aria-labelledby="donateModalLabel" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="donateModalLabel">
          <i class="bi bi-gift me-2"></i>Donate: <?= htmlspecialchars($asset->name ?? 'Asset') ?>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="post" action="/assets/donate?id=<?= $asset->id ?>" id="donate-asset-form">
        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
        <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath ?? '') ?>">
        <div class="modal-body">
          <div class="alert alert-info py-2">
            <i class="bi bi-info-circle me-1"></i>
            La donazione passa per 3 fasi: <strong>Invio → Claim da parte di un ruolo → Conferma ricezione</strong>.
            La quantità viene immediatamente scalata dal tuo hangar e resa disponibile al pool donazioni.
          </div>

          <div class="mb-3">
            <label class="form-label">Quantità da donare</label>
            <input type="number" name="quantity" class="form-control"
                   min="<?= $step ?>" max="<?= $maxQty ?>" step="<?= $step ?>"
                   value="<?= $step ?>" required>
            <div class="form-text">Disponibile: <?= htmlspecialchars((string)$maxQty) ?></div>
          </div>

          <div class="mb-3">
            <label class="form-label">Note (opzionali)</label>
            <textarea name="notes" class="form-control" rows="2" maxlength="255"></textarea>
          </div>
        </div>
      </form>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annulla</button>
        <button type="submit" form="donate-asset-form" class="btn btn-success">
          <span class="spinner-grow spinner-grow-sm d-none me-1" role="status"></span>
          <i class="bi bi-gift me-1"></i> Dona
        </button>
      </div>
    </div>
  </div>
</div>

