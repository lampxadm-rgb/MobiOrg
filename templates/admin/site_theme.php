<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card shadow-sm">
            <div class="card-header py-2 d-flex justify-content-between align-items-center" >
                <h5 class="mb-0"><?= trans('theme.title') ?></h5>
            </div>
            <div class="card-body">
                <form action="/admin/theme/save" method="post">
    <?= csrf_field() ?>
                    
                    <div class="mb-3">
                        <label for="site_base_color" class="form-label"><?= trans('theme.base_color') ?></label>
                        <input type="color" class="form-control form-control-color w-100" id="site_base_color" name="site_base_color" value="<?= htmlspecialchars($settings['site_base_color'] ?? '#343a40') ?>">
                        <div class="form-text"><?= trans('theme.base_color_desc') ?></div>
                    </div>

                    <div class="mb-3">
                        <label for="site_text_color" class="form-label"><?= trans('theme.text_color') ?></label>
                        <input type="color" class="form-control form-control-color w-100" id="site_text_color" name="site_text_color" value="<?= htmlspecialchars($settings['site_text_color'] ?? '#ffffff') ?>">
                        <div class="form-text"><?= trans('theme.text_color_desc') ?></div>
                    </div>

                    <div class="mb-3">
                        <label for="org_tag" class="form-label"><?= trans('admin_settings.org_tag_label') ?></label>
                        <input type="text" class="form-control" id="org_tag" name="org_tag" value="<?= htmlspecialchars($org_tag ?? '') ?>" placeholder="<?= trans('admin_settings.org_tag_placeholder') ?>">
                        <div class="form-text"><?= trans('admin_settings.org_tag_help') ?></div>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary"><?= trans('general.save') ?></button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card mt-4" id="theme-preview-card" style="
            --site-base-color: <?= htmlspecialchars($settings['site_base_color'] ?? '#343a40') ?>;
            --site-text-color: <?= htmlspecialchars($settings['site_text_color'] ?? '#ffffff') ?>;
            --site-base-80: color-mix(in srgb, var(--site-base-color), transparent 20%);
            --site-base-50: color-mix(in srgb, var(--site-base-color), transparent 50%);
            --site-text-color-80: color-mix(in srgb, var(--site-text-color), transparent 20%);
            --site-text-color-50: color-mix(in srgb, var(--site-text-color), transparent 50%);
            --site-btn-hover-bg: color-mix(in srgb, var(--site-base-color), transparent 10%);
        ">
             <div class="card-header" style="background-color: var(--site-base-color); color: var(--site-text-color);"><?= trans('theme.preview_header') ?></div>
             <div class="card-body" style="border: 1px solid var(--site-base-color);">
                 <p><?= trans('home_page.link_preview') ?></p>
                 <nav class="navbar navbar-expand-lg rounded mb-3" style="background-color: var(--site-base-color);">
                     <div class="container-fluid">
                         <span class="navbar-brand" style="color: var(--site-text-color);">Navbar Brand</span>
                         <span class="navbar-text" style="color: var(--site-text-color);">Navbar Text</span>
                     </div>
                 </nav>
                 <!-- Use btn-primary to let Bootstrap+our CSS handle the hover effects via variables -->
                 <button class="btn btn-primary"><?= trans('theme.primary_button') ?></button>
             </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const baseColorInput = document.getElementById('site_base_color');
        const textColorInput = document.getElementById('site_text_color');
        const previewCard = document.getElementById('theme-preview-card');

        function updatePreview() {
            const baseColor = baseColorInput.value;
            const textColor = textColorInput.value;

            // Update CSS Variables locally for the preview card
            // This enables CSS rules like .btn-primary:hover to work immediately with new colors
            previewCard.style.setProperty('--site-base-color', baseColor);
            previewCard.style.setProperty('--site-text-color', textColor);
            
            // Re-calculate derived values mostly for browsers needing explicit re-calc or purely for the inline style block update
            previewCard.style.setProperty('--site-base-80', `color-mix(in srgb, ${baseColor}, transparent 20%)`);
            previewCard.style.setProperty('--site-base-50', `color-mix(in srgb, ${baseColor}, transparent 50%)`);
            previewCard.style.setProperty('--site-text-color-80', `color-mix(in srgb, ${textColor}, transparent 20%)`);
            previewCard.style.setProperty('--site-text-color-50', `color-mix(in srgb, ${textColor}, transparent 50%)`);
            previewCard.style.setProperty('--site-btn-hover-bg', `color-mix(in srgb, ${baseColor}, transparent 10%)`);
        }

        baseColorInput.addEventListener('input', updatePreview);
        textColorInput.addEventListener('input', updatePreview);
    });
</script>
