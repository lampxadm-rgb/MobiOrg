<?php
$isEdit = isset($event);
$action = $isEdit ? "/events/update?id={$event['id']}" : "/events/store";
?>
<div class="container-fluid py-4">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="d-flex justify-content-between align-items-center justify-content-between mb-4">
                <h2><?= htmlspecialchars($pageTitle) ?></h2>
                <a href="/events" class="btn btn-outline-secondary"><?= trans('events.cancel') ?></a>
            </div>

            <div class="card shadow-sm">
                <div class="card-body">
                    <form action="<?= htmlspecialchars($action) ?>" method="POST">
                        <?= csrf_field() ?>
                        <div class="row g-3">
                            <!-- Titolo & Categoria -->
                            <div class="col-md-8">
                                <label class="form-label"><?= trans('events.form.event_name') ?></label>
                                <input type="text" name="name" class="form-control" required
                                       value="<?= htmlspecialchars($event['name'] ?? '') ?>"
                                       placeholder="Briefing Operation...">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label"><?= trans('events.form.category') ?></label>
                                <select name="category" class="form-select" required>
                                    <option value="" disabled <?= !$isEdit ? 'selected' : '' ?>><?= trans('events.form.choose') ?></option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= $cat['id'] ?>" 
                                            <?= ($isEdit && $event['category'] == $cat['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cat['category']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Date e Orari -->
                            <div class="col-md-6">
                                <label class="form-label"><?= trans('events.form.start_time') ?></label>
                                <input type="datetime-local" name="start_time" class="form-control" required
                                    value="<?= $isEdit ? date('Y-m-d\TH:i', strtotime($event['start_time'])) : date('Y-m-d\T21:00') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><?= trans('events.form.end_time') ?></label>
                                <input type="datetime-local" name="end_time" class="form-control"
                                    value="<?= (!empty($event['end_time'])) ? date('Y-m-d\TH:i', strtotime($event['end_time'])) : '' ?>">
                            </div>

                            <!-- Location (City / Station) -->
                            <div class="col-md-6">
                                <label class="form-label"><?= trans('events.form.departure_city') ?></label>
                                <select name="id_city" class="form-select">
                                    <option value=""><?= trans('events.form.none') ?></option>
                                    <?php foreach ($cities as $city): ?>
                                        <option value="<?= $city['id'] ?>" <?= ($isEdit && $event['id_city'] == $city['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($city['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><?= trans('events.form.space_station') ?></label>
                                <select name="id_space_station" class="form-select">
                                    <option value=""><?= trans('events.form.none') ?></option>
                                    <?php foreach ($stations as $station): ?>
                                        <option value="<?= $station['id'] ?>" <?= ($isEdit && $event['id_space_station'] == $station['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($station['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Immagine URL -->
                            <div class="col-12">
                                <label class="form-label"><?= trans('events.form.image_url') ?></label>
                                <input type="text" name="image_url" class="form-control" 
                                       value="<?= htmlspecialchars($event['image'] ?? '') ?>"
                                       placeholder="https://i.imgur.com/... o data:image/png;base64,...">
                            </div>

                            <!-- Descrizione -->
                            <div class="col-12">
                                <label class="form-label"><?= trans('events.form.description') ?></label>
                                <textarea name="description" class="form-control" rows="5"><?= htmlspecialchars($event['description'] ?? '') ?></textarea>
                            </div>
                            
                            <hr class="mt-4 mb-2">

                            <div class="col-12 d-flex justify-content-end">
                                <button type="submit" class="btn btn-primary px-5">
                                    <?= $isEdit ? trans('events.form.save_changes') : trans('events.form.create_submit') ?>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
