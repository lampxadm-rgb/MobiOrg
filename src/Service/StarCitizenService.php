<?php

namespace App\Service;

use GuzzleHttp\Client;
use App\Service\SystemSettingService;
use App\Service\HomepageTemplate\PaperTemplate;
use App\Service\HomepageTemplate\NewUnitedTemplate;

class StarCitizenService
{
    private Client $client;
    private SystemSettingService $settingService;

    public function __construct()
    {
        $this->client = new Client([
            'base_uri' => 'https://api.starcitizen-api.com/',
            'timeout'  => 30.0,
        ]);
        $this->settingService = new SystemSettingService();
    }

    public function generateHomepage(string $template = 'paper'): bool
    {
        $orgSid = $_ENV['ORG_SLUG'] ?? '';
        $apiId  = $_ENV['STAR_CITIZEN_API_ID'] ?? '';

        if (!$orgSid || !$apiId) {
            return false;
        }

        try {
            $response = $this->client->get("{$apiId}/v1/auto/organization/{$orgSid}");
            $body = (string) $response->getBody();
            $decoded = json_decode($body, true);

            if (!isset($decoded['success']) || $decoded['success'] != 1) {
                return false;
            }

            $orgData = $decoded['data'];
            
            if ($template === 'new_united') {
                $renderer = new NewUnitedTemplate();
            } else {
                $renderer = new PaperTemplate();
            }

            $html = $renderer->render($orgData);

            $this->settingService->set('home_public_html', $html);
            $this->settingService->set('home_public_last_updated', date('Y-m-d H:i:s'));

            return true;
        } catch (\Exception $e) {
            error_log("StarCitizen API Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Fetch the organization record from the Star Citizen API.
     *
     * Mirrors portal StarCitizenService::fetchOrganization(). The `logo` field
     * is an image URL — often a relative path starting with "/" that must be
     * resolved against https://robertsspaceindustries.com.
     *
     * @return array|null {sid, name, logo, banner} or null on failure.
     */
    public function fetchOrganization(): ?array
    {
        $orgSid = $_ENV['ORG_SLUG'] ?? '';
        $apiId  = $_ENV['STAR_CITIZEN_API_ID'] ?? '';

        if (!$orgSid || !$apiId) {
            return null;
        }

        try {
            $response = $this->client->get(rawurlencode($apiId) . '/v1/auto/organization/' . rawurlencode($orgSid), [
                'headers' => ['Accept' => 'application/json'],
            ]);
            $decoded = json_decode((string) $response->getBody(), true);

            if (!isset($decoded['success']) || $decoded['success'] != 1) {
                return null;
            }

            $data = $decoded['data'] ?? null;
            if (!is_array($data)) {
                return null;
            }

            return [
                'sid'    => $data['sid'] ?? '',
                'name'   => $data['name'] ?? '',
                'logo'   => $data['logo'] ?? '',
                'banner' => $data['banner'] ?? '',
            ];
        } catch (\Exception $e) {
            error_log("StarCitizen API Error (organization): " . $e->getMessage());
            return null;
        }
    }

    /**
     * Refresh the org logo + favicon from the Star Citizen API.
     *
     * In-container equivalent of portal ProvisioningService::applyBranding() +
     * StarCitizenService::downloadAndPrepareBranding(). Fetches the org record,
     * downloads the logo image, re-encodes it as PNG (preserving alpha), and
     * generates a 64×64 favicon — writing both directly to public/.
     *
     * @return array{success: bool, message: string, org_name: string}
     */
    public function refreshBranding(): array
    {
        $orgSid = $_ENV['ORG_SLUG'] ?? '';
        $apiId  = $_ENV['STAR_CITIZEN_API_ID'] ?? '';

        if (!$orgSid || !$apiId) {
            return ['success' => false, 'message' => 'ORG_SLUG or STAR_CITIZEN_API_ID not configured.', 'org_name' => ''];
        }

        $org = $this->fetchOrganization();
        if ($org === null) {
            return ['success' => false, 'message' => 'Star Citizen API unavailable or org not found.', 'org_name' => ''];
        }

        $logoUrl = $org['logo'] ?? '';
        if ($logoUrl === '') {
            return ['success' => false, 'message' => 'Organization has no logo on the Star Citizen site.', 'org_name' => $org['name']];
        }

        $publicDir   = dirname(__DIR__, 2) . '/public';
        $uploadsDir  = $publicDir . '/uploads/org';
        $logoPath    = $uploadsDir . '/org_logo_' . strtolower($orgSid) . '.png';
        $faviconPath = $publicDir . '/favicon.ico';

        if (!is_dir($uploadsDir) && !@mkdir($uploadsDir, 0775, true) && !is_dir($uploadsDir)) {
            return ['success' => false, 'message' => 'Unable to create uploads directory.', 'org_name' => $org['name']];
        }

        $logoResult = $this->downloadLogoAsPng($logoUrl, $logoPath);
        if ($logoResult !== true) {
            return ['success' => false, 'message' => 'Logo download failed: ' . $logoResult, 'org_name' => $org['name']];
        }
        @chmod($logoPath, 0664);

        if (!$this->generateFavicon($logoPath, $faviconPath)) {
            // Logo succeeded but favicon failed — still report partial success.
            return ['success' => true, 'message' => 'Logo refreshed (favicon generation failed).', 'org_name' => $org['name']];
        }
        @chmod($faviconPath, 0664);

        return ['success' => true, 'message' => 'Logo and favicon refreshed.', 'org_name' => $org['name']];
    }

    /**
     * Download a logo image from a URL and re-encode it as a PNG (alpha preserved).
     *
     * Ported from portal StarCitizenService::downloadLogoAsPng(). Relative URLs
     * (starting with "/") are resolved against https://robertsspaceindustries.com.
     * GD auto-detects the source format via imagecreatefromstring().
     *
     * @param string $imgUrl   Absolute or RSI-relative image URL.
     * @param string $destPath Absolute filesystem path for the output PNG.
     * @return bool|string True on success, or an error string on failure.
     */
    private function downloadLogoAsPng(string $imgUrl, string $destPath)
    {
        if ($imgUrl === '') {
            return 'empty logo URL';
        }

        // Relative URLs from RSI need the full origin.
        if (str_starts_with($imgUrl, '/')) {
            $imgUrl = 'https://robertsspaceindustries.com' . $imgUrl;
        }

        try {
            $rawData = (string) $this->client->get($imgUrl)->getBody();
        } catch (\Throwable $e) {
            error_log("StarCitizen logo download failed: " . $e->getMessage());
            return 'HTTP download failed: ' . $e->getMessage();
        }

        if ($rawData === '') {
            return 'empty response body';
        }

        $sourceImage = @imagecreatefromstring($rawData);
        if ($sourceImage === false) {
            return 'imagecreatefromstring failed (unsupported format, ' . strlen($rawData) . ' bytes)';
        }

        // Preserve alpha channel (RSI logos are transparent PNGs).
        imagealphablending($sourceImage, false);
        imagesavealpha($sourceImage, true);

        $ok = imagepng($sourceImage, $destPath, 0); // level 0 = lossless
        imagedestroy($sourceImage);

        return $ok !== false ? true : 'imagepng failed (destination not writable)';
    }

    /**
     * Generate a 64×64 favicon from a logo PNG.
     *
     * Ported from portal StarCitizenService::generateFavicon(). Despite the
     * `.ico` extension, the file is PNG-encoded (imagepng) — modern browsers
     * accept this and it matches the portal's provisioning-time behaviour.
     *
     * @param string $logoPath  Source PNG path.
     * @param string $destPath  Output .ico path.
     * @return bool True on success.
     */
    private function generateFavicon(string $logoPath, string $destPath): bool
    {
        $sourceImage = @imagecreatefromstring((string) file_get_contents($logoPath));
        if ($sourceImage === false) {
            return false;
        }

        $favSize = 64;
        $favicon = imagecreatetruecolor($favSize, $favSize);
        imagealphablending($favicon, false);
        imagesavealpha($favicon, true);
        $transparent = imagecolorallocatealpha($favicon, 255, 255, 255, 127);
        imagefilledrectangle($favicon, 0, 0, $favSize, $favSize, $transparent);

        $width  = imagesx($sourceImage);
        $height = imagesy($sourceImage);

        imagecopyresampled($favicon, $sourceImage, 0, 0, 0, 0, $favSize, $favSize, $width, $height);

        $ok = imagepng($favicon, $destPath, 0);
        imagedestroy($favicon);
        imagedestroy($sourceImage);

        return $ok !== false;
    }

    /**
     * Fetch the full org member roster from the Star Citizen API.
     *
     * Endpoint: GET {apiId}/v1/live/organization_members/{orgSid}
     * Response: {"success": 1, "data": [{display, handle, image, rank, roles: [...], stars}, ...]}
     *
     * @return array|null Array of member objects, or null on failure.
     */
    public function fetchOrganizationMembers(): ?array
    {
        $orgSid = $_ENV['ORG_SLUG'] ?? '';
        $apiId  = $_ENV['STAR_CITIZEN_API_ID'] ?? '';

        if (!$orgSid || !$apiId) {
            return null;
        }

        try {
            $response = $this->client->get("{$apiId}/v1/live/organization_members/{$orgSid}");
            $body = (string) $response->getBody();
            $decoded = json_decode($body, true);

            if (!isset($decoded['success']) || $decoded['success'] != 1) {
                return null;
            }

            $members = $decoded['data'] ?? null;
            if (!is_array($members)) {
                return null;
            }

            return $members;
        } catch (\Exception $e) {
            error_log("StarCitizen API Error (organization_members): " . $e->getMessage());
            return null;
        }
    }
}
