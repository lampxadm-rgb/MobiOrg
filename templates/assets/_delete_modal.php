<?php
/**
 * @var App\Model\Asset $asset
 */
?>
<div class="modal fade" id="deleteAssetModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title"><i class="bi bi-trash me-2"></i> Delete Asset</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="/assets/delete" id="delete-asset-form">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <input type="hidden" name="id" value="<?= $asset->id ?>">
                <input type="hidden" name="return_path" value="<?= htmlspecialchars($returnPath ?? '') ?>">

                <div class="modal-body">
                    <p>Are you sure you want to completely remove <strong><?= htmlspecialchars($asset->name) ?></strong>?</p>
                    <p class="text-danger fw-bold">This action cannot be undone.</p>
                </div>
            </form>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="delete-asset-form" class="btn btn-danger">Yes, Delete</button>
            </div>
        </div>
    </div>
</div>
