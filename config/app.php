<?php

$settingService = new \App\Service\SystemSettingService();

return [
    'name' => $settingService->get('org_name') ?: 'Star Citizen Org Manager',
    'tag' => $settingService->get('org_tag') ?: $settingService->get('org_sid') ?: 'DSC',
    'env' => $_ENV['APP_ENV'] ?? 'production',
    'debug' => (bool)($_ENV['APP_DEBUG'] ?? false),
    'url' => $_ENV['APP_URL'] ?? 'http://localhost',
    'logo' => $settingService->get('org_image') ?: false,
    'default_page_title' => 'Star Citizen Org Manager',
];
