<?php $hxUrl = '/profile'; ?>
<?php if (!empty($viewUserId)): ?>
    <?php $hxUrl = '/profile?user_id=' . (int)$viewUserId; ?>
<?php endif; ?>
<div class="row justify-content-center">
    <!-- Questo div è il placeholder che verrà sostituito dal contenuto reale -->
    <div class="col-md-8" hx-get="<?= htmlspecialchars($hxUrl, ENT_QUOTES) ?>" hx-trigger="load" hx-swap="outerHTML">
        <div class="text-center py-5">
            <div class="spinner-grow text-primary" role="status" style="width: 3rem; height: 3rem;">
                <span class="visually-hidden"><?= trans('general.loading') ?></span>
            </div>
            <p class="mt-3 text-muted"><?= trans('general.loading') ?></p>
        </div>
    </div>
</div>