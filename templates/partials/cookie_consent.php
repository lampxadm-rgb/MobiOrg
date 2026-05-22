<!-- Cookie Consent Model -->
<div class="modal fade" id="cookieConsentModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="cookieConsentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cookieConsentModalLabel">
                    <i class="bi bi-cookie"></i> <?= trans('cookie_modal.title') ?>
                </h5>
            </div>
            <div class="modal-body">
                <p><?= trans('cookie_modal.text') ?></p>
            </div>
            <div class="modal-footer">
                <!-- Optional: Add a link to the full privacy policy -->
                <!-- <a href="/privacy" class="btn btn-sm btn-link"><?= trans('cookie_modal.learn_more') ?></a> -->
                <button type="button" class="btn btn-primary" id="btnAcceptCookies">
                    <?= trans('cookie_modal.accept') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const cookieKey = 'dsc_cookie_consent';
    
    // Check if user already accepted
    if (!localStorage.getItem(cookieKey)) {
        // Show modal
        const modalEl = document.getElementById('cookieConsentModal');
        // Use Bootstrap 5 JS API
        if (typeof bootstrap !== 'undefined' && modalEl) {
            const myModal = new bootstrap.Modal(modalEl);
            myModal.show();
            
            // Handle Accept
            const btn = document.getElementById('btnAcceptCookies');
            if (btn) {
                btn.addEventListener('click', function() {
                    localStorage.setItem(cookieKey, 'true');
                    myModal.hide();
                });
            }
        }
    }
});
</script>
