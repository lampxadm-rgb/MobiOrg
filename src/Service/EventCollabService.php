<?php

declare(strict_types=1);

namespace App\Service;

/**
 * EventCollabService — HTTP client for the portal event sharing API.
 *
 * Extends the CollabClientService pattern to provide event-specific
 * collaboration endpoints (share, accept, decline, withdraw, participant
 * sync, Star Comms relay member exchange).
 *
 * All methods return decoded JSON arrays or null/[] on failure. They never
 * throw — callers check the return value and degrade gracefully.
 *
 * Uses the same REGISTRY_URL + REGISTRY_API_KEY as CollabClientService.
 * The container's org id is resolved via CollabClientService::getOrgId().
 */
class EventCollabService
{
    private ?CollabClientService $collabClient = null;
    private ?int $orgId = null;

    /**
     * Lazy-get the CollabClientService (shared transport + org resolution).
     */
    private function client(): CollabClientService
    {
        return $this->collabClient ??= new CollabClientService();
    }

    /**
     * Get this container's portal org id (cached).
     */
    private function orgId(): ?int
    {
        if ($this->orgId !== null) {
            return $this->orgId;
        }
        return $this->orgId = $this->client()->getOrgId();
    }

    /**
     * Get this container's portal org id (for use by controllers).
     */
    public function getOrgIdForHost(): ?int
    {
        return $this->orgId();
    }

    // -------------------------------------------------------------------------
    // Event Shares — Outgoing (sender)
    // -------------------------------------------------------------------------

