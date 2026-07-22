<?php
declare(strict_types=1);

namespace App\Service;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

/**
 * Star Comms integration service.
 *
 * Wraps the Star Comms Owner API (https://www.star-comms.org/api-docs.html).
 * Each org container configures its own shard URL + API key via the
 * /admin/starcomms settings page (persisted in system_settings).
 *
 * Key concepts:
 * - **Shard URL**: base URL of the Star Comms server (self-hosted or
 *   centrally-hosted). The API lives at  {shardUrl}/api/v1/...
 * - **Net**: a voice channel (created per squad).  Identified by a durable
 *   ``netUid`` returned by ``POST /nets``.
 * - **Assignment**: maps a Discord user (snowflake) to a net via
 *   ``POST /assignments``.
 *
 * All config is read from SystemSettingService so it can be changed at
 * runtime without touching .env.
 */
class StarCommsService
{
    private Client $client;
    private SystemSettingService $settingService;

    /** @var array<string,string>|null Cached roster (netUid → userId list). */
    private ?array $rosterCache = null;

    public function __construct()
    {
        $this->settingService = new SystemSettingService();
        $this->client = new Client([
            'timeout' => 15.0,
        ]);
    }

    // ── Config helpers ──────────────────────────────────────────────

    public function isEnabled(): bool
    {
        return (bool)$this->settingService->get('starcomms_enabled', '0');
    }

    public function getShardUrl(): string
    {
        return rtrim((string)$this->settingService->get('starcomms_shard_url', ''), '/');
    }

    public function getApiKey(): string
    {
        return (string)$this->settingService->get('starcomms_api_key', '');
    }

    public function getPresenceSource(): string
    {
        $src = (string)$this->settingService->get('starcomms_presence_source', 'starcomms');
        return in_array($src, ['discord', 'starcomms'], true) ? $src : 'starcomms';
    }

    public function getNetSafetyDelayHours(): float
    {
        return (float)$this->settingService->get('starcomms_net_safety_delay_hours', '2');
    }

    /**
     * Star Comms is active for net generation when enabled, a shard URL and
     * API key are all configured.
     */
    public function isNetGenerationActive(): bool
    {
        return $this->isEnabled()
            && $this->getShardUrl() !== ''
            && $this->getApiKey() !== '';
    }

    /**
     * Star Comms is used as the presence source (cron monitoring) when the
     * admin explicitly selected ``starcomms``.
     */
    public function isPresenceMonitoringActive(): bool
    {
        return $this->isNetGenerationActive() && $this->getPresenceSource() === 'starcomms';
    }

    // ── API operations ───────────────────────────────────────────────

    /**
     * Smoke-test the connection.  Calls ``GET /status`` (read:status).
     *
     * @return array{ok: bool, message: string, status?: array, scopes?: array}
     */
    public function testConnection(): array
    {
        if ($this->getShardUrl() === '' || $this->getApiKey() === '') {
            return ['ok' => false, 'message' => 'starcomms.test.missing_config'];
        }

        try {
            $response = $this->request('GET', '/api/v1/status');
            return [
                'ok'      => true,
                'message'  => 'starcomms.test.ok',
                'status'   => $response ?? [],
            ];
        } catch (\Throwable $e) {
            return [
                'ok'     => false,
                'message' => 'starcomms.test.failed',
                'error'   => $e->getMessage(),
            ];
        }
    }

