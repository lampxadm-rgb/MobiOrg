<?php

namespace App\Service;

class DiscordService
{
    private string $clientId;
    private string $clientSecret;
    private string $redirectUri;
    private string $botUrl;

    public function __construct()
    {
        $this->clientId = $_ENV['DISCORD_CLIENT_ID'] ?? '';
        $this->clientSecret = $_ENV['DISCORD_CLIENT_SECRET'] ?? '';
        // $this->redirectUri = $_ENV['DISCORD_REDIRECT_URI'] ?? '';
        $this->redirectUri = (config('app.url') ?? '') . '/callback';
        
        $host = $_ENV['DISCORD_BOT_HOST'] ?? '127.0.0.1';
        $port = $_ENV['DISCORD_BOT_PORT'] ?? '';
        $this->botUrl = "http://$host:$port";
    }

    public function getLoginUrl(): string
    {
        $params = http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => 'identify guilds guilds.members.read'
        ]);
        return 'https://discord.com/oauth2/authorize?' . $params;
    }

    public function exchangeCode(string $code): ?array
    {
        $data = [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri
        ];

        return $this->apiRequest('https://discord.com/api/v10/oauth2/token', $data);
    }

    public function getUser(string $accessToken): ?array
    {
        return $this->apiRequest('https://discord.com/api/v10/users/@me', [], $accessToken, 'GET');
    }

    private function apiRequest(string $url, array $params = [], ?string $token = null, string $method = 'POST'): ?array
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $headers = [];
        if ($token) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            return null;
        }

        return json_decode($response, true);
    }

    // --- BOT COMMUNICATION ---

    public function postToBot(string $endpoint, array $data): ?array
    {
        $url = rtrim($this->botUrl, '/') . '/' . ltrim($endpoint, '/');
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json'
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            return json_decode($response, true);
        }
        
        return null;
    }

    /**
     * Recupera i dati del membro dal Bot Python (inclusi ruoli aggiornati)
     */
    public function getGuildMember(string $discordId): ?array
    {
        $url = rtrim($this->botUrl, '/') . '/members/' . $discordId;
        
        // Simple cURL GET
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3); // Fast timeout
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            $data = json_decode($response, true);
            if (is_array($data)) {
                 // Inject Owner Role Logic (Legacy Compatibility)
                 if (!empty($data['is_owner'])) {
                     $data['roles'][] = ['id' => 'DISCORD_OWNER', 'name' => 'Discord Owner'];
                 }
                 return $data;
            }
        }
        
        return null;
    }

    /**
     * Fetches all Discord guild members from the bot.
     *
     * @return array List of members [{id, name, display_name, nick, discriminator, bot, is_owner, roles}, ...].
     *               Returns empty array on failure (bot unreachable, etc.).
     */
    public function getGuildMembers(): array
    {
        $url = rtrim($this->botUrl, '/') . '/members';

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            $data = json_decode($response, true);
            if (is_array($data)) {
                return $data;
            }
        }

        return [];
    }

    /**
     * Fetches the list of Discord channels from the bot.
     *
     * @return array List of channels [{id, name, type}, ...]. Empty array on failure.
     */
    public function getChannels(): array
    {
        $url = rtrim($this->botUrl, '/') . '/channels';

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $response) {
            $data = json_decode($response, true);
            if (is_array($data)) {
                return $data;
            }
        }

        return [];
    }

    /**
     * Checks if the Discord Bot is reachable.
     */
    public function isBotReachable(int $timeout = 1, int $connectTimeout = 1): bool
    {
        $url = rtrim($this->botUrl, '/') . '/';
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $connectTimeout);
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return ($httpCode > 0);
    }
}
