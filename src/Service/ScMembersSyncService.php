<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Service\StarCitizenService;
use PDO;

/**
 * Syncs the Star Citizen org member roster into the local organization_members table.
 *
 * The roster is fetched via StarCitizenService::fetchOrganizationMembers()
 * (SC API endpoint: GET /v1/live/organization_members/{SID}).
 *
 * Each member row is linked to a website user via users.sc_handle → organization_members.handle.
 */
class ScMembersSyncService
{
    private PDO $db;
    private StarCitizenService $starCitizenService;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
        $this->starCitizenService = new StarCitizenService();
    }

    /**
     * Fetch the full org roster from the SC API and upsert all rows.
     * Re-links user_id for any users whose sc_handle matches a member handle.
     *
     * @return int Number of members synced (0 on failure).
     */
    public function syncAll(): int
    {
        $members = $this->starCitizenService->fetchOrganizationMembers();
        if ($members === null) {
            return 0;
        }

        $count = 0;
        foreach ($members as $member) {
            $this->upsertMember($member);
            $count++;
        }

        // Re-link user_id for all matching handles
        $this->relinkAllUsers();

        return $count;
    }

    /**
     * Upsert a single member row from SC API data.
     *
     * @param array $memberData {display, handle, image, rank, roles: [...], stars}
     */
    public function upsertMember(array $memberData): void
    {
        $handle  = (string)($memberData['handle'] ?? '');
        $display = (string)($memberData['display'] ?? '');
        $image   = (string)($memberData['image'] ?? '');
        $rank    = (string)($memberData['rank'] ?? '');
        $roles   = $memberData['roles'] ?? [];
        $stars   = (int)($memberData['stars'] ?? 0);

        if ($handle === '') {
            return;
        }

        $rolesJson = json_encode(array_values((array)$roles));

        $stmt = $this->db->prepare("
            INSERT INTO organization_members (handle, display, image, rank, roles, stars, last_synced)
            VALUES (?, ?, ?, ?, ?::jsonb, ?, NOW())
            ON CONFLICT (handle) DO UPDATE SET
                display     = EXCLUDED.display,
                image       = EXCLUDED.image,
                rank        = EXCLUDED.rank,
                roles       = EXCLUDED.roles,
                stars       = EXCLUDED.stars,
                last_synced = NOW()
        ");
        $stmt->execute([$handle, $display, $image, $rank, $rolesJson, $stars]);
    }

    /**
     * Re-link user_id for ALL organization_members rows based on users.sc_handle.
     * Called after every full sync and after individual handle saves.
     */
    public function relinkAllUsers(): void
    {
        $this->db->exec("
            UPDATE organization_members
            SET user_id = u.id
            FROM users u
            WHERE u.sc_handle IS NOT NULL
              AND u.sc_handle = organization_members.handle
        ");
        // Unlink rows where the linked user no longer has a matching handle
        $this->db->exec("
            UPDATE organization_members
            SET user_id = NULL
            WHERE user_id IS NOT NULL
              AND user_id NOT IN (
                  SELECT u.id FROM users u
                  WHERE u.sc_handle = organization_members.handle
                    AND u.sc_handle IS NOT NULL
              )
        ");
    }

    /**
     * Link a single user to their organization_members row (by sc_handle).
     * Called when a user saves or refreshes their handle.
     */
    public function relinkUser(int $userId): void
    {
        $stmt = $this->db->prepare("
            UPDATE organization_members
            SET user_id = ?
            WHERE handle = (SELECT sc_handle FROM users WHERE id = ?)
        ");
        $stmt->execute([$userId, $userId]);

        // Unlink any other rows that were previously linked to this user
        $stmt = $this->db->prepare("
            UPDATE organization_members
            SET user_id = NULL
            WHERE user_id = ?
              AND handle <> (SELECT sc_handle FROM users WHERE id = ?)
        ");
        $stmt->execute([$userId, $userId]);
    }

    /**
     * Find a single member in the local table by handle.
     *
     * @return array|null Row data or null if not found.
     */
    public function findByHandle(string $handle): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM organization_members WHERE handle = ?");
        $stmt->execute([$handle]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Find the linked member for a given user ID.
     *
     * @return array|null Row data or null if not linked.
     */
    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM organization_members WHERE user_id = ?");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Get all handles from the local table (for autocomplete datalist).
     *
     * @return string[] Array of handle strings.
     */
    public function getAllHandles(): array
    {
        $stmt = $this->db->query("SELECT handle FROM organization_members ORDER BY handle ASC");
        $handles = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $handles[] = $row['handle'];
        }
        return $handles;
    }

    /**
     * Refresh a single user's handle data: fetch the full roster from the API,
     * upsert the matching member (if found), and re-link the user.
     *
     * @return array|null The member data if found, null if handle not in roster or API failed.
     */
    public function refreshUserHandle(int $userId): ?array
    {
        // Get the user's current handle
        $stmt = $this->db->prepare("SELECT sc_handle FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $handle = $stmt->fetchColumn();
        if (!$handle) {
            return null;
        }

        // Try local table first
        $member = $this->findByHandle($handle);
        if ($member) {
            $this->relinkUser($userId);
            return $member;
        }

        // Not in local table — fetch from API and search
        $members = $this->starCitizenService->fetchOrganizationMembers();
        if ($members === null) {
            return null;
        }

        foreach ($members as $m) {
            if (strcasecmp((string)($m['handle'] ?? ''), $handle) === 0) {
                $this->upsertMember($m);
                $this->relinkUser($userId);
                return $this->findByHandle($handle);
            }
        }

        // Handle not found in roster — ensure user is unlinked
        $stmt = $this->db->prepare("UPDATE organization_members SET user_id = NULL WHERE user_id = ?");
        $stmt->execute([$userId]);

        return null;
    }

    /**
     * Resolve the Star Citizen in-game handle for a user with fallback.
     *
     * Resolution order:
     * 1. organization_members.handle (linked via user_id) — the authoritative source.
     * 2. users.sc_handle — the user's manually declared handle, used as fallback
     *    when no organization_members row is linked OR the member handle is "REDACTED"
     *    (the SC API hides handles for some members).
     *
     * @param int $userId The website user id
     * @return string|null The resolved handle, or null if neither source has a value.
     */
    public function resolveHandle(int $userId): ?string
    {
        // 1. Try organization_members (the authoritative linked roster)
        $member = $this->findByUserId($userId);
        if ($member !== null) {
            $handle = trim((string)($member['handle'] ?? ''));
            if ($handle !== '' && strcasecmp($handle, 'REDACTED') !== 0) {
                return $handle;
            }
        }

        // 2. Fallback: users.sc_handle (manually declared handle)
        $stmt = $this->db->prepare("SELECT sc_handle FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $fallback = $stmt->fetchColumn();
        if ($fallback !== false && $fallback !== null) {
            $fallback = trim((string)$fallback);
            if ($fallback !== '' && strcasecmp($fallback, 'REDACTED') !== 0) {
                return $fallback;
            }
        }

        return null;
    }
}