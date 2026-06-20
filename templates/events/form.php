<?php
$isEdit = isset($event);
$action = $isEdit ? "/events/update?id={$event['id']}" : "/events/store";
$cancelUrl = $isEdit ? "/events/show?id={$event['id']}" : "/events";
?>
<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header">
                    <h5 class="mb-0"><?= $isEdit ? trans('events.form.edit_event_title') : trans('events.form.create_event_title') ?></h5>
                </div>
                <div class="card-body">
                    <form action="<?= htmlspecialchars($action) ?>" method="POST">
                        <?= csrf_field() ?>
                        <div class="row g-3">
                            <!-- Titolo & Categoria & Entity Type -->
                            <div class="col-md-12">
                                <label class="form-label"><?= trans('events.form.event_name') ?></label>
                                <input type="text" name="name" class="form-control" required
                                       value="<?= htmlspecialchars($event['name'] ?? '') ?>"
                                       placeholder="<?= trans('events.form.name_placeholder') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><?= trans('events.form.category') ?></label>
                                <select name="category" class="form-select" required>
                                    <option value="" disabled <?= !$isEdit ? 'selected' : '' ?>><?= trans('events.form.choose') ?></option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= htmlspecialchars((string)$cat->id) ?>" 
                                            <?= ($isEdit && $event['category'] == $cat->id) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cat->category) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label"><?= trans('events.form.discord_event_type') ?></label>
                                <?php $entityType = $event['entity_type'] ?? 3; // Default External ?>
                                <select name="entity_type" class="form-select" required>
                                    <option value="1" <?= $entityType == 1 ? 'selected' : '' ?>><?= trans('events.form.entity_stage') ?></option>
                                    <option value="2" <?= $entityType == 2 ? 'selected' : '' ?>><?= trans('events.form.entity_voice') ?></option>
                                    <option value="3" <?= $entityType == 3 ? 'selected' : '' ?>><?= trans('events.form.entity_external') ?></option>
                                </select>
                            </div>

                            <!-- Date e Orari -->
                            <div class="col-md-6">
                                <label class="form-label"><?= trans('events.form.start_time') ?></label>
                                <input type="datetime-local" name="start_time" class="form-control" required
                                    value="<?= $isEdit ? date('Y-m-d\TH:i', strtotime($event['start_time'])) : date('Y-m-d\T20:00') ?>">
                            </div>
                            <div class="col-md-6">
                                <?php 
                                    $duration = 4;
                                    if ($isEdit && !empty($event['end_time'])) {
                                        $duration = (strtotime($event['end_time']) - strtotime($event['start_time'])) / 3600;
                                    }
                                ?>
                                <label class="form-label"><?= trans('events.form.duration_hours') ?></label>
                                <input type="number" name="duration" class="form-control"
                                    value="<?= $duration ?>" min="1" required>
                            </div>

                            <!-- Location -->
                            <div class="col-12">
                                <label class="form-label"><?= trans('events.form.location_label') ?></label>
                                <?php
                                    $currentLoc = '';
                                    $currentLocLabel = '';
                                    if ($isEdit) {
                                        if (!empty($event['location_type']) && !empty($event['location_id'])) {
                                            $currentLoc = $event['location_type'] . '|' . $event['location_id'];
                                        }
                                    }
                                ?>
                                <input class="form-control" list="locations_list" id="location_search_input"
                                       placeholder="<?= trans('events.form.choose') ?>..." autocomplete="off"
                                       value="<?php
                                           if ($currentLoc !== '') {
                                               foreach (($locations ?? []) as $loc) {
                                                   $value = ($loc['type'] ?? '') . '|' . ($loc['id'] ?? '');
                                                   if ($currentLoc === $value) {
                                                       $type = (string)($loc['type'] ?? 'location');
                                                       $group = (string)($loc['group_label'] ?? ucfirst($type));
                                                       $currentLocLabel = $group . ' - ' . ($loc['name'] ?? '');
                                                       break;
                                                   }
                                               }
                                           }
                                           echo htmlspecialchars($currentLocLabel);
                                       ?>">
                                <datalist id="locations_list">
                                    <?php foreach (($locations ?? []) as $loc): ?>
                                        <?php
                                            $type = (string)($loc['type'] ?? '');
                                            $group = (string)($loc['group_label'] ?? ucfirst($type));
                                            $value = $group . ' - ' . ($loc['name'] ?? '');
                                        ?>
                                        <option data-value="<?= htmlspecialchars($type . '|' . ($loc['id'] ?? '')) ?>" value="<?= htmlspecialchars($value) ?>"></option>
                                    <?php endforeach; ?>
                                </datalist>
                                <input type="hidden" name="location_data" id="location_data_hidden" value="<?= htmlspecialchars($currentLoc) ?>">
                            </div>

                            <!-- Immagine Upload -->
                            <div class="col-12">
                                <label class="form-label"><?= trans('events.form.cover_image_optional') ?></label>
                                <input type="file" id="imageInput" accept="image/*" class="form-control mb-2">
                                
                                <div id="cropRotateControls" class="mb-2" style="display:none;">
                                    <button type="button" id="rotateLeft" class="btn btn-secondary btn-sm me-1"><?= trans('events.form.rotate_left') ?></button>
                                    <button type="button" id="rotateRight" class="btn btn-secondary btn-sm"><?= trans('events.form.rotate_right') ?></button>
                                </div>
                                <div class="w-100 mb-2 d-none" id="cropContainer" style="max-height: 400px; overflow:hidden;">
                                    <img id="imageToCrop" src="" style="display: block; max-width: 100%;">
                                </div>
                                <div id="preview" class="d-none border" style="width: 200px; height: 112px; overflow: hidden; margin-top: 10px;"></div>
                                <button type="button" id="btnCrop" class="btn btn-outline-primary btn-sm mt-2 d-none"><?= trans('events.form.crop_image_btn') ?></button>
                                
                                <input type="hidden" name="cropped_image" id="croppedImage">
                                <?php if ($isEdit && !empty($event['image'])): ?>
                                    <div class="mt-2" id="currentImageContainer">
                                        <p class="text-muted small mb-1"><?= trans('events.form.current_image') ?></p>
                                        <img src="data:image/png;base64,<?= base64_encode(is_resource($event['image']) ? stream_get_contents($event['image']) : $event['image']) ?>" style="height: 112px; max-width: 100%; object-fit: contain; border-radius:4px;">
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Descrizione -->
                            <div class="col-12">
                                <label class="form-label">
                                    <?= trans('events.form.description') ?> 
                                    <span class="text-muted fw-normal" style="font-size: 0.85em;"><?= trans('events.form.max_chars') ?></span>
                                </label>
                                <textarea name="description" id="eventDescription" class="form-control" rows="5" maxlength="4000"><?= htmlspecialchars($event['description'] ?? '') ?></textarea>
                                <div class="form-text text-end" id="descCounter">0 / 4000</div>
                            </div>
                            
                            <hr class="mt-4 mb-3">
                            
                            <div class="d-flex col-6">
                                <a href="<?= htmlspecialchars($cancelUrl) ?>" class="btn btn-outline-secondary"><?= trans('events.cancel') ?></a>
                            </div>
                            <div class="col-6 d-flex justify-content-end">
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

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.13/cropper.min.css" />
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.5.13/cropper.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    let cropper;
    const imageInput = document.getElementById('imageInput');
    const imageToCrop = document.getElementById('imageToCrop');
    const cropContainer = document.getElementById('cropContainer');
    const btnCrop = document.getElementById('btnCrop');
    const croppedImageInput = document.getElementById('croppedImage');
    const rotateLeft = document.getElementById('rotateLeft');
    const rotateRight = document.getElementById('rotateRight');
    const form = document.querySelector('form[action*="/events/"]');

    if (!imageInput) return;

    imageInput.addEventListener('change', function(e) {
        const files = e.target.files;
        if (files && files.length > 0) {
            const file = files[0];
            const reader = new FileReader();
            
            reader.onload = function(ev) {
                imageToCrop.src = ev.target.result;
                cropContainer.classList.remove('d-none');
                btnCrop.classList.remove('d-none');
                document.getElementById('cropRotateControls').style.display = 'block';
                
                if (cropper) {
                    cropper.destroy();
                }
                
                cropper = new Cropper(imageToCrop, {
                    aspectRatio: 64 / 9,
                    viewMode: 1,
                    preview: '#preview'
                });
                document.getElementById('preview').classList.remove('d-none');
                if(document.getElementById('currentImageContainer')) {
                    document.getElementById('currentImageContainer').style.display = 'none';
                }
            };
            reader.readAsDataURL(file);
        }
    });

    rotateLeft.addEventListener('click', function() {
        if (cropper) cropper.rotate(-5);
    });
    rotateRight.addEventListener('click', function() {
        if (cropper) cropper.rotate(5);
    });

    btnCrop.addEventListener('click', function() {
        if (cropper) {
            const canvas = cropper.getCroppedCanvas({
                width: 800,
                height: 450
            });
            
            const base64Image = canvas.toDataURL('image/png');
            croppedImageInput.value = base64Image;
            
            btnCrop.textContent = "<?= addslashes(trans('events.form.image_cropped_success')) ?>";
            btnCrop.classList.replace('btn-outline-primary', 'btn-primary');
            setTimeout(() => {
                btnCrop.textContent = "<?= addslashes(trans('events.form.crop_image_btn')) ?>";
                btnCrop.classList.replace('btn-primary', 'btn-outline-primary');
            }, 2000);
        }
    });

    form.addEventListener('submit', function(e) {
        if (cropper && !croppedImageInput.value) {
             const canvas = cropper.getCroppedCanvas({
                width: 800,
                height: 450
            });
            croppedImageInput.value = canvas.toDataURL('image/png');
        }
    });

    const descInput = document.getElementById('eventDescription');
    const descCounter = document.getElementById('descCounter');
    if (descInput && descCounter) {
        const updateCounter = () => {
            descCounter.textContent = `${descInput.value.length} / 4000`;
        };
        descInput.addEventListener('input', updateCounter);
        updateCounter();
    }

    const locationInput = document.getElementById('location_search_input');
    const locationList = document.getElementById('locations_list');
    const locationHidden = document.getElementById('location_data_hidden');
    if (locationInput && locationList && locationHidden) {
        const syncLocationValue = () => {
            const typedValue = locationInput.value.trim();
            if (typedValue === '') {
                locationHidden.value = '';
                return true;
            }

            let found = null;
            for (let i = 0; i < locationList.options.length; i++) {
                if (locationList.options[i].value === typedValue) {
                    found = locationList.options[i].getAttribute('data-value');
                    break;
                }
            }

            if (found) {
                locationHidden.value = found;
                return true;
            }

            locationHidden.value = '';
            return false;
        };

        locationInput.addEventListener('change', syncLocationValue);
        form.addEventListener('submit', function(e) {
            if (!syncLocationValue()) {
                e.preventDefault();
                alert("<?= addslashes(trans('events.form.choose')) ?>");
            }
        });
    }
});
</script>