    /**
     * Create a net (channel) and return its durable ``netUid``.
     *
     * @param string $name  Channel display name (e.g. squad name).
     * @return string|null  netUid on success, null on failure.
     */
    public function createNet(string $name): ?string
    {
        try {
            $data = $this->request('POST', '/api/v1/nets', ['name' => $name]);
            // Star Comms returns the new net with a ``uid`` field.
            return $data['uid'] ?? ($data['netUid'] ?? null);
        } catch (\Throwable $e) {
            error_log("[StarComms] createNet({$name}) failed: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Assign (or unassign) a set of Discord users to a net.
     *
     * @param string  $netUid
     * @param array<int,string> $discordIds  Discord snowflakes.
     * @param string  $action ``assign`` or ``unassign``.
     * @return bool
     */
    public function bulkAssignments(string $netUid, array $discordIds, string $action = 'assign'): bool
    {
        if (empty($discordIds)) {
            return true;
        }

        $assignments = array_map(
            fn($id) => ['userId' => (string)$id, 'netUid' => $netUid, 'action' => $action],
            array_values($discordIds)
        );

        try {
            $this->request('POST', '/api/v1/assignments/bulk', ['assignments' => $assignments]);
            return true;
        } catch (\Throwable $e) {
            error_log("[StarComms] bulkAssignments({$netUid}, {$action}, " . count($discordIds) . " users) failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Archive (remove) an active net.
     *
     * @param string $netUid
     * @return bool
     */
    public function archiveNet(string $netUid): bool
    {
        if ($netUid === '') {
            return false;
        }

        try {
            $this->request('POST', '/api/v1/nets/remove', ['netUid' => $netUid]);
            return true;
        } catch (\Throwable $e) {
            error_log("[StarComms] archiveNet({$netUid}) failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Fetch the roster of connected users.  Requires ``read:roster`` scope.
     *
     * The roster is a list of entries; each entry has at least a ``userId``
     * (Discord snowflake) and a ``netUid`` (the net the user is connected
     * to).  The exact field names are verified at runtime — common variants
     * (``userId`` / ``discordId`` / ``id``) are normalised.
     *
     * @return array<int,array{userId: string, netUid: string}>|null
     */
    public function getRoster(): ?array
    {
        if ($this->rosterCache !== null) {
            return $this->rosterCache;
        }

        try {
            $data = $this->request('GET', '/api/v1/roster');
            $raw  = $data['roster'] ?? ($data['members'] ?? ($data['data'] ?? $data));
            if (!is_array($raw)) {
                $raw = [];
            }
            $roster = [];
            foreach ($raw as $entry) {
                $userId = (string)($entry['userId'] ?? $entry['discordId'] ?? $entry['id'] ?? '');
                $netUid = (string)($entry['netUid'] ?? $entry['net'] ?? '');
                if ($userId !== '' && $netUid !== '') {
                    $roster[] = ['userId' => $userId, 'netUid' => $netUid];
                }
            }
            $this->rosterCache = $roster;
            return $roster;
        } catch (\Throwable $e) {
            error_log('[StarComms] getRoster() failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Return the set of Discord user IDs currently connected to a net.
     *
     * @param string $netUid
     * @return array<int,string>
     */
    public function getNetRoster(string $netUid): array
    {
        $roster = $this->getRoster();
        if ($roster === null) {
            return [];
        }
        $ids = [];
        foreach ($roster as $entry) {
            if ($entry['netUid'] === $netUid) {
                $ids[] = $entry['userId'];
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Check whether a net has any connected users.
     */
    public function isNetEmpty(string $netUid): bool
    {
        return count($this->getNetRoster($netUid)) === 0;
    }

    // ── Internal ─────────────────────────────────────────────────────

    /**
     * Perform an authenticated request to the Star Comms API.
     *
     * @param string $method  HTTP method (GET/POST/DELETE).
     * @param string $path    Path relative to the shard root (e.g. ``/api/v1/status``).
     * @param array|null $body  JSON body for POST requests.
     * @return array  Decoded JSON response.
     * @throws \RuntimeException  On network/HTTP errors.
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $url = $this->getShardUrl() . $path;
        $options = [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->getApiKey(),
                'Accept'        => 'application/json',
            ],
        ];
        if ($body !== null) {
            $options['headers']['Content-Type'] = 'application/json';
            $options['json'] = $body;
        }

        try {
            $response = $this->client->request($method, $url, $options);
            $decoded = json_decode((string)$response->getBody(), true);
            return is_array($decoded) ? $decoded : [];
        } catch (RequestException $e) {
            $msg = $e->getMessage();
            if ($e->hasResponse()) {
                $msg .= ' — ' . (string)$e->getResponse()->getBody();
            }
            throw new \RuntimeException($msg, 0, $e);
        }
    }
}