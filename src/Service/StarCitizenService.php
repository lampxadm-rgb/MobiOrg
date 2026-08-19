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
