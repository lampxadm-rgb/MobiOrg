<?php
// Layout included by Controller::render if setup correctly. (default behavior)
?>
<div class="container mt-4">
    <div class="row mb-4 align-items-center">
        <div class="col-8">
            <h1 class="mb-0"><?= trans('events.squads.manage_title') ?></h1>
            <p class="text-muted"><?= trans('events.squads.event_label') ?> <strong><?= htmlspecialchars($event['name']) ?></strong></p>
        </div>
        <div class="col-4 text-end">
            <a href="/events/show?id=<?= $event['id'] ?>" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> <?= trans('events.squads.back_to_event') ?>
            </a>
        </div>
    </div>

    <!-- Action buttons -->
    <div class="mb-4">
        <a href="/events/show?id=<?= $event['id'] ?>" class="btn btn-success">
            <i class="bi bi-check-circle"></i> <?= trans('events.squads.done_btn') ?>
        </a>
    </div>

    <div class="row">
        <!-- Main Squads Container (HTMX Target) -->
        <div class="col-12" id="squads-container" hx-get="/events/squads/list?id=<?= $event['id'] ?>" hx-trigger="load">
            <div class="text-center py-5">
                <div class="spinner-grow text-primary" role="status"></div>
                <div class="mt-2 text-muted"><?= trans('events.squads.loading_squads') ?></div>
            </div>
        </div>
    </div>
</div>
