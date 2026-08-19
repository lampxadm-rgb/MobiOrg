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

        <div class="card shadow-sm mt-4">
            <div class="card-header py-2 d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><?= trans('theme.branding_title') ?></h5>
            </div>
            <div class="card-body">
                <?php
                    $orgSlug = strtolower($_ENV['ORG_SLUG'] ?? '');
                    $logoPath = dirname(__DIR__, 2) . '/public/uploads/org/org_logo_' . $orgSlug . '.png';
                    $hasLogo = $orgSlug !== '' && is_file($logoPath);
                    $logoUrl = $hasLogo ? ('/uploads/org/org_logo_' . $orgSlug . '.png?v=' . time()) : '';
                    $faviconUrl = is_file(dirname(__DIR__, 2) . '/public/favicon.ico') ? ('/favicon.ico?v=' . time()) : '';
                ?>
                <div class="row mb-3">
                    <div class="col-md-6 text-center">
                        <div class="form-label"><?= trans('theme.current_logo') ?></div>
                        <?php if ($hasLogo): ?>
                            <img src="<?= htmlspecialchars($logoUrl) ?>" alt="Logo" class="img-thumbnail" style="max-height:80px;">
                        <?php else: ?>
                            <span class="text-muted"><?= trans('theme.no_logo') ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-6 text-center">
                        <div class="form-label"><?= trans('theme.current_favicon') ?></div>
                        <?php if ($faviconUrl !== ''): ?>
                            <img src="<?= htmlspecialchars($faviconUrl) ?>" alt="Favicon" style="width:48px;height:48px;">
                        <?php else: ?>
                            <span class="text-muted"><?= trans('theme.no_logo') ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-text mb-3"><?= trans('theme.branding_help', ['slug' => htmlspecialchars($orgSlug)]) ?></div>

                <form action="/admin/theme/refresh-branding" method="post" id="refresh-branding-form">
                    <?= csrf_field() ?>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary" id="refresh-branding-btn">
                            <span class="btn-label"><?= trans('theme.refresh_branding') ?></span>
                            <span class="spinner-grow spinner-grow-sm ms-2 d-none" role="status" aria-hidden="true"></span>
                            <span class="refreshing-label d-none ms-1"><?= trans('theme.branding_refreshing') ?></span>
                        </button>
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

        // Branding refresh: show spinner + disable button during the (slow) download.
        const brandingForm = document.getElementById('refresh-branding-form');
        const brandingBtn = document.getElementById('refresh-branding-btn');
        if (brandingForm && brandingBtn) {
            brandingForm.addEventListener('submit', function() {
                brandingBtn.disabled = true;
                brandingBtn.querySelector('.btn-label').classList.add('d-none');
                brandingBtn.querySelector('.spinner-grow').classList.remove('d-none');
                brandingBtn.querySelector('.refreshing-label').classList.remove('d-none');
            });
        }
    });
</script>
