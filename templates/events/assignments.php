<?php
// Layout included by Controller::render implicitly
?>
<div class="container mt-4">
    <div class="row mb-4 align-items-center">
        <div class="col-8">
            <h1 class="mb-0"><?= trans('events.assignments.title') ?></h1>
            <p class="text-muted"><?= trans('events.event_label') ?> <strong><?= htmlspecialchars($event['name']) ?></strong></p>
        </div>
        <div class="col-4 text-end">
            <a href="/events/show?id=<?= $event['id'] ?>" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> <?= trans('events.back_to_event') ?>
            </a>
        </div>
    </div>

    <!-- Action buttons -->
    <div class="mb-4">
        <a href="/events/show?id=<?= $event['id'] ?>" class="btn btn-success">
            <i class="bi bi-check-circle"></i> <?= trans('events.done') ?>
        </a>
    </div>

    <div class="row">
        <!-- Main Assignments Container (HTMX Target) -->
        <div class="col-12" id="assignments-container" hx-get="/events/assignments/list?id=<?= $event['id'] ?>" hx-trigger="load">
            <div class="text-center py-5">
                <div class="spinner-grow text-primary" role="status"></div>
                <div class="mt-2 text-muted"><?= trans('events.assignments.loading') ?></div>
            </div>
        </div>
    </div>
</div>
