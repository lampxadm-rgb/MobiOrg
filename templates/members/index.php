<?php
// Layout included by Controller::render
?>
<div class="container mt-4">
    <div class="row mb-4">
        <div class="col-12">
            <h1 class="mb-0"><?= trans('members.title') ?></h1>
        </div>
    </div>

    <div class="row">
        <!-- Members List Container (HTMX Target) -->
        <div class="col-12" id="members-container" hx-get="/members/list" hx-trigger="load">
            <div class="text-center py-5">
                <div class="spinner-grow text-primary" role="status"></div>
                <div class="mt-2 text-muted"><?= trans('members.loading') ?></div>
            </div>
        </div>
    </div>
</div>