    /**
     * Create an event share (targeted or broadcast).
     *
     * @param array $toOrgIds Target org ids (empty = broadcast)
     * @param array $eventData Event snapshot JSONB
     * @param string $message Optional message
     * @param bool $starcommsAvailable Whether sender has Star Comms Premium
     * @param int|null $starcommsHostOrgId Host org id if sender is host
     * @param string|null $starcommsHostOrgName Host org name
     * @param string $originalEventRef Sender's event reference (e.g. "event:42")
     * @return array|null Response with created shares
     */
    public function createEventShare(
        array $toOrgIds,
        array $eventData,
        string $message = '',
        bool $starcommsAvailable = false,
        ?int $starcommsHostOrgId = null,
        ?string $starcommsHostOrgName = null,
        string $originalEventRef = ''
    ): ?array {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/share', [
            'from_org_id'              => $orgId,
            'to_org_ids'               => $toOrgIds,
            'event_data'               => $eventData,
            'message'                  => $message,
            'starcomms_available'      => $starcommsAvailable,
            'starcomms_host_org_id'    => $starcommsHostOrgId,
            'starcomms_host_org_name'  => $starcommsHostOrgName,
            'original_event_ref'       => $originalEventRef,
        ], 15);
    }

    /**
     * Update event_data snapshot for a share (metadata sync on edit).
     */
    public function updateEventShareData(int $shareId, array $eventData): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/' . $shareId . '/update-data', [
            'org_id'     => $orgId,
            'event_data' => $eventData,
        ], 15);
    }

    /**
     * Cancel an outgoing event share.
     */
    public function cancelEventShare(int $shareId): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/' . $shareId . '/cancel', [
            'org_id' => $orgId,
        ]);
    }

    /**
     * Cancel a specific targeted share for a single recipient org (granular).
     *
     * @param int $shareId The share row to cancel
     * @param int $toOrgId The recipient org id
     */
    public function cancelEventShareForOrg(int $shareId, int $toOrgId): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/' . $shareId . '/cancel-org', [
            'from_org_id' => $orgId,
            'to_org_id'   => $toOrgId,
        ]);
    }

    /**
     * Get all active shares for an event (by original_event_ref).
     *
     * Returns {shares: [...]} with responses attached, or null on failure.
     * Used by the share modal to show the current sharing state.
     *
     * @param string $originalEventRef The event reference (e.g. "event:42")
     */
    public function getEventSharesForEvent(string $originalEventRef): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        $query = '?original_event_ref=' . urlencode($originalEventRef);
        return $this->get('/collab/events/by-event/' . $orgId . $query);
    }

    // -------------------------------------------------------------------------
    // Event Shares — Incoming (recipient)
    // -------------------------------------------------------------------------

    /**
     * List incoming event shares.
     *
     * @param bool $markNotified If true, atomically mark as notified
     * @return array|null Response with 'shares' array
     */
    public function listIncomingEventShares(bool $markNotified = false): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        $query = $markNotified ? '?mark_notified=1' : '';
        return $this->get('/collab/events/incoming/' . $orgId . $query);
    }

    /**
     * List outgoing event shares (with responses + participants).
     */
    public function listOutgoingEventShares(): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->get('/collab/events/outgoing/' . $orgId);
    }

    /**
     * Count pending (unnotified) incoming event shares.
     */
    public function countPendingEventShares(): int
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return 0;
        }
        $result = $this->get('/collab/events/count/' . $orgId);
        return $result['count'] ?? 0;
    }

    /**
     * List incoming event shares already accepted by this org (with local_event_ref).
     *
     * @return array|null Response with 'shares' array, or null on failure.
     */
    public function listAcceptedIncomingShares(): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->get('/collab/events/accepted/' . $orgId);
    }

    /**
     * Get full event share detail (share + participants) for a share.
     *
     * Returns {share: {...}, participants: [...]} or null on failure.
     * Used by the event page to render cross-org participant info.
     */
    public function getEventShareDetail(int $shareId): ?array
    {
        return $this->get('/collab/events/' . $shareId);
    }

    /**
     * Update the local_event_ref on an accepted response (post-create backfill).
     */
    public function updateEventShareLocalRef(int $shareId, string $localEventRef): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/' . $shareId . '/local-ref', [
            'org_id'          => $orgId,
            'local_event_ref' => $localEventRef,
        ]);
    }

    /**
     * Accept an incoming event share.
     *
     * @return array|null Response with 'event_data' for local event creation
     */
    public function acceptEventShare(int $shareId, string $categoryName, string $localEventRef): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/' . $shareId . '/accept', [
            'org_id'          => $orgId,
            'category_name'   => $categoryName,
            'local_event_ref' => $localEventRef,
        ], 15);
    }

    /**
     * Decline an incoming event share.
     */
    public function declineEventShare(int $shareId, string $message = ''): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/' . $shareId . '/decline', [
            'org_id'  => $orgId,
            'message' => $message,
        ]);
    }

    /**
     * Withdraw from an accepted event share (recipient cancels their copy).
     */
    public function withdrawEventShare(int $shareId): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/' . $shareId . '/withdraw', [
            'org_id' => $orgId,
        ]);
    }

    // -------------------------------------------------------------------------
    // Participant counts
    // -------------------------------------------------------------------------

    /**
     * Push this org's participant count (+ vehicle list) for a share.
     *
     * @param array $vehicleList Display-only [{vehicle_name, count}] — no user info.
     */
    public function updateParticipants(int $shareId, int $count, array $vehicleList = []): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/' . $shareId . '/participants', [
            'org_id'       => $orgId,
            'count'        => $count,
            'vehicle_list' => array_values($vehicleList),
        ]);
    }

    /**
     * Get all orgs' participant counts for a share.
     */
    public function getEventShareParticipants(int $shareId): ?array
    {
        return $this->get('/collab/events/' . $shareId . '/participants');
    }

    // -------------------------------------------------------------------------
    // Star Comms relay
    // -------------------------------------------------------------------------

    /**
     * Push this org's squad structure (with leader info) for Star Comms relay.
     *
     * @param array $squads [{squad_name, members: [discord_ids], leader_discord_id}]
     */
    public function pushStarCommsMembers(int $shareId, array $squads): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/' . $shareId . '/starcomms-members', [
            'org_id' => $orgId,
            'squads' => $squads,
        ]);
    }

    /**
     * Get all partner orgs' squad structures for Star Comms relay.
     * Excludes this org (the host).
     *
     * @return array|null Response with 'members' array
     */
    public function getStarCommsMembers(int $shareId): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->get('/collab/events/' . $shareId . '/starcomms-members?exclude=' . $orgId);
    }

    /**
     * Push launcher URLs for a partner org to the portal (host-side).
     *
     * The host mints Star Comms URI launch links per partner net and pushes
     * them here so the partner can fetch and display "Join Star Comms" links.
     * Each launcher entry now includes a direct ``starcomms://`` protocol URI
     * (``direct_uri``) that opens the desktop client immediately, plus the web
     * launcher page URL (``launcher_url``) as a fallback.
     *
     * @param int   $partnerOrgId  The partner org receiving the links.
     * @param array $urls          [{squad_name, launcher_url, direct_uri, net_name}]
     */
    public function pushStarCommsLaunchers(int $shareId, int $partnerOrgId, array $urls): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/' . $shareId . '/starcomms-launchers', [
            'org_id'        => $orgId,        // the host pushing
            'partner_org_id' => $partnerOrgId, // the partner receiving
            'launchers'     => array_values($urls),
        ], 10);
    }

    /**
     * Get launcher URLs for this org from the portal (partner-side).
     *
     * Returns the launcher URLs that the host minted for this org's relay nets.
     *
     * @return array|null Response with 'launchers' array
     */
    public function getStarCommsLaunchers(int $shareId): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->get('/collab/events/' . $shareId . '/starcomms-launchers?org_id=' . $orgId);
    }

    /**
     * Claim Star Comms hosting for an event share.
     */
    public function claimStarCommsHost(int $shareId): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/' . $shareId . '/claim-starcomms-host', [
            'org_id' => $orgId,
        ]);
    }

    /**
     * Release Star Comms hosting for an event share (internal — called by the
     * host container when Premium is dropped, after archiving relay nets).
     * Only succeeds if the caller is the current host.
     */
    public function releaseStarCommsHost(int $shareId): ?array
    {
        $orgId = $this->orgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/events/' . $shareId . '/release-starcomms-host', [
            'org_id' => $orgId,
        ]);
    }

    // -------------------------------------------------------------------------
    // HTTP helpers (cURL — mirrors CollabClientService but with configurable timeout)
    // -------------------------------------------------------------------------

    private function registryUrl(): string
    {
        return rtrim($_ENV['REGISTRY_URL'] ?? '', '/');
    }

    private function apiKey(): string
    {
        return $_ENV['REGISTRY_API_KEY'] ?? '';
    }

    private function get(string $path): ?array
    {
        return $this->request('GET', $path, null, 5);
    }

    private function post(string $path, array $body, int $timeout = 5): ?array
    {
        return $this->request('POST', $path, $body, $timeout);
    }

    /**
     * Perform an HTTP request to the portal registry event sharing API.
     * Returns the decoded JSON array, or null on failure. Never throws.
     */
    private function request(string $method, string $path, ?array $body, int $timeout): ?array
    {
        $url = $this->registryUrl() . $path;
        if ($url === $path) {
            return null;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }

        $headers = [
            'Accept: application/json',
            'X-REGISTRY-KEY: ' . $this->apiKey(),
        ];

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            $payload = $body !== null ? json_encode($body) : '';
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            $headers[] = 'Content-Type: application/json';
        }

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            // For 4xx client errors, return the decoded error body so callers
            // can display specific error messages (e.g. "already broadcast").
            if ($httpCode >= 400 && $httpCode < 500 && $response !== false) {
                $decoded = json_decode((string)$response, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
            return null;
        }

        $decoded = json_decode((string)$response, true);
        return is_array($decoded) ? $decoded : null;
    }
}