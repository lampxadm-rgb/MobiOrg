<?php

declare(strict_types=1);

namespace App\Service;

/**
 * CollabClientService — HTTP client for the portal collaboration API.
 *
 * Each org container calls the portal's /api/registry/collab/* endpoints over
 * the internal dsc-net network (Docker gateway, port 82). Authentication uses
 * the shared X-REGISTRY-KEY header (identical to the existing SSO token
 * consume flow in DiscordService).
 *
 * The container's own org id is resolved from the portal by slug (ORG_SLUG
 * env var) and cached for the request lifetime. No IP addresses or container
 * connection details are ever sent or received — only org ids, slugs, names.
 *
 * All methods return decoded JSON arrays or null/[] on failure. They never
 * throw — callers check the return value and degrade gracefully.
 */
class CollabClientService
{
    private ?array $cachedOrgId = null;

    /**
     * Base portal registry URL (e.g. http://172.18.0.1:82/api/registry).
     */
    private function registryUrl(): string
    {
        return rtrim($_ENV['REGISTRY_URL'] ?? '', '/');
    }

    /**
     * The shared registry API key.
     */
    private function apiKey(): string
    {
        return $_ENV['REGISTRY_API_KEY'] ?? '';
    }

    /**
     * This container's org slug for collaboration purposes.
     *
     * Uses DEV_ORG_SLUG if set (for dev sites that share ORG_SLUG with a
     * production container but have a separate portal registration), otherwise
     * falls back to ORG_SLUG.
     */
    private function orgSlug(): string
    {
        return $_ENV['DEV_ORG_SLUG'] ?? $_ENV['ORG_SLUG'] ?? '';
    }

    /**
     * Resolve the portal org id for this container's slug.
     * Returns null if the portal is unreachable or the slug is not found.
     * Cached for the request lifetime.
     */
    public function getOrgId(): ?int
    {
        if ($this->cachedOrgId !== null) {
            return $this->cachedOrgId['id'] ?? null;
        }

        $slug = $this->orgSlug();
        if ($slug === '' || $this->apiKey() === '') {
            $this->cachedOrgId = ['id' => null];
            return null;
        }

        // The registry API exposes GET /api/registry/org/{guild_id} but we
        // need to resolve by slug. The collab endpoints accept the org id
        // which we resolve via the dedicated resolve endpoint. For now we
        // use the discovery endpoint with id=0 which would fail; instead we
        // query the count endpoint which is lightweight and returns 200 for
        // any valid org. The simplest reliable path: the portal stores org ids
        // but does not expose a slug→id lookup in the registry API.
        // We resolve the org id by calling the settings endpoint with a
        // dummy id and checking the error — not ideal. Instead, we add a
        // lightweight resolve by slug: GET /api/registry/collab/resolve/{slug}
        // is NOT defined, so we use a different approach: the container knows
        // its own ORG_SLUG and the portal's OrgService::getOrgBySlug can be
        // exposed. For now, we resolve via the existing registry routing
        // endpoint which maps guild_id → org, but we don't have guild_id here.
        //
        // Simplest solution: the portal's collab controller should resolve
        // the org from the slug. We add a resolve-by-slug endpoint. For now,
        // since this is the client, we call it.
        $result = $this->get('/collab/resolve/' . rawurlencode($slug));
        if ($result !== null && isset($result['org_id'])) {
            $this->cachedOrgId = ['id' => (int)$result['org_id']];
            return $this->cachedOrgId['id'];
        }

        $this->cachedOrgId = ['id' => null];
        return null;
    }

    // -------------------------------------------------------------------------
    // Settings
    // -------------------------------------------------------------------------

    public function getSettings(): ?array
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return null;
        }
        return $this->get('/collab/settings/' . $orgId);
    }

    public function updateSettings(array $settings): ?array
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/settings/' . $orgId, $settings);
    }

    // -------------------------------------------------------------------------
    // Discovery
    // -------------------------------------------------------------------------

    public function discovery(): ?array
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return null;
        }
        return $this->get('/collab/discovery/' . $orgId);
    }

    // -------------------------------------------------------------------------
    // Friends
    // -------------------------------------------------------------------------

    public function listFriends(): ?array
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return null;
        }
        return $this->get('/collab/friends/' . $orgId);
    }

    /**
     * List orgs available to invite as a friend.
     *
     * Portal-side filter: visibility IN ('open', 'friends_only') AND not
     * already in the current org's friend list (any direction, any status).
     * Returns ['orgs' => [{id, slug, name}, ...]] or null on failure.
     */
    public function invitableOrgs(): ?array
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return null;
        }
        return $this->get('/collab/friends/' . $orgId . '/invitable');
    }

    public function inviteFriendBySlug(string $slug): ?array
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/friends/' . $orgId, ['friend_slug' => $slug]);
    }

    public function respondToInvitation(int $friendOrgId, string $action): ?array
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/friends/' . $orgId . '/respond', [
            'friend_org_id' => $friendOrgId,
            'action' => $action,
        ]);
    }

    public function removeFriend(int $friendOrgId): ?array
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/friends/' . $orgId . '/' . $friendOrgId . '/remove', []);
    }

    // -------------------------------------------------------------------------
    // Requests
    // -------------------------------------------------------------------------

    public function createRequest(array $data): ?array
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return null;
        }
        $data['from_org_id'] = $orgId;
        return $this->post('/collab/requests', $data);
    }

    public function listIncomingRequests(bool $markNotified = false): ?array
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return null;
        }
        $query = $markNotified ? '?mark_notified=1' : '';
        return $this->get('/collab/requests/incoming/' . $orgId . $query);
    }

    public function listOutgoingRequests(): ?array
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return null;
        }
        return $this->get('/collab/requests/outgoing/' . $orgId);
    }

    public function countPendingRequests(): int
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return 0;
        }
        $result = $this->get('/collab/requests/count/' . $orgId);
        return $result['count'] ?? 0;
    }

    public function respondToRequest(int $requestId, string $response, string $message = ''): ?array
    {
        $orgId = $this->getOrgId();
        if ($orgId === null) {
            return null;
        }
        return $this->post('/collab/requests/' . $requestId . '/respond', [
            'org_id' => $orgId,
            'response' => $response,
            'message' => $message,
        ]);
    }

    // -------------------------------------------------------------------------
    // HTTP helpers (cURL)
    // -------------------------------------------------------------------------

    /**
     * GET request to the portal collab API.
     */
    private function get(string $path): ?array
    {
        return $this->request('GET', $path, null);
    }

    /**
     * POST request to the portal collab API.
     */
    private function post(string $path, array $body): ?array
    {
        return $this->request('POST', $path, $body);
    }

    /**
     * Perform an HTTP request to the portal registry collab API.
     *
     * Returns the decoded JSON array, or null on failure (timeout, non-2xx,
     * invalid JSON). Never throws.
     */
    private function request(string $method, string $path, ?array $body): ?array
    {
        $url = $this->registryUrl() . $path;
        if ($url === $path) {
            // REGISTRY_URL not configured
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
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            return null;
        }

        $decoded = json_decode((string)$response, true);
        return is_array($decoded) ? $decoded : null;
    }
}