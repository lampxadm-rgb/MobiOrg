<div class="row justify-content-center">
    <!-- Questo div è il placeholder che verrà sostituito dal contenuto reale -->
    <div class="col-md-8" hx-get="/profile" hx-trigger="load" hx-swap="outerHTML">
        <div class="text-center py-5">
            <div class="spinner-grow text-primary" role="status" style="width: 3rem; height: 3rem;">
                <span class="visually-hidden"><?= trans('general.loading') ?></span>
            </div>
            <p class="mt-3 text-muted"><?= trans('general.loading') ?></p>
        </div>
    </div>
</div>