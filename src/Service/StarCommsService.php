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

    /** @var array|null Cached archived nets list (with TTL). */
    private ?array $archivedNetsCache = null;

    /** @var int Timestamp when archivedNetsCache expires. */
    private int $archivedNetsCacheExpiry = 0;

    /** TTL for the archived nets cache, in seconds. */
    private const ARCHIVED_NETS_CACHE_TTL = 60;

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

    /**
     * The durable UID of the permanent "Squad Leaders" net (reused across
     * all events, never archived). Stored in system_settings so it survives
     * container restarts. Created lazily by EventSquadService::ensureLeaderNet().
     */
    public function getLeaderNetUid(): string
    {
        return (string)$this->settingService->get('starcomms_leader_net_uid', '');
    }

    public function setLeaderNetUid(string $uid): void
    {
        $this->settingService->set('starcomms_leader_net_uid', $uid);
    }

    /**
     * Display name for the leader net (default "Squad Leaders").
     * Configurable in /admin/starcomms.
     */
    public function getLeaderNetName(): string
    {
        $name = (string)$this->settingService->get('starcomms_leader_net_name', '');
        return $name !== '' ? $name : 'Squad Leaders';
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
            $scopes   = $response['scopes'] ?? ($response['keyScopes'] ?? null);
            $missing  = [];
            if (is_array($scopes)) {
                // Core scopes required for event net generation + relay
                $required = ['write:nets', 'write:assignments', 'write:archive'];
                // Optional scopes for URI Links (guest connection shortcuts)
                $optionalUri = ['write:uri', 'write:uri:org-link', 'read:uri', 'manage:uri'];
                foreach ($required as $scope) {
                    if (!in_array($scope, $scopes, true)) {
                        $missing[] = $scope;
                    }
                }
                foreach ($optionalUri as $scope) {
                    if (!in_array($scope, $scopes, true)) {
                        $missing[] = $scope;
                    }
                }
            }
            return [
                'ok'       => true,
                'message'  => empty($missing) ? 'starcomms.test.ok' : 'starcomms.test.ok_missing_scopes',
                'status'   => $response ?? [],
                'scopes'   => $scopes,
                'missing_scopes' => $missing,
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
     * Enable the "Org Link" feature on the shard (required before creating
     * URI launch links with action ``join:org-link`` for cross-org relay).
     *
     * Calls ``POST /api/v1/features`` with ``{"features":{"orgLink":{"enabled":true}}}``.
     * Requires the ``manage:features`` scope. Returns true on success.
     */
    public function enableOrgLink(): bool
    {
        try {
            $this->request('POST', '/api/v1/features', [
                'features' => ['orgLink' => ['enabled' => true]],
            ]);
            return true;
        } catch (\Throwable $e) {
            error_log('[StarComms] enableOrgLink() failed: ' . $e->getMessage());
            return false;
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
     * Check if a net exists on the shard by attempting to rename it to its
     * own name (an idempotent no-op that succeeds only if the net exists).
     *
     * Star Comms does not expose a ``GET /api/v1/nets/{uid}`` endpoint, so
     * we use rename as a probe. If the net was manually deleted from the
     * shard (or archived by another path), the rename returns a 500 error
     * ("No net exists") and this method returns false — allowing callers to
     * recreate the net.
     *
     * @param string $netUid  The net UID to check.
     * @param string $currentName  The expected current name of the net
     *                             (used for the idempotent rename probe).
     * @return bool
     */
    public function netExists(string $netUid, string $currentName = 'probe'): bool
    {
        if ($netUid === '') {
            return false;
        }
        try {
            $this->request('POST', '/api/v1/nets/rename', [
                'netUid' => $netUid,
                'name'   => $currentName,
            ]);
            return true;
        } catch (\Throwable $e) {
            // Net doesn't exist (500 "No net exists") or is the protected
            // Org Link net (500 "cannot be renamed"). Either way, we don't
            // manage it as a relay/event net, so false is correct.
            return false;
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
    /**
     * Fetch the roster of connected users.  Requires ``read:roster`` scope.
     *
     * The Star Comms roster endpoint (``GET /api/v1/roster``) returns
     * ``{"ok": true, "operators": [{userId, displayName, nets: [int,...]}]}``.
     * Each operator's ``nets`` is a list of **numeric net IDs** — not the
     * durable ``netUid`` strings we use elsewhere.  We resolve those IDs to
     * netUid values via the ``/api/v1/status`` endpoint (which exposes the
     * full ``nets`` array with both ``id`` and ``uid``/``netUid`` fields).
     *
     * The returned roster is a flat list of ``{userId, netUid}`` entries
     * (one per operator-net pair).
     *
     * @return array<int,array{userId: string, netUid: string}>|null
     */
    public function getRoster(): ?array
    {
        if ($this->rosterCache !== null) {
            return $this->rosterCache;
        }

        try {
            $data      = $this->request('GET', '/api/v1/roster');
            $operators = $data['operators'] ?? ($data['roster'] ?? ($data['members'] ?? ($data['data'] ?? null)));
            if (!is_array($operators)) {
                $operators = [];
            }

            if (empty($operators)) {
                $this->rosterCache = [];
                return $this->rosterCache;
            }

            // Build numeric-id → netUid map from /api/v1/status.
            $netIdToUid = $this->buildNetIdMap();

            $roster = [];
            foreach ($operators as $op) {
                $userId = (string)($op['userId'] ?? $op['discordId'] ?? $op['id'] ?? '');
                if ($userId === '') {
                    continue;
                }
                $nets = $op['nets'] ?? [];
                if (!is_array($nets)) {
                    $nets = [];
                }
                foreach ($nets as $netRef) {
                    // nets can be numeric IDs (int) or netUid strings.
                    $netRef = (string)$netRef;
                    $netUid = '';
                    if (isset($netIdToUid[$netRef])) {
                        $netUid = $netIdToUid[$netRef];
                    } elseif (str_starts_with($netRef, 'net_')) {
                        // Already a netUid string.
                        $netUid = $netRef;
                    }
                    if ($netUid !== '') {
                        $roster[] = ['userId' => $userId, 'netUid' => $netUid];
                    }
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
     * Build a map of numeric net ID → durable netUid from /api/v1/status.
     *
     * The status endpoint exposes a ``nets`` array where each entry has
     * both ``id`` (int) and ``uid``/``netUid`` (string).  We also include
     * the publicNet entry (``id`` + ``uid``).
     *
     * @return array<string,string>  Map: "12" → "net_emr5aktsr9...".
     */
    private function buildNetIdMap(): array
    {
        $map = [];
        try {
            $status = $this->request('GET', '/api/v1/status');
            $nets   = $status['nets'] ?? [];
            if (is_array($nets)) {
                foreach ($nets as $net) {
                    $id  = (string)($net['id'] ?? '');
                    $uid = (string)($net['uid'] ?? ($net['netUid'] ?? ''));
                    if ($id !== '' && $uid !== '') {
                        $map[$id] = $uid;
                    }
                }
            }
            // Public net is a separate entry.
            $pub = $status['publicNet'] ?? null;
            if (is_array($pub)) {
                $id  = (string)($pub['id'] ?? '');
                $uid = (string)($pub['uid'] ?? ($pub['netUid'] ?? ''));
                if ($id !== '' && $uid !== '') {
                    $map[$id] = $uid;
                }
            }
        } catch (\Throwable $e) {
            error_log('[StarComms] buildNetIdMap() failed: ' . $e->getMessage());
        }
        return $map;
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

    /**
     * All active nets on the shard with their real names.
     *
     * Reads ``/api/v1/status`` (same call used by buildNetIdMap) and returns
     * a uid => name map including the public net. Used by the external-orgs
     * panel to resolve real net names for the assignment dropdown and to
     * validate that a manually-supplied net UID still exists on the shard.
     *
     * @return array<string,string>|null  Map netUid => net name, or null on
     *                                     API failure.
     */
    public function getShardNets(): ?array
    {
        $map = [];
        try {
            $status = $this->request('GET', '/api/v1/status');
            $nets   = $status['nets'] ?? [];
            if (is_array($nets)) {
                foreach ($nets as $net) {
                    $uid  = (string)($net['uid'] ?? ($net['netUid'] ?? ''));
                    $name = (string)($net['name'] ?? '');
                    if ($uid !== '') {
                        $map[$uid] = $name;
                    }
                }
            }
            $pub = $status['publicNet'] ?? null;
            if (is_array($pub)) {
                $uid  = (string)($pub['uid'] ?? ($pub['netUid'] ?? ''));
                $name = (string)($pub['name'] ?? '');
                if ($uid !== '') {
                    $map[$uid] = $name;
                }
            }
            return $map;
        } catch (\Throwable $e) {
            error_log('[StarComms] getShardNets() failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Operators currently connected to the shard (unique by Discord user ID).
     *
     * Used by the external-orgs panel: the host picks the connected external
     * member from a datalist instead of typing a raw snowflake. DisplayName
     * is included when the API provides it, so the datalist can show a
     * human-readable label ("DisplayName (userId)").
     *
     * @return array<int,array{userId: string, displayName: string}>|null
     *     Unique connected operators, or null on API failure.
     */
    public function getRosterOperators(): ?array
    {
        try {
            $data      = $this->request('GET', '/api/v1/roster');
            $operators = $data['operators'] ?? ($data['roster'] ?? ($data['members'] ?? ($data['data'] ?? null)));
            if (!is_array($operators)) {
                $operators = [];
            }

            $seen = [];
            $out  = [];
            foreach ($operators as $op) {
                $userId = (string)($op['userId'] ?? ($op['discordId'] ?? ($op['id'] ?? '')));
                if ($userId === '' || isset($seen[$userId])) {
                    continue;
                }
                $seen[$userId] = true;
                $out[] = [
                    'userId'      => $userId,
                    'displayName' => (string)($op['displayName'] ?? ($op['name'] ?? ($op['username'] ?? ''))),
                ];
            }
            return $out;
        } catch (\Throwable $e) {
            error_log('[StarComms] getRosterOperators() failed: ' . $e->getMessage());
            return null;
        }
    }

    // ── Archive / Restore ────────────────────────────────────────────
    //
    // The Star Comms Archive subsystem (scope write:archive) lets us list
    // archived channels, restore one back to an active net, or update its
    // metadata.  Restoring a net preserves its durable UID and all
    // client-side PTT/config settings — which is why we prefer restore over
    // create-new-with-same-name when reusing squad nets across events.

    /**
     * List locally archived channels (nets that were archived in previous
     * events).  Optional case-insensitive search filter on the channel name.
     *
     * @param string|null $search  Optional name substring to filter by.
     * @return array<int,array{uid: string, name: string}>|null
     *     Normalised list of archived nets, or null on API failure.
     */
    public function listArchivedNets(?string $search = null): ?array
    {
        // Cache the full list (without search filter) to avoid redundant API
        // calls during HTMX partial re-renders (each squad member add/remove
        // re-renders the partial which calls this for the datalist).
        if ($search === null && $this->archivedNetsCache !== null && time() < $this->archivedNetsCacheExpiry) {
            return $this->archivedNetsCache;
        }

        $path = '/api/v1/archive';
        if ($search !== null && $search !== '') {
            $path .= '?search=' . urlencode($search);
        }

        try {
            $data = $this->request('GET', $path);
            $raw  = $data['archive'] ?? ($data['channels'] ?? ($data['data'] ?? $data));
            if (!is_array($raw)) {
                $raw = [];
            }
            $nets = [];
            foreach ($raw as $entry) {
                $uid  = (string)($entry['uid'] ?? ($entry['archiveUid'] ?? $entry['id'] ?? ''));
                $name = (string)($entry['name'] ?? ($entry['channelName'] ?? ''));
                if ($uid !== '' && $name !== '') {
                    $nets[] = ['uid' => $uid, 'name' => $name];
                }
            }
            // Only cache unfiltered requests (search queries bypass cache).
            if ($search === null) {
                $this->archivedNetsCache = $nets;
                $this->archivedNetsCacheExpiry = time() + self::ARCHIVED_NETS_CACHE_TTL;
            }
            return $nets;
        } catch (\Throwable $e) {
            error_log('[StarComms] listArchivedNets() failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get a single archived channel by its UID.
     *
     * @param string $uid  Archive UID.
     * @return array|null  Raw archive entry, or null on failure.
     */
    public function getArchivedNet(string $uid): ?array
    {
        try {
            $data = $this->request('GET', '/api/v1/archive/' . urlencode($uid));
            return is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            error_log("[StarComms] getArchivedNet({$uid}) failed: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Restore an archived net back to active status.
     *
     * On self-hosted shards the restore is immediate and returns the net's
     * durable UID.  On centrally-hosted shards the restore may be
     * "central-approved" (async) — in that case the API may return a
     * pending status instead of a netUid.  The caller should keep the
     * archive UID and retry on the next publish if this happens.
     *
     * @param string $archiveUid  The archive entry UID to restore.
     * @return array{netUid: string|null, pending: bool}
     *     ``netUid`` is the restored net's UID on success; ``pending`` is
     *     true when the restore is awaiting central approval.
     */
    public function restoreNet(string $archiveUid): array
    {
        if ($archiveUid === '') {
            return ['netUid' => null, 'pending' => false];
        }

        try {
            $data = $this->request('POST', '/api/v1/archive/' . urlencode($archiveUid) . '/restore');
            $netUid = (string)($data['netUid'] ?? ($data['uid'] ?? ''));
            $status = (string)($data['status'] ?? ($data['state'] ?? ''));
            $pending = in_array(strtolower($status), ['pending', 'awaiting_approval', 'queued'], true);

            if ($netUid !== '') {
                return ['netUid' => $netUid, 'pending' => false];
            }
            if ($pending) {
                return ['netUid' => null, 'pending' => true];
            }
            // Some shards return the netUid directly in the top-level response
            $fallback = (string)($data['net']['uid'] ?? ($data['net']['netUid'] ?? ''));
            if ($fallback !== '') {
                return ['netUid' => $fallback, 'pending' => false];
            }
            return ['netUid' => null, 'pending' => $pending];
        } catch (\Throwable $e) {
            error_log("[StarComms] restoreNet({$archiveUid}) failed: " . $e->getMessage());
            return ['netUid' => null, 'pending' => false];
        }
    }

    /**
     * Update an archived channel's metadata (name, notes, tags).
     *
     * @param string $uid    Archive UID.
     * @param array  $fields  Keys: name, notes, tags.
     * @return bool
     */
    public function updateArchivedNet(string $uid, array $fields): bool
    {
        try {
            $this->request('POST', '/api/v1/archive/' . urlencode($uid), $fields);
            return true;
        } catch (\Throwable $e) {
            error_log("[StarComms] updateArchivedNet({$uid}) failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete an archived channel entry permanently.
     *
     * @param string $uid  Archive UID.
     * @return bool
     */
    public function deleteArchivedNet(string $uid): bool
    {
        try {
            $this->request('DELETE', '/api/v1/archive/' . urlencode($uid));
            return true;
        } catch (\Throwable $e) {
            error_log("[StarComms] deleteArchivedNet({$uid}) failed: " . $e->getMessage());
            return false;
        }
    }

    // ── Net rename ───────────────────────────────────────────────────

    /**
     * Rename an active net without recreating it.
     *
     * @param string $netUid  The net's durable UID.
     * @param string $name    New display name.
     * @return bool
     */
    public function renameNet(string $netUid, string $name): bool
    {
        if ($netUid === '' || $name === '') {
            return false;
        }
        try {
            $this->request('POST', '/api/v1/nets/rename', ['netUid' => $netUid, 'name' => $name]);
            return true;
        } catch (\Throwable $e) {
            error_log("[StarComms] renameNet({$netUid}, {$name}) failed: " . $e->getMessage());
            return false;
        }
    }

    // ── Temporary assignments ────────────────────────────────────────

    /**
     * Assign a Discord user to a net with an automatic expiry.  The user is
     * auto-unassigned after the TTL expires.  Useful for observers or
     * temporary cross-squad listeners.
     *
     * @param string $userId          Discord snowflake.
     * @param string $netUid          Target net UID.
     * @param int    $expiresMinutes  TTL in minutes.
     * @return bool
     */
    public function temporaryAssignment(string $userId, string $netUid, int $expiresMinutes): bool
    {
        if ($userId === '' || $netUid === '' || $expiresMinutes <= 0) {
            return false;
        }
        try {
            $this->request('POST', '/api/v1/assignments/temporary', [
                'userId'         => $userId,
                'netUid'         => $netUid,
                'expiresMinutes' => $expiresMinutes,
            ]);
            return true;
        } catch (\Throwable $e) {
            error_log("[StarComms] temporaryAssignment({$userId}, {$netUid}, {$expiresMinutes}m) failed: " . $e->getMessage());
            return false;
        }
    }

    // ── Presets ──────────────────────────────────────────────────────
    //
    // Presets snapshot a full configuration of nets + assignments under a
    // name, and can be applied in one call.  Useful for recurring event
    // layouts (e.g. "Standard 4-Squad Op") where the same squad structure
    // is reused frequently.

    /**
     * List all saved presets.
     *
     * @return array<int,array{name: string}>|null
     */
    public function listPresets(): ?array
    {
        try {
            $data = $this->request('GET', '/api/v1/presets');
            $raw  = $data['presets'] ?? ($data['data'] ?? $data);
            if (!is_array($raw)) {
                $raw = [];
            }
            $presets = [];
            foreach ($raw as $entry) {
                $name = (string)($entry['name'] ?? '');
                if ($name !== '') {
                    $presets[] = ['name' => $name];
                }
            }
            return $presets;
        } catch (\Throwable $e) {
            error_log('[StarComms] listPresets() failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Save a preset with the given nets and assignments.
     *
     * @param string $name         Preset name.
     * @param array  $nets         Net definitions.
     * @param array  $assignments  Assignment definitions.
     * @return bool
     */
    public function savePreset(string $name, array $nets, array $assignments): bool
    {
        if ($name === '') {
            return false;
        }
        try {
            $this->request('POST', '/api/v1/presets', [
                'name'        => $name,
                'nets'        => $nets,
                'assignments' => $assignments,
            ]);
            return true;
        } catch (\Throwable $e) {
            error_log("[StarComms] savePreset({$name}) failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Apply a previously saved preset.
     *
     * @param string       $name  Preset name.
     * @param array|null   $opts  Optional apply options.
     * @return bool
     */
    public function applyPreset(string $name, ?array $opts = null): bool
    {
        if ($name === '') {
            return false;
        }
        try {
            $this->request('POST', '/api/v1/presets/' . urlencode($name) . '/apply', $opts);
            return true;
        } catch (\Throwable $e) {
            error_log("[StarComms] applyPreset({$name}) failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Delete a saved preset.
     *
     * @param string $name  Preset name.
     * @return bool
     */
    public function deletePreset(string $name): bool
    {
        if ($name === '') {
            return false;
        }
        try {
            $this->request('DELETE', '/api/v1/presets/' . urlencode($name));
            return true;
        } catch (\Throwable $e) {
            error_log("[StarComms] deletePreset({$name}) failed: " . $e->getMessage());
            return false;
        }
    }

    // ── Rules (role → net) ───────────────────────────────────────────
    //
    // Rules automatically assign users to nets based on their Discord role.
    // This can reduce manual squad management: e.g. all users with the
    // "Pilot" role are auto-assigned to the "Air Support" net.

    /**
     * Get the current role-to-net rules.
     *
     * @return array|null  Raw rules array, or null on failure.
     */
    public function getRules(): ?array
    {
        try {
            $data = $this->request('GET', '/api/v1/rules');
            return $data['rules'] ?? ($data['data'] ?? $data);
        } catch (\Throwable $e) {
            error_log('[StarComms] getRules() failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Replace all role-to-net rules.
     *
     * @param array $rules  Array of rule objects (roleIds, netUid, action).
     * @return bool
     */
    public function setRules(array $rules): bool
    {
        try {
            $this->request('POST', '/api/v1/rules', ['rules' => $rules]);
            return true;
        } catch (\Throwable $e) {
            error_log('[StarComms] setRules() failed: ' . $e->getMessage());
            return false;
        }
    }

    // ── URI Links (launch shortcuts) ────────────────────────────────

    /**
     * List all URI launch links on the shard.
     * Requires ``read:uri`` scope. Returns links without tokens.
     *
     * @return array|null  List of [{id, name, action, ...}] or null on failure.
     */
    public function listUriLinks(): ?array
    {
        try {
            $data = $this->request('GET', '/api/v1/uri-links');
            return $data['links'] ?? ($data['data'] ?? $data);
        } catch (\Throwable $e) {
            error_log('[StarComms] listUriLinks() failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Create a URI launch link (shard-local shortcut that opens ``starcomms://``).
     *
     * The most useful action for cross-org relay guests is ``join:org-link``,
     * which opens the desktop client and connects the user to the shard.
     * The user still logs in / passes normal Discord checks on the shard.
     *
     * Requires ``write:uri`` scope (+ ``write:uri:org-link`` for org-link action).
     *
     * @param string $name    Display name for the link (shown in the launcher).
     * @param string $action  Launch action, e.g. ``join:org-link``.
     * @return array|null  {id, token, ...} or null on failure. Token is shown once.
     */
    public function createUriLink(string $name, string $action = 'join:org-link'): ?array
    {
        try {
            $data = $this->request('POST', '/api/v1/uri-links', [
                'name'   => $name,
                'action' => $action,
            ]);
            // The API returns the created link with a one-time token.
            return is_array($data) ? $data : null;
        } catch (\Throwable $e) {
            error_log('[StarComms] createUriLink() failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Revoke (delete) a URI launch link by id.
     * Requires ``manage:uri`` scope.
     *
     * @param string $linkId  The URI link id (e.g. ``uri_abc``).
     * @return bool
     */
    public function revokeUriLink(string $linkId): bool
    {
        try {
            $this->request('POST', '/api/v1/uri-links/revoke', ['id' => $linkId]);
            return true;
        } catch (\Throwable $e) {
            error_log('[StarComms] revokeUriLink() failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Build the public launcher URL for a URI link.
     *
     * The launcher tries to open the desktop client via the ``starcomms://``
     * protocol and shows install help if the protocol isn't registered.
     *
     * @param string $linkId   The URI link id returned by createUriLink().
     * @param string $token    The one-time token returned by createUriLink().
     * @return string  The full launcher URL.
     */
    public function buildLauncherUrl(string $linkId, string $token): string
    {
        $shard = $this->getShardUrl();
        return 'https://star-comms.org/launch'
            . '?shard=' . urlencode($shard)
            . '&id=' . urlencode($linkId)
            . '&token=' . urlencode($token);
    }

    /**
     * Build the direct ``starcomms://`` protocol URI for a URI link.
     *
     * This opens the desktop client directly (no web intermediary). Used as a
     * fallback when the API response does not include a ``directUri`` field.
     * The browser will prompt the user to allow opening the Star Comms app.
     *
     * @param string $linkId  The URI link id returned by createUriLink().
     * @param string $token   The one-time token returned by createUriLink().
     * @return string  The full ``starcomms://`` URI.
     */
    public function buildDirectUri(string $linkId, string $token): string
    {
        $shard = $this->getShardUrl();
        return 'starcomms://launch'
            . '?shard=' . urlencode($shard)
            . '&id=' . urlencode($linkId)
            . '&token=' . urlencode($token);
    }

    /**
     * Extract the embedded ``starcomms://`` URI from a web launcher URL.
     *
     * The Star Comms API returns a ``launchUrl`` in the form:
     * ``https://star-comms.org/launch?uri=starcomms%3A%2F%2Flaunch%3F...``
     * The actual ``starcomms://`` protocol URI is URL-encoded inside the
     * ``uri`` query parameter. This method extracts and decodes it so the
     * "Join Star Comms" button can invoke the protocol directly.
     *
     * @param string $launcherUrl  The web launcher URL containing ``?uri=...``.
     * @return string|null  The decoded ``starcomms://`` URI, or null if not found.
     */
    public function extractDirectUri(string $launcherUrl): ?string
    {
        $query = parse_url($launcherUrl, PHP_URL_QUERY);
        if ($query === false || $query === null) {
            return null;
        }
        parse_str($query, $params);
        $encoded = $params['uri'] ?? null;
        if ($encoded === null || $encoded === '') {
            return null;
        }
        $decoded = urldecode($encoded);
        // Verify it's a starcomms:// protocol URI
        if (strpos($decoded, 'starcomms://') !== 0) {
            return null;
        }
        return $decoded;
    }

    /**
     * Mint a launcher URL for a relay net (cross-org guest access).
     *
     * Creates a URI link with ``join:org-link`` action and builds the public
     * launcher URL. The link allows partner-org members to open the Star Comms
     * desktop client pointed at this org's shard — the user still logs in via
     * Discord on the shard.
     *
     * Returns ``null`` if the API key lacks the required URI scopes
     * (``write:uri`` + ``write:uri:org-link``) or on any failure — the relay
     * continues to work via Discord-snowflake assignment, just without a
     * convenient launcher link.
     *
     * @param string $netName  Display name for the link (e.g. ``[org-slug] SquadName``).
     * @return array|null  ``['link_id' => string, 'launcher_url' => string]`` or null.
     */
    public function createRelayLauncherLink(string $netName): ?array
    {
        try {
            $link = $this->createUriLink($netName, 'join:org-link');
            if ($link === null) {
                return null;
            }
            // API response: {ok, link: {id, ...}, token, launchUrl, directUri}
            $linkId = $link['link']['id'] ?? ($link['id'] ?? null);
            $token  = $link['token'] ?? null;
            // The direct starcomms:// protocol URI — opens the desktop client
            // directly without going through the web launcher page. Preferred
            // for the "Join Star Comms" button (web launcher is the fallback).
            $directUri = $link['directUri'] ?? null;
            // Prefer the API-provided launchUrl, but validate it — some API
            // responses return the shard/homepage URL instead of the /launch
            // page. Only accept it if it contains the /launch path.
            $launcherUrl = $link['launchUrl'] ?? null;
            if ($launcherUrl !== null && strpos($launcherUrl, '/launch') === false) {
                error_log('[StarComms] createRelayLauncherLink: discarding invalid launchUrl "' . $launcherUrl . '" for "' . $netName . '"');
                $launcherUrl = null;
            }
            if ($linkId === null || $token === null) {
                error_log('[StarComms] createRelayLauncherLink: missing id/token in response for "' . $netName . '"');
                return null;
            }
            // The API wraps the starcomms:// URI inside the /launch?uri= query
            // param of the web launcher URL. Extract it so the button can
            // invoke the protocol directly (more reliable across browsers).
            if ($directUri === null && $launcherUrl !== null) {
                $directUri = $this->extractDirectUri($launcherUrl);
            }
            // Fall back to building the URL ourselves if the API didn't provide it
            if ($launcherUrl === null) {
                $launcherUrl = $this->buildLauncherUrl(strval($linkId), strval($token));
            }
            // If we still don't have a direct starcomms:// URI, build one
            if ($directUri === null) {
                $directUri = $this->buildDirectUri(strval($linkId), strval($token));
            }
            return [
                'link_id'      => strval($linkId),
                'launcher_url' => $launcherUrl,
                'direct_uri'   => strval($directUri),
            ];
        } catch (\Throwable $e) {
            error_log('[StarComms] createRelayLauncherLink() failed for "' . $netName . '": ' . $e->getMessage());
            return null;
        }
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

    // -------------------------------------------------------------------------
    // Org-to-Org Relay (shared event voice comms)
    // -------------------------------------------------------------------------

    /**
     * Assign external (partner org) members to a net.
     * Wrapper around bulkAssignments with relay-specific logging.
     *
     * @param string $netUid
     * @param array<int,string> $discordIds
     * @return bool
     */
    public function assignExternalMembers(string $netUid, array $discordIds): bool
    {
        if (empty($discordIds)) {
            return true;
        }
        $ok = $this->bulkAssignments($netUid, $discordIds, 'assign');
        if ($ok) {
            error_log("[StarComms] Relay: assigned " . count($discordIds) . " external members to net {$netUid}");
        }
        return $ok;
    }

    /**
     * Unassign external (partner org) members from a net.
     *
     * @param string $netUid
     * @param array<int,string> $discordIds
     * @return bool
     */
    public function unassignExternalMembers(string $netUid, array $discordIds): bool
    {
        if (empty($discordIds)) {
            return true;
        }
        $ok = $this->bulkAssignments($netUid, $discordIds, 'unassign');
        if ($ok) {
            error_log("[StarComms] Relay: unassigned " . count($discordIds) . " external members from net {$netUid}");
        }
        return $ok;
    }

    /**
     * Get the Discord IDs currently assigned to a net (for diff computation).
     *
     * @return array<int,string>
     */
    public function getNetAssignments(string $netUid): array
    {
        $roster = $this->getNetRoster($netUid);
        $ids = [];
        foreach ($roster as $entry) {
            $id = $entry['userId'] ?? $entry['discordId'] ?? $entry['id'] ?? null;
            if ($id !== null) {
                $ids[] = (string)$id;
            }
        }
        return $ids;
    }

    /**
     * Sync external members on a net using diff-based logic.
     * Assigns new members, unassigns removed members.
     *
     * @param string $netUid
     * @param array<int,string> $currentAssigned Discord IDs currently on the net
     * @param array<int,string> $desiredAssigned Discord IDs that should be on the net
     * @return array{assigned: array<int,string>, unassigned: array<int,string>}
     */
    public function syncExternalMembers(string $netUid, array $currentAssigned, array $desiredAssigned): array
    {
        $currentSet = array_unique($currentAssigned);
        $desiredSet = array_unique($desiredAssigned);

        $toAssign = array_values(array_diff($desiredSet, $currentSet));
        $toUnassign = array_values(array_diff($currentSet, $desiredSet));

        if (!empty($toAssign)) {
            $this->assignExternalMembers($netUid, $toAssign);
        }
        if (!empty($toUnassign)) {
            $this->unassignExternalMembers($netUid, $toUnassign);
        }

        return ['assigned' => $toAssign, 'unassigned' => $toUnassign];
    }
}