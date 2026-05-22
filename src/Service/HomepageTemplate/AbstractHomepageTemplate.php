<?php

namespace App\Service\HomepageTemplate;

use GuzzleHttp\Client;

abstract class AbstractHomepageTemplate implements HomepageTemplateInterface
{
    /**
     * Helper to download image and convert to Base64
     */
    protected function imgToBase64(?string $url): string
    {
        if (empty($url)) {
            return '';
        }

        try {
            $client = new Client(['timeout' => 30.0]);
            $response = $client->get($url);
            $data = (string) $response->getBody();
            $mime = $response->getHeaderLine('Content-Type') ?: 'image/jpeg';
            return 'data:' . $mime . ';base64,' . base64_encode($data);
        } catch (\Exception $e) {
            // Fallback to URL if download fails, or keep it empty
            return $url;
        }
    }
}
