<div class="container">
    <div class="row mb-4 align-items-center">
        <div class="col-12 text-end">
            <?php if ($isPastView): ?>
                <a href="/events" class="btn btn-outline-secondary me-2">
                    <i class="bi bi-arrow-left"></i> <?= trans('events.show_active') ?>
                </a>
            <?php else: ?>
                <a href="/events?past=1" class="btn btn-outline-secondary me-2">
                    <i class="bi bi-clock-history"></i> <?= trans('events.show_past') ?>
                </a>
            <?php endif; ?>
            <?php if (!empty($manageableCategories)): ?>
                <a href="/events/create" class="btn btn-primary">
                    <i class="bi bi-plus-circle"></i> <?= trans('events.create_event') ?>
                </a>
            <?php endif; ?>
        </div>
    </div>
            
    <div class="row g-4">
        <?php if (empty($events)): ?>
            <div class="col-12">
                <div class="alert alert-info">
                    <?= $isPastView ? trans('events.no_past_events') : trans('events.no_active_events') ?>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($events as $event): ?>
            <div class="col-md-6 col-lg-4">
                <a href="/events/show?id=<?= $event['id'] ?>" class="text-decoration-none">
                    <div class="card h-100 shadow-sm admin-card event-card-link position-relative" style="transition: transform 0.2s; cursor: pointer;">
                        <?php if (empty($event['discord_event_id'])): ?>
                            <span class="badge bg-warning text-dark position-absolute" style="top: 10px; right: 10px; z-index: 10; box-shadow: 0 2px 4px rgba(0,0,0,0.2);">
                                <i class="bi bi-clock-history"></i> <?= trans('events.not_published') ?>
                            </span>
                        <?php endif; ?>
                        
                        <?php if (!empty($event['image'])): ?>
                            <?php 
                                $imgSrc = '';
                                if (is_resource($event['image'])) {
                                    $data = stream_get_contents($event['image']);
                                    $imgSrc = 'data:image/png;base64,' . base64_encode($data);
                                } else {
                                    $imgSrc = htmlspecialchars($event['image']);
                                    // Se è una stringa binaria grezza (PDO postgres bytea in alcuni casi return string instead of resource)
                                    if (strpos($imgSrc, 'http') !== 0 && strpos($imgSrc, 'data:') !== 0) {
                                        $imgSrc = 'data:image/png;base64,' . base64_encode($event['image']);
                                    }
                                }
                            ?>
                            <img src="<?= $imgSrc ?>" class="card-img-top" alt="Event Image" style="height: 150px; object-fit: cover;">
                        <?php endif; ?>
                        
                        <div class="card-body text-body">
                            <div class="mb-2">
                                <span class="badge bg-secondary"><?= htmlspecialchars($event['category_name'] ?? trans('events.general_category')) ?></span>
                                <?php
                                    $myStatus = $event['my_status'] ?? null;
                                    if ($myStatus === \App\Enum\EventSubscriptionStatus::ACCEPTED->value) {
                                        echo '<span class="badge bg-success ms-1"><i class="bi bi-check-circle"></i> ' . trans('events.attending') . '</span>';
                                    } elseif ($myStatus === \App\Enum\EventSubscriptionStatus::MAYBE->value) {
                                        echo '<span class="badge bg-warning text-dark ms-1"><i class="bi bi-question-circle"></i> ' . trans('events.maybe') . '</span>';
                                    } elseif ($myStatus === \App\Enum\EventSubscriptionStatus::DECLINED->value) {
                                        echo '<span class="badge bg-danger ms-1"><i class="bi bi-x-circle"></i> ' . trans('events.declined') . '</span>';
                                    }
                                ?>
                            </div>
                            <h5 class="card-title text-primary fw-bold mb-0"><?= htmlspecialchars($event['name']) ?></h5>
                            
                            <p class="card-text small mt-3">
                                <i class="bi bi-calendar text-muted"></i> <?= htmlspecialchars(date('d/m/Y H:i', strtotime($event['start_time']))) ?><br>
                                <?php if ($event['location_name']): ?>
                                    <?php $locLabel = \App\Service\ScwService::formatLocationLabel($event['location_name'], $event['location_parent'] ?? ''); ?>
                                    <i class="bi bi-geo-alt text-muted"></i> <?= htmlspecialchars($locLabel) ?>
                                <?php endif; ?>
                            </p>
                            
                            <p class="card-text text-truncate mt-2" style="max-height: 4.5em; overflow: hidden;">
                                <?= strip_tags($event['description'] ?? '') ?>
                            </p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<style>
/* Hover effect for the card link */
.event-card-link:hover {
    transform: scale(1.02);
}
</style>
