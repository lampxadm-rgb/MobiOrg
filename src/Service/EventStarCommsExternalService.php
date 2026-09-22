<?php
declare(strict_types=1);

namespace App\Service;

use App\Core\Database;

/**
 * Star Comms relay for EXTERNAL (non-portal-registered) orgs.
 *
 * Lets a Premium (shard-hosting) org include organizations that are not
 * registered in the portal in an event's Star Comms relay. The event
 * manager manually registers the external org by Discord guild ID
 * (display-only registry — the bot is not in their server, so no
 * membership verification is possible), shares the shard launcher link by
 * copying it from the panel, and manually assigns the external org's
 * members (Discord user snowflakes) to existing event nets (local squad
 * nets, partner relay nets, leader nets).
 *
 * Design decisions (2026-09-13):
 * - NO nets are created automatically for external orgs — the host decides
 *   which nets they join.
 * - Assignments are flat tracked rows (external_org_id, discord_id,
 *   net_uid) so they can be unassigned and purged on cleanup paths.
 * - No leader flag for external members (the host may still freely assign
 *   them to leader nets via the dropdown).
 * - Works on ANY event with Star Comms active (org Premium + per-event
 *   use_starcomms toggle), not only cross-org shared events.
 * - The launcher link reuses the ``collab_relay_nets`` sentinel row
 *   (partner_org_id = 0, partner_squad_name = '__shard__') so a shared
 *   event's existing shard link is reused instead of minting a duplicate.
 */
class EventStarCommsExternalService
{
    private \PDO $db;
    private ?StarCommsService $starComms = null;

    /** Max external orgs per event (abuse guard). */
    public const MAX_ORGS_PER_EVENT = 10;

    /** Discord snowflake: 15-21 digits. */
    private const SNOWFLAKE_PATTERN = '/^\d{15,21}$/';

    private const RELAY_SHARD_SENTINEL = '__shard__';

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    /**
     * Lazy-load the Star Comms service (only instantiated when needed).
     */
    private function starComms(): StarCommsService
    {
        return $this->starComms ??= new StarCommsService();
    }

    // ── External org registry ─────────────────────────────────────────

    /**
     * All external orgs registered for an event, with their assignments.
     *
     * @return array<int,array>  Rows: [{id, guild_id, org_name, created_at,
     *                            assignments: [{id, discord_id, net_uid, net_name}]}]
     */
    public function getExternalOrgs(int $eventId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, guild_id, org_name, created_at
             FROM event_starcomms_external_orgs
             WHERE event_id = ?
             ORDER BY id ASC'
        );
        $stmt->execute([$eventId]);
        $orgs = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $assignmentsByOrg = $this->getAssignmentsByOrg($eventId);

