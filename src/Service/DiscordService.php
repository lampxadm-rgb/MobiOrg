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
        $this->redirectUri = $_ENV['DISCORD_REDIRECT_URI'] ?? '';
        
        $host = $_ENV['DISCORD_BOT_HOST'] ?? '127.0.0.1';
        $port = $_ENV['DISCORD_BOT_PORT'] ?? '';
        $this->botUrl = "http://$host:$port";
    }

    // =========================================================================
    // SSO (Centralized OAuth via Portal)
    // =========================================================================

    /**
     * Check if SSO via portal is enabled (PORTAL_URL is set in .env).
     * When enabled, login redirects to the portal instead of doing direct OAuth.
     */
    public function isSsoEnabled(): bool
    {
        return !empty($_ENV['PORTAL_URL']);
    }

    /**
     * Build the portal SSO login URL.
     *
     * The portal handles Discord OAuth and redirects back to this container's
     * /sso/callback via an auto-submitting POST form.
     *
     * @param string $returnTo Where to redirect after login (default '/')
     * @return string The portal SSO login URL
     */
    public function getSsoLoginUrl(string $returnTo = '/'): string
    {
        $portalUrl = rtrim($_ENV['PORTAL_URL'] ?? '', '/');
        $orgSlug = $_ENV['ORG_SLUG'] ?? '';

        $params = http_build_query([
            'org' => $orgSlug,
            'return_to' => $returnTo,
        ]);

        return $portalUrl . '/sso/login?' . $params;
    }

    /**
     * Consume a one-time SSO token by calling the portal's Registry API.
     *
     * Sends the token + per-org credentials to the portal, which validates
     * the token and returns the Discord user identity.
     *
     * @param string $token The SSO token from the POST body
     * @return array|null Discord user data {discord_id, username, global_name, avatar, discriminator, return_to} or null
     */
    public function consumeSsoToken(string $token): ?array
    {
        $registryUrl = rtrim($_ENV['REGISTRY_URL'] ?? '', '/');
        $apiKey = $_ENV['REGISTRY_API_KEY'] ?? '';
        $orgSlug = $_ENV['ORG_SLUG'] ?? '';
        $botSecret = $_ENV['REGISTER_SECRET'] ?? '';

        $url = $registryUrl . '/sso/consume';
        $body = json_encode([
            'token' => $token,
            'org_slug' => $orgSlug,
            'bot_secret' => $botSecret,
        ]);

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-REGISTRY-KEY: ' . $apiKey,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
            return null;
        }

        $data = json_decode($response, true);
        if (!is_array($data) || !($data['success'] ?? false)) {
            return null;
        }

        return $data;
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

        // Multi-tenant: inject guild_id and bot secret for the bot's inbound auth middleware
        $botSecret = $_ENV['REGISTER_SECRET'] ?? '';
        $guildId = $_ENV['DISCORD_GUILD_ID'] ?? '';
        if ($guildId && !isset($data['guild_id'])) {
            $data['guild_id'] = $guildId;
        }

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
        ];
        if ($botSecret) {
            $headers[] = 'X-BOT-SECRET: ' . $botSecret;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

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

        // Multi-tenant: send X-BOT-SECRET header for bot inbound auth
        $botSecret = $_ENV['REGISTER_SECRET'] ?? '';
        $headers = ['Accept: application/json'];
        if ($botSecret) {
            $headers[] = 'X-BOT-SECRET: ' . $botSecret;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3); // Fast timeout
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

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
                 // Inject Admin Role Logic — Discord guild administrators bypass verification
                 if (!empty($data['is_admin'])) {
                     $data['roles'][] = ['id' => 'DISCORD_ADMIN', 'name' => 'Discord Admin'];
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

        // Multi-tenant: send X-BOT-SECRET header for bot inbound auth
        $botSecret = $_ENV['REGISTER_SECRET'] ?? '';
        $headers = ['Accept: application/json'];
        if ($botSecret) {
            $headers[] = 'X-BOT-SECRET: ' . $botSecret;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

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

        // Multi-tenant: send X-BOT-SECRET header for bot inbound auth
        $botSecret = $_ENV['REGISTER_SECRET'] ?? '';
        $headers = ['Accept: application/json'];
        if ($botSecret) {
            $headers[] = 'X-BOT-SECRET: ' . $botSecret;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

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
        // Use /status — the bot's exempt health-check route (no X-BOT-SECRET needed).
        // Other routes require the secret and would return 401, which still passes
        // the httpCode > 0 check, but /status returns a clean 200.
        $url = rtrim($this->botUrl, '/') . '/status';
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
