<?php
use App\Service\SystemSettingService;

// Fetch generated content
$settingService = new SystemSettingService();
$content = $settingService->get('home_public_html');
?>

<?php if ($content): ?>
    <!-- Render Generated Homepage (Paper/Other) -->
    <?= $content ?>
<style>
    @media (max-width: 576px) {
        #app-content {
            padding:0;
        }
    }
</style>
<?php else: ?>
    <!-- Fallback / Default Landing Page -->
    <div class="px-4 py-5 my-5 text-center">
        <h1 class="display-5 fw-bold"><?= trans('home_public.title') ?></h1>
        <div class="col-lg-6 mx-auto">
        <p class="lead mb-4"><?= trans('home_public.subtitle') ?></p>
        <div class="d-grid gap-2 d-sm-flex justify-content-sm-center">
            <a href="/login" class="btn btn-primary btn-lg px-4 gap-3">
                <i class="bi bi-discord"></i> <?= trans('home_public.login_btn') ?>
            </a>
        </div>
        </div>
    </div>
<?php endif; ?>
