<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Core\Controller;
use App\Service\AuthService;
use App\Service\ScMembersSyncService;
use App\Service\StarCitizenService;

/**
 * AJAX endpoints for Star Citizen handle verification.
 */
class StarCitizenController extends Controller
{
    private AuthService $authService;
    private ScMembersSyncService $syncService;
    private StarCitizenService $starCitizenService;

    public function __construct()
    {
        $this->authService = new AuthService();
        $this->syncService = new ScMembersSyncService();
        $this->starCitizenService = new StarCitizenService();
    }

    /**
     * GET /api/sc/check-handle?handle=...
     *
     * Checks if a Star Citizen handle exists in the org roster.
     * First checks the local organization_members table (fast),
     * then falls back to the SC API if not found locally.
     *
     * Returns JSON:
     *   {found: bool, member: {handle, display, image, rank, roles, stars}|null}
     */
    public function checkHandle(): void
    {
        if (!$this->authService->isAuthenticated()) {
            $this->jsonResponse(['success' => false, 'message' => trans('api.errors.unauthorized')], 401);
            return;
        }

        $handle = trim($this->getQuery('handle', ''));

        if ($handle === '' || !preg_match('/^[a-zA-Z0-9_]{1,64}$/', $handle)) {
            $this->jsonResponse(['found' => false, 'member' => null]);
            return;
        }

        // 1. Check local table first (fast — no API call)
        $member = $this->syncService->findByHandle($handle);
        if ($member) {
            $this->jsonResponse([
                'found'  => true,
                'member' => $this->formatMember($member),
            ]);
            return;
        }

        // 2. Not in local table — fetch from API and search
        $members = $this->starCitizenService->fetchOrganizationMembers();
        if ($members === null) {
            $this->jsonResponse(['found' => false, 'member' => null]);
            return;
        }

        foreach ($members as $m) {
            if (strcasecmp((string)($m['handle'] ?? ''), $handle) === 0) {
                // Found in API — upsert to local table
                $this->syncService->upsertMember($m);
                $fresh = $this->syncService->findByHandle($handle);
                $this->jsonResponse([
                    'found'  => true,
                    'member' => $this->formatMember($fresh ?? $m),
                ]);
                return;
            }
        }

        // 3. Not found anywhere
        $this->jsonResponse(['found' => false, 'member' => null]);
    }

    /**
     * Format a member row (from DB or API) into a consistent JSON structure.
     *
     * @param array $row
     * @return array
     */
    private function formatMember(array $row): array
    {
        return [
            'handle'  => (string)($row['handle'] ?? ''),
            'display' => (string)($row['display'] ?? ''),
            'image'   => (string)($row['image'] ?? ''),
            'rank'    => (string)($row['rank'] ?? ''),
            'roles'   => is_string($row['roles'] ?? null)
                ? json_decode($row['roles'], true) ?: []
                : ($row['roles'] ?? []),
            'stars'   => (int)($row['stars'] ?? 0),
        ];
    }
}