        $out = [];
        foreach ($orgs as $org) {
            $orgId = (int)$org['id'];
            $out[] = [
                'id'           => $orgId,
                'guild_id'     => (string)$org['guild_id'],
                'org_name'     => (string)$org['org_name'],
                'created_at'   => $org['created_at'],
                'assignments'  => $assignmentsByOrg[$orgId] ?? [],
            ];
        }
        return $out;
    }

    /**
     * Display names of external orgs for an event (read-only badges on the
     * event page, visible to all viewers of the relay info area).
     *
     * @return array<int,string>
     */
    public function getExternalOrgNames(int $eventId): array
    {
        $stmt = $this->db->prepare(
            'SELECT org_name FROM event_starcomms_external_orgs
             WHERE event_id = ? AND org_name <> \'\'
             ORDER BY id ASC'
        );
        $stmt->execute([$eventId]);
        return array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN) ?: []);
    }

    /**
     * Count of external orgs registered for an event.
     */
    public function countExternalOrgs(int $eventId): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM event_starcomms_external_orgs WHERE event_id = ?'
        );
        $stmt->execute([$eventId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Register an external org for an event.
     *
     * @param int    $eventId
     * @param string $guildId  Discord guild ID (snowflake).
     * @param string $name     Display name.
     * @param int    $userId   Creating user (audit).
     * @return array{ok: bool, error?: string, id?: int}
     */
    public function addExternalOrg(int $eventId, string $guildId, string $name, int $userId): array
    {
        $guildId = trim($guildId);
        $name    = trim($name);

        if (!preg_match(self::SNOWFLAKE_PATTERN, $guildId)) {
            return ['ok' => false, 'error' => 'events.external_orgs.errors.invalid_guild_id'];
        }
        if ($name === '' || mb_strlen($name) > 100) {
            return ['ok' => false, 'error' => 'events.external_orgs.errors.invalid_name'];
        }
        if ($this->countExternalOrgs($eventId) >= self::MAX_ORGS_PER_EVENT) {
            return ['ok' => false, 'error' => 'events.external_orgs.errors.limit'];
        }

        $stmt = $this->db->prepare(
            'SELECT id FROM event_starcomms_external_orgs
             WHERE event_id = ? AND guild_id = ?'
        );
        $stmt->execute([$eventId, $guildId]);
        if ($stmt->fetchColumn() !== false) {
            return ['ok' => false, 'error' => 'events.external_orgs.errors.duplicate'];
        }

        $stmt = $this->db->prepare(
            'INSERT INTO event_starcomms_external_orgs (event_id, guild_id, org_name, created_by)
             VALUES (?, ?, ?, ?)
             RETURNING id'
        );
        $stmt->execute([$eventId, $guildId, $name, $userId]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            return ['ok' => false, 'error' => 'events.external_orgs.errors.save_failed'];
        }
        return ['ok' => true, 'id' => (int)$id];
    }

    /**
     * Remove an external org: first unassign all its members from their
     * nets (best-effort, requires Premium), then delete the row (assignments
     * cascade).
     *
     * @return bool  True if the row existed and was removed.
     */
    public function removeExternalOrg(int $eventId, int $orgId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT id FROM event_starcomms_external_orgs WHERE id = ? AND event_id = ?'
        );
        $stmt->execute([$orgId, $eventId]);
        if ($stmt->fetchColumn() === false) {
            return false;
        }

        $sc = $this->starComms();
        if ($sc->isNetGenerationActive()) {
            $stmt = $this->db->prepare(
                'SELECT discord_id, net_uid FROM event_starcomms_external_assignments
                 WHERE external_org_id = ?'
            );
            $stmt->execute([$orgId]);
            $byNet = [];
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $row) {
                $byNet[(string)$row['net_uid']][] = (string)$row['discord_id'];
            }
            foreach ($byNet as $netUid => $ids) {
                try {
                    $sc->unassignExternalMembers($netUid, $ids);
                } catch (\Throwable $e) {
                    error_log("[StarComms External] unassign on removeExternalOrg failed for net {$netUid}: " . $e->getMessage());
                }
            }
        }

        $stmt = $this->db->prepare(
            'DELETE FROM event_starcomms_external_orgs WHERE id = ? AND event_id = ?'
        );
        return $stmt->execute([$orgId, $eventId]);
    }

    // ── Member assignments ────────────────────────────────────────────

    /**
     * Assign an external member to a net: validates the snowflake + the net,
     * calls assignExternalMembers, tracks the row.
     *
     * @return array{ok: bool, error?: string}
     */
    public function assignMember(int $eventId, int $orgId, string $discordId, string $netUid, int $userId): array
    {
        $discordId = trim($discordId);
        $netUid    = trim($netUid);

        if (!preg_match(self::SNOWFLAKE_PATTERN, $discordId)) {
            return ['ok' => false, 'error' => 'events.external_orgs.errors.invalid_discord_id'];
        }

        $stmt = $this->db->prepare(
            'SELECT id FROM event_starcomms_external_orgs WHERE id = ? AND event_id = ?'
        );
        $stmt->execute([$orgId, $eventId]);
        if ($stmt->fetchColumn() === false) {
            return ['ok' => false, 'error' => 'events.external_orgs.errors.not_found'];
        }

        // The net must be one of this event's nets (local squads, relay
        // rows, per-event leader net, permanent leader net).
        $options = $this->getEventNetOptions($eventId);
        if (!isset($options[$netUid])) {
            return ['ok' => false, 'error' => 'events.external_orgs.errors.net_not_available'];
        }

        // Idempotent: same (org, member, net) already tracked → OK.
        $stmt = $this->db->prepare(
            'SELECT id FROM event_starcomms_external_assignments
             WHERE external_org_id = ? AND discord_id = ? AND net_uid = ?'
        );
        $stmt->execute([$orgId, $discordId, $netUid]);
        if ($stmt->fetchColumn() !== false) {
            return ['ok' => true];
        }

        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return ['ok' => false, 'error' => 'events.external_orgs.errors.no_premium'];
        }

        try {
            if (!$sc->assignExternalMembers($netUid, [$discordId])) {
                return ['ok' => false, 'error' => 'events.external_orgs.errors.api_failed'];
            }
        } catch (\Throwable $e) {
            error_log('[StarComms External] assignMember API failed: ' . $e->getMessage());
            return ['ok' => false, 'error' => 'events.external_orgs.errors.api_failed'];
        }

        $stmt = $this->db->prepare(
            'INSERT INTO event_starcomms_external_assignments
                (event_id, external_org_id, discord_id, net_uid, created_by)
             VALUES (?, ?, ?, ?, ?)
             ON CONFLICT (external_org_id, discord_id, net_uid) DO NOTHING'
        );
        $stmt->execute([$eventId, $orgId, $discordId, $netUid, $userId]);

        return ['ok' => true];
    }

    /**
     * Unassign a tracked member assignment (API unassign + row delete).
     *
     * @return bool  True if the row existed and was removed.
     */
    public function unassignMember(int $eventId, int $assignmentId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT a.discord_id, a.net_uid
             FROM event_starcomms_external_assignments a
             WHERE a.id = ? AND a.event_id = ?'
        );
        $stmt->execute([$assignmentId, $eventId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }

        $sc = $this->starComms();
        if ($sc->isNetGenerationActive()) {
            try {
                $sc->unassignExternalMembers((string)$row['net_uid'], [(string)$row['discord_id']]);
            } catch (\Throwable $e) {
                error_log("[StarComms External] unassignMember failed for net {$row['net_uid']}: " . $e->getMessage());
            }
        }

        $stmt = $this->db->prepare(
            'DELETE FROM event_starcomms_external_assignments WHERE id = ? AND event_id = ?'
        );
        return $stmt->execute([$assignmentId, $eventId]);
    }

    /**
     * Assignments for an event grouped by owning org id.
     *
     * @return array<int,array<int,array{id: int, discord_id: string, net_uid: string, net_name: string}>>
     */
    private function getAssignmentsByOrg(int $eventId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, external_org_id, discord_id, net_uid
             FROM event_starcomms_external_assignments
             WHERE event_id = ?
             ORDER BY id ASC'
        );
        $stmt->execute([$eventId]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        // Resolve real net names in one shard call (best-effort).
        $names = $this->starComms()->getShardNets() ?? [];

        $byOrg = [];
        foreach ($rows as $row) {
            $netUid = (string)$row['net_uid'];
            $byOrg[(int)$row['external_org_id']][] = [
                'id'          => (int)$row['id'],
                'discord_id'  => (string)$row['discord_id'],
                'net_uid'     => $netUid,
                'net_name'    => $names[$netUid] ?? $netUid,
            ];
        }
        return $byOrg;
    }

    // ── Net options (dropdown source) ─────────────────────────────────

    /**
     * All Star Comms nets available for manual external-member assignment
     * for an event, as a netUid => label map:
     * - local squad nets (``[TAG] Name`` when an event tag is active),
     * - partner relay nets (from collab_relay_nets rows),
     * - the per-event leader net (``[TAG] LeaderNetName``),
     * - the permanent leader net.
     *
     * Labels prefer the real shard net names when resolvable.
     *
     * @return array<string,string>
     */
    public function getEventNetOptions(int $eventId): array
    {
        $options = [];

        // Local squad nets.
        $stmt = $this->db->prepare(
            'SELECT name, starcomms_net_uid FROM discord_event_squads
             WHERE event_id = ? AND starcomms_net_uid IS NOT NULL
             ORDER BY id ASC'
        );
        $stmt->execute([$eventId]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $squad) {
            $uid = (string)$squad['starcomms_net_uid'];
            if ($uid !== '') {
                $options[$uid] = (string)$squad['name'];
            }
        }

        // Partner relay nets (skip the shard sentinel — not a net).
        $stmt = $this->db->prepare(
            "SELECT partner_squad_name, starcomms_net_uid FROM collab_relay_nets
             WHERE event_id = ? AND starcomms_net_uid IS NOT NULL
               AND partner_squad_name <> ?"
        );
        $stmt->execute([$eventId, self::RELAY_SHARD_SENTINEL]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $relay) {
            $uid = (string)$relay['starcomms_net_uid'];
            if ($uid !== '' && !isset($options[$uid])) {
                $label = (string)$relay['partner_squad_name'];
                $options[$uid] = ($label === '__leaders__')
                    ? $this->starComms()->getLeaderNetName()
                    : $label;
            }
        }

        // Per-event leader net.
        $stmt = $this->db->prepare(
            'SELECT starcomms_leader_net_uid FROM discord_events WHERE id = ?'
        );
        $stmt->execute([$eventId]);
        $leaderUid = $stmt->fetchColumn();
        if ($leaderUid !== false && $leaderUid !== null && $leaderUid !== '') {
            $options[(string)$leaderUid] = $this->starComms()->getLeaderNetName();
        }

        // Permanent leader net (never archived — safe to assign to).
        $sc = $this->starComms();
        $permanentUid = $sc->getLeaderNetUid();
        if ($permanentUid !== '') {
            $options[$permanentUid] = $sc->getLeaderNetName();
        }

        // Prefer real shard names for the labels (best-effort).
        $names = $sc->getShardNets();
        if ($names !== null) {
            foreach ($options as $uid => $label) {
                if (isset($names[$uid]) && $names[$uid] !== '') {
                    $options[$uid] = $names[$uid];
                }
            }
        }

        return $options;
    }

    // ── Shard launcher link ───────────────────────────────────────────

    /**
     * The event's shard launcher link (``join:org-link``), minting it lazily
     * if needed. Reuses the ``collab_relay_nets`` sentinel row
     * (partner_org_id = 0, partner_squad_name = '__shard__') — a shared
     * event's existing shard link is reused, never minted twice.
     *
     * @return array{launcher_url: string, direct_uri: ?string, link_id: ?string}|null
     */
    public function ensureLauncherLink(int $eventId): ?array
    {
        $existing = $this->getLauncherForEvent($eventId);
        if ($existing !== null) {
            return $existing;
        }

        $sc = $this->starComms();
        if (!$sc->isNetGenerationActive()) {
            return null;
        }

        $stmt = $this->db->prepare('SELECT name FROM discord_events WHERE id = ?');
        $stmt->execute([$eventId]);
        $eventTitle = (string)$stmt->fetchColumn();
        $linkName = $eventTitle !== '' ? "Relay: {$eventTitle}" : 'Relay';

        $launcher = $sc->createRelayLauncherLink($linkName);
        if ($launcher === null) {
            return null;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO collab_relay_nets
                (event_id, partner_org_id, partner_squad_name, starcomms_net_uid, uri_link_id, launcher_url, direct_uri)
             VALUES (?, 0, ?, NULL, ?, ?, ?)
             ON CONFLICT (event_id, partner_org_id, partner_squad_name) DO UPDATE SET
                uri_link_id = EXCLUDED.uri_link_id,
                launcher_url = EXCLUDED.launcher_url,
                direct_uri = EXCLUDED.direct_uri'
        );
        $stmt->execute([
            $eventId, self::RELAY_SHARD_SENTINEL,
            $launcher['link_id'] ?? null,
            $launcher['launcher_url'] ?? null,
            $launcher['direct_uri'] ?? null,
        ]);

        return [
            'launcher_url' => (string)($launcher['launcher_url'] ?? ''),
            'direct_uri'   => $launcher['direct_uri'] ?? null,
            'link_id'      => $launcher['link_id'] ?? null,
        ];
    }

    /**
     * The stored launcher link for an event (no minting), or null.
     *
     * @return array{launcher_url: string, direct_uri: ?string, link_id: ?string}|null
     */
    public function getLauncherForEvent(int $eventId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT uri_link_id, launcher_url, direct_uri FROM collab_relay_nets
             WHERE event_id = ? AND partner_org_id = 0 AND partner_squad_name = ?"
        );
        $stmt->execute([$eventId, self::RELAY_SHARD_SENTINEL]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row || empty($row['launcher_url'])) {
            return null;
        }
        return [
            'launcher_url' => (string)$row['launcher_url'],
            'direct_uri'   => isset($row['direct_uri']) ? (string)$row['direct_uri'] : null,
            'link_id'      => isset($row['uri_link_id']) && $row['uri_link_id'] !== null ? (string)$row['uri_link_id'] : null,
        ];
    }

    // ── Cleanup paths ─────────────────────────────────────────────────

    /**
     * Unassign + delete ALL tracked assignments of an event. Does NOT touch
     * the org rows (kept for history) nor the launcher link.
     *
     * Used by: event Star Comms toggle-off, event end + safety delay (cron).
     */
    public function purgeAssignments(int $eventId): void
    {
        $stmt = $this->db->prepare(
            'SELECT id, discord_id, net_uid FROM event_starcomms_external_assignments
             WHERE event_id = ?'
        );
        $stmt->execute([$eventId]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        if (empty($rows)) {
            return;
        }

        $sc = $this->starComms();
        $byNet = [];
        foreach ($rows as $row) {
            $byNet[(string)$row['net_uid']][] = (string)$row['discord_id'];
        }

        if ($sc->isNetGenerationActive()) {
            foreach ($byNet as $netUid => $ids) {
                try {
                    $sc->unassignExternalMembers($netUid, $ids);
                } catch (\Throwable $e) {
                    error_log("[StarComms External] purgeAssignments unassign failed for net {$netUid}: " . $e->getMessage());
                }
            }
        }

        $stmt = $this->db->prepare(
            'DELETE FROM event_starcomms_external_assignments WHERE event_id = ?'
        );
        $stmt->execute([$eventId]);
    }

    /**
     * Revoke + delete the event's shard launcher link — ONLY if the row
     * still exists (for shared events the archiveAllRelayNets() sweep already
     * did this; this covers non-shared events on toggle-off).
     */
    public function revokeLauncherIfUnshared(int $eventId): void
    {
        $stmt = $this->db->prepare(
            "SELECT uri_link_id FROM collab_relay_nets
             WHERE event_id = ? AND partner_org_id = 0 AND partner_squad_name = ?"
        );
        $stmt->execute([$eventId, self::RELAY_SHARD_SENTINEL]);
        $linkId = $stmt->fetchColumn();
        if ($linkId === false || $linkId === null || $linkId === '') {
            // Row may still exist with a null link (e.g. mint failed) — remove it.
            $stmt = $this->db->prepare(
                "DELETE FROM collab_relay_nets
                 WHERE event_id = ? AND partner_org_id = 0 AND partner_squad_name = ?"
            );
            $stmt->execute([$eventId, self::RELAY_SHARD_SENTINEL]);
            return;
        }

        $sc = $this->starComms();
        if ($sc->isNetGenerationActive()) {
            try {
                $sc->revokeUriLink((string)$linkId);
            } catch (\Throwable $e) {
                error_log("[StarComms External] revokeLauncherIfUnshared failed: " . $e->getMessage());
            }
        }

        $stmt = $this->db->prepare(
            "DELETE FROM collab_relay_nets
             WHERE event_id = ? AND partner_org_id = 0 AND partner_squad_name = ?"
        );
        $stmt->execute([$eventId, self::RELAY_SHARD_SENTINEL]);
    }
}