<?php
/**
 * Licence assign modal (ADMIN + assigner roles).
 * One modal reused for every licence: state (licence id/name) set by
 * openAssignModal() from the catalogue card buttons.
 */
?>
<div class="modal fade" id="licenceAssignModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-person-plus me-1"></i><?= trans('licences.assign_title') ?>
                    <span class="badge bg-primary ms-1" id="assign-modal-code"></span>
                    <span id="assign-modal-name" class="small text-muted ms-1"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form method="post" action="/licences/assign" class="mb-3">
                    <?php require __DIR__ . '/../../partials/form_csrf.php'; ?>
                    <input type="hidden" name="licence_id" id="assign-licence-id" value="">
                    <label class="form-label"><?= trans('licences.assign_user') ?></label>
                    <div class="input-group">
                        <input type="text" class="form-control" name="username" id="assign-username"
                               list="licence-user-datalist"
                               placeholder="<?= trans('licences.assign_user_placeholder') ?>" required>
                        <datalist id="licence-user-datalist">
                            <?php foreach (($assignableUsers ?? []) as $u): ?>
                                <option value="<?= htmlspecialchars($u->username) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check-lg me-1"></i><?= trans('licences.assign') ?>
                        </button>
                    </div>
                    <small class="text-muted"><?= trans('licences.assign_user_help') ?></small>
                </form>

                <hr>

                <h6 class="fw-bold"><?= trans('licences.holders') ?></h6>
                <div id="licence-holders-container"
                     hx-get="/licences/holders"
                     hx-trigger="load, refresh-holders from:body"
                     hx-vals='{"licence_id": 0}'>
                    <div class="text-center py-2">
                        <div class="spinner-grow spinner-grow-sm" role="status"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    // State for the holders partial (licence id)
    var currentLicenceId = 0;

    window.openAssignModal = function(licenceId, licenceName, licenceCode) {
        currentLicenceId = licenceId;
        document.getElementById('assign-licence-id').value = licenceId;
        document.getElementById('assign-modal-code').textContent = licenceCode;
        document.getElementById('assign-modal-name').textContent = licenceName;

        // Point the HTMX holders container at this licence and refresh it
        var container = document.getElementById('licence-holders-container');
        if (container) {
            container.setAttribute('hx-vals', JSON.stringify({licence_id: licenceId}));
            htmx.process(container);
            htmx.trigger(container, 'refresh-holders');
        }

        var modal = bootstrap.Modal.getInstance(document.getElementById('licenceAssignModal'));
        if (!modal) modal = new bootstrap.Modal(document.getElementById('licenceAssignModal'));
        modal.show();
    };

    // After a successful assign POST the page reloads (classic POST+redirect);
    // if we are inside an HTMX-less flow nothing else is needed.
})();
</script>