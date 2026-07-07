<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;

/**
 * BrandingService
 *
 * Handles organization branding: Star Citizen API lookup, logo download,
 * favicon generation, and org settings persistence.
 *
 * Extracted from AdminController::updateSettings() (Phase 2 refactor).
 */
class BrandingService
{
    private SystemSettingService $settingService;

    public function __construct()
    {
        $this->settingService = new SystemSettingService();
    }

    /**
     * Fetch org data from Star Citizen API and persist settings.
     *
     * @param string $handle  RSI handle
     * @param string $apiId   API key
     * @return array{success: bool, org_sid?: string, error?: string}
     */
    public function fetchAndSaveOrgData(string $handle, string $apiId): array
    {
        $this->settingService->set('star_citizen_handle', $handle);
        $this->settingService->set('star_citizen_api_id', $apiId);

        if (empty($handle) || empty($apiId)) {
            $this->resetOrgSettings();
            return ['success' => true, 'org_sid' => ''];
        }

        $client = new \GuzzleHttp\Client(['base_uri' => 'https://api.starcitizen-api.com/', 'timeout' => 15.0]);

        try {
            $response = $client->get("{$apiId}/v1/auto/user/{$handle}");
            $body = (string) $response->getBody();
            $decoded = json_decode($body, true);

            if (isset($decoded['success']) && $decoded['success'] == 1 && !empty($decoded['data']['organization']['sid'])) {
                $orgData = $decoded['data']['organization'];
                $orgSid = $orgData['sid'];
                $orgImage = $orgData['image'] ?? '';

                // Download org logo and generate favicon
                if (!empty($orgImage)) {
                    $orgImage = $this->downloadOrgLogo($orgImage, $orgSid);
                }

                $this->settingService->set('org_sid', $orgSid);
                $this->settingService->set('org_name', $orgData['name'] ?? '');
                $this->settingService->set('org_image', $orgImage);
                $this->settingService->set('org_rank', $orgData['rank'] ?? '');
                $this->settingService->set('org_stars', (string)($orgData['stars'] ?? ''));

                return ['success' => true, 'org_sid' => $orgSid];
            } else {
                $this->resetOrgSettings();
                return ['success' => false, 'error' => 'invalid'];
            }
        } catch (\Exception $e) {
            $this->resetOrgSettings();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Download org logo image and generate favicon.ico from it.
     *
     * @param string $imgUrl  Logo URL (may be relative to RSI site)
     * @param string $orgSid  Org SID (used for filename)
     * @return string  Local path to saved image (or original URL on failure)
     */
    private function downloadOrgLogo(string $imgUrl, string $orgSid): string
    {
        if (strpos($imgUrl, '/') === 0) {
            $imgUrl = 'https://robertsspaceindustries.com' . $imgUrl;
        }

        try {
            $imgClient = new \GuzzleHttp\Client(['timeout' => 15.0]);
            $imgResponse = $imgClient->get($imgUrl);

            if ($imgResponse->getStatusCode() !== 200) {
                return $imgUrl;
            }

            $ext = pathinfo(parse_url($imgUrl, PHP_URL_PATH), PATHINFO_EXTENSION);
            $ext = strtolower($ext) ?: 'jpg';
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'])) {
                $ext = 'jpg';
            }

            $uploadDir = __DIR__ . '/../../public/uploads/org';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }

            $filename = 'org_logo_' . strtolower($orgSid) . '.' . $ext;
            $localPath = $uploadDir . '/' . $filename;

            file_put_contents($localPath, $imgResponse->getBody());
            $localUrl = '/uploads/org/' . $filename;

            // Generate favicon.ico (32x32)
            $this->generateFavicon($localPath, $ext);

            return $localUrl;
        } catch (\Exception $e) {
            // Keep original URL if download fails
            return $imgUrl;
        }
    }

    /**
     * Generate a 32x32 favicon.ico from the downloaded logo image.
     */
    private function generateFavicon(string $imagePath, string $ext): void
    {
        if (!in_array(strtolower($ext), ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
            return;
        }

        $imgString = file_get_contents($imagePath);
        $sourceImage = @imagecreatefromstring($imgString);
        if ($sourceImage === false) {
            return;
        }

        $favicon = imagecreatetruecolor(32, 32);
        imagealphablending($favicon, false);
        imagesavealpha($favicon, true);
        $transparent = imagecolorallocatealpha($favicon, 255, 255, 255, 127);
        imagefilledrectangle($favicon, 0, 0, 32, 32, $transparent);

        $width = imagesx($sourceImage);
        $height = imagesy($sourceImage);

        imagecopyresampled($favicon, $sourceImage, 0, 0, 0, 0, 32, 32, $width, $height);
        imagepng($favicon, __DIR__ . '/../../public/favicon.ico');
        imagedestroy($favicon);
        imagedestroy($sourceImage);
    }

    /**
     * Reset all org-related settings to empty.
     */
    private function resetOrgSettings(): void
    {
        $this->settingService->set('org_sid', '');
        $this->settingService->set('org_name', '');
        $this->settingService->set('org_image', '');
        $this->settingService->set('org_rank', '');
        $this->settingService->set('org_stars', '');
    }
}