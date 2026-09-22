<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Database;
use App\Enum\EventSubscriptionStatus;
use App\Model\DiscordEvent;
use PDO;

class EventService
{
    /**
     * Minimum number of minutes the event start_time must be in the future
     * for a first publish to Discord.  Discord's scheduled-event API rejects
     * start times that are in the past or too close to "now"; 10 minutes is a
     * safe buffer that accounts for bot processing + network latency.
     */
    public const PUBLISH_MIN_FUTURE_MINUTES = 10;

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    /**
     * Validate that an event's start_time is far enough in the future for
     * Discord to accept a new scheduled-event creation.
     *
     * Throws an Exception with a user-facing, i18n-translated message when:
     *   - start_time is in the past (or exactly now)
     *   - start_time is fewer than PUBLISH_MIN_FUTURE_MINUTES minutes ahead
     *
     * This check is intended for FIRST publish only — re-syncing an
     * already-published event (which may be in-progress or just ended) is
     * always permitted because Discord allows editing existing events.
     *
     * @param array $event  Event row (must contain 'start_time')
     * @throws \Exception  When the start_time is past or too close to now.
     */
    public function validatePublishTime(array $event): void
    {
        if (empty($event['start_time'])) {
            throw new \Exception(trans('events.messages.publish_no_start_time'));
        }

        $startTs = strtotime($event['start_time']);
        if ($startTs === false) {
            throw new \Exception(trans('events.messages.publish_invalid_start_time'));
        }

        $now = time();
        $minFuture = $now + (self::PUBLISH_MIN_FUTURE_MINUTES * 60);

        if ($startTs <= $now) {
            throw new \Exception(trans('events.messages.publish_start_in_past', [
                'minutes' => self::PUBLISH_MIN_FUTURE_MINUTES,
            ]));
        }

        if ($startTs < $minFuture) {
            throw new \Exception(trans('events.messages.publish_start_too_close', [
                'minutes' => self::PUBLISH_MIN_FUTURE_MINUTES,
            ]));
        }
    }

    /**
     * Get upcoming events visible to the user.
     * Events that do NOT have 'unit_role' logic or where user matches.
     * For now, just returning generic active events for testing UI.
     */
    public function getActiveEvents(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT e.*, u.username as creator_name, ec.category as category_name,
                   l.name as location_name, l.parent_name as location_parent,
                   (SELECT status FROM discord_event_signups des 
                    WHERE des.event_id = e.id AND des.user_id = :user_id 
                    ORDER BY updated_at DESC LIMIT 1) as my_status
            FROM discord_events e 
            LEFT JOIN users u ON e.creator_id = u.id 
            LEFT JOIN discord_events_category ec ON e.category = ec.id
            LEFT JOIN scw_locations l ON e.location_id = l.id
            WHERE e.start_time > NOW() - INTERVAL '1 DAY'
            ORDER BY e.start_time ASC
        ");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get past events (already ended) visible to the user.
     * Complementary to getActiveEvents(): uses end_time < NOW() so events
     * still in progress remain in the active list.
     */
    public function getPastEvents(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT e.*, u.username as creator_name, ec.category as category_name,
                   l.name as location_name, l.parent_name as location_parent,
                   (SELECT status FROM discord_event_signups des 
                    WHERE des.event_id = e.id AND des.user_id = :user_id 
                    ORDER BY updated_at DESC LIMIT 1) as my_status
            FROM discord_events e 
            LEFT JOIN users u ON e.creator_id = u.id 
            LEFT JOIN discord_events_category ec ON e.category = ec.id
            LEFT JOIN scw_locations l ON e.location_id = l.id
            WHERE e.end_time IS NOT NULL AND e.end_time < NOW()
            ORDER BY e.start_time DESC
        ");
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function getEventById(int $eventId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT e.*, u.username as creator_name, ec.category as category_name, ec.channel_id,
                   ec.allow_join, ec.allow_maybe, ec.allow_decline, ec.allow_remove,
                   ec.roles as category_roles,
                   l.name as location_name, l.parent_name as location_parent
            FROM discord_events e 
            LEFT JOIN users u ON e.creator_id = u.id 
            LEFT JOIN discord_events_category ec ON e.category = ec.id
            LEFT JOIN scw_locations l ON e.location_id = l.id
            WHERE e.id = :id
        ");
        $stmt->execute(['id' => $eventId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getEventByMessageId(string $messageId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT e.*, c.allow_join, c.allow_maybe, c.allow_decline, c.allow_remove 
            FROM discord_events e
            LEFT JOIN discord_events_category c ON e.category = c.id
            WHERE e.discord_message_id = :mid LIMIT 1
        ");
        $stmt->execute(['mid' => $messageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getEventWithUserStatus(int $eventId, int $userId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT e.*, u.username as creator_name, ec.category as category_name, ec.channel_id,
                   ec.allow_join, ec.allow_maybe, ec.allow_decline, ec.allow_remove,
                   l.name as location_name, l.parent_name as location_parent,
                   (SELECT status FROM discord_event_signups des 
                    WHERE des.event_id = e.id AND des.user_id = :user_id 
                    ORDER BY updated_at DESC LIMIT 1) as my_status
            FROM discord_events e 
            LEFT JOIN users u ON e.creator_id = u.id 
            LEFT JOIN discord_events_category ec ON e.category = ec.id
            LEFT JOIN scw_locations l ON e.location_id = l.id
            WHERE e.id = :id
        ");
        $stmt->execute(['id' => $eventId, 'user_id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function signupUser(int $eventId, int $userId, string $status, bool $notifyBot = true): bool
    {
        // Check expiration
        $ev = $this->getEventById($eventId);
        if ($ev) {
            $end_ts = $ev['end_time'] ? strtotime($ev['end_time']) : (strtotime($ev['start_time']) + 3600);
            if (time() > $end_ts) {
                // Event is expired, do not allow signup
                return false;
            }
        }

        if ($status === EventSubscriptionStatus::REMOVED->value) {
            $stmt = $this->db->prepare("DELETE FROM discord_event_signups WHERE event_id = :event_id AND user_id = :user_id");
            $success = $stmt->execute([
                'event_id' => $eventId,
                'user_id'  => $userId
            ]);
        } else {
            // Simple UPSERT for postgres -> PostgreSQL uses ON CONFLICT DO UPDATE
            $stmt = $this->db->prepare("
                INSERT INTO discord_event_signups (event_id, user_id, status, updated_at) 
                VALUES (:event_id, :user_id, :status, NOW())
                ON CONFLICT (event_id, user_id) DO UPDATE SET status = :status_upd, updated_at = NOW()
            ");
            $success = $stmt->execute([
                'event_id' => $eventId,
                'user_id'  => $userId,
                'status'   => $status,
                'status_upd' => $status
            ]);
        }

        if ($success && !in_array($status, [EventSubscriptionStatus::ACCEPTED->value, EventSubscriptionStatus::MAYBE->value])) {
            // Rimuovi eventuali assegnazioni veicoli e squadre qui (logica squad)
            $stmt_del = $this->db->prepare("DELETE FROM discord_event_assignments WHERE event_id = :eid AND user_id = :uid");
            $stmt_del->execute(['eid' => $eventId, 'uid' => $userId]);

            $stmt_sq_del = $this->db->prepare("DELETE FROM discord_event_squad_members m USING discord_event_squads s WHERE m.squad_id = s.id AND s.event_id = :eid AND m.user_id = :uid");
            $stmt_sq_del->execute(['eid' => $eventId, 'uid' => $userId]);
        }

        if ($success && $notifyBot) {
            $this->refreshDiscordEventRoster($eventId);
        }

        // Collab: push participant count if this event is shared
        if ($success && !empty($ev['collab_share_id'])) {
            $this->pushCollabParticipantCount($eventId, (int)$ev['collab_share_id']);
        }

        return $success;
    }
    
    public function cleanPublishedData(int $eventId, ?array $event = null): array
    {
        if (!$event) {
            $event = $this->getEventById($eventId);
        }
        if (!$event) {
            return ['squads' => [], 'assignments' => []];
        }

        $participants = $this->getEventParticipants($eventId);
        $acceptedAndMaybe = array_merge($participants[EventSubscriptionStatus::ACCEPTED->value] ?? [], $participants[EventSubscriptionStatus::MAYBE->value] ?? []);

        $squads = !empty($event['published_squads_data']) ? json_decode($event['published_squads_data'], true) : [];
        if (!empty($squads)) {
            foreach ($squads as &$sq) {
                if (isset($sq['members']) && is_array($sq['members'])) {
                    $sq['members'] = array_values(array_filter($sq['members'], function($m) use ($acceptedAndMaybe) {
                        return in_array($m['name'], $acceptedAndMaybe);
                    }));
                }
            }
            unset($sq);
        }

        $assignments = !empty($event['published_assignments_data']) ? json_decode($event['published_assignments_data'], true) : [];
        if (!empty($assignments)) {
            $assignments = array_values(array_filter($assignments, function($a) use ($acceptedAndMaybe) {
                return in_array($a['user_name'], $acceptedAndMaybe);
            }));
        }

        // Salvo la pulizia nel database così coincide con i member effettivi in DB per non far scattare isUnsyncedChanges
        $stmtUpdate = $this->db->prepare("UPDATE discord_events SET published_squads_data = ?, published_assignments_data = ? WHERE id = ?");
        $stmtUpdate->execute([json_encode($squads), json_encode($assignments), $eventId]);

        return ['squads' => $squads, 'assignments' => $assignments];
    }
    
    /**
     * Refreshes the embed roster on Discord via Python Bot
     */
    public function refreshDiscordEventRoster(int $eventId): void
    {
        $ev = $this->getEventById($eventId);
        if (!$ev || empty($ev['discord_message_id']) || empty($ev['discord_channel_id'])) {
            return; // Not published yet or not linkable
        }

        $stmtRoster = $this->db->prepare("
            SELECT s.status, u.discord_id, u.discord_name, u.discord_nick, u.display_name, u.username, u.username 
            FROM discord_event_signups s 
            JOIN users u ON s.user_id = u.id 
            WHERE s.event_id = :eid 
            ORDER BY s.updated_at
        ");
        $stmtRoster->execute(['eid' => $eventId]);
        
        $roster = [
            EventSubscriptionStatus::ACCEPTED->value => [],
            EventSubscriptionStatus::DECLINED->value => [],
            EventSubscriptionStatus::MAYBE->value => []
        ];
        
        $accepted_discord_ids = [];

        foreach ($stmtRoster->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $name = $r['username'] ?: ($r['discord_nick'] ?: ($r['display_name'] ?: $r['discord_name']));
            $status = $r['status'];
            if (isset($roster[$status])) {
                $roster[$status][] = $name;
            }
            if ($r['status'] === EventSubscriptionStatus::ACCEPTED->value && !empty($r['discord_id'])) {
                $accepted_discord_ids[] = (string)$r['discord_id'];
            }
        }

        $cleanedData = $this->cleanPublishedData($eventId, $ev);
        $squads = $cleanedData['squads'];
        $assignments = $cleanedData['assignments'];

        $payload = [
            'event_id' => $ev['discord_event_id'],
            'message_id' => $ev['discord_message_id'],
            'channel_id' => $ev['discord_channel_id'],
            'roster' => $roster,
            'squads' => $squads,
            'assignments' => $assignments,
            'allow_join' => $ev['allow_join'] ?? true,
            'allow_maybe' => $ev['allow_maybe'] ?? false,
            'allow_decline' => $ev['allow_decline'] ?? true,
            'allow_remove' => $ev['allow_remove'] ?? true,
        ];

        $discordService = new \App\Service\DiscordService();
        $discordService->postToBot('/refresh-event', $payload);
    }

    public function publishEventToDiscord(int $eventId): array
    {
        $ev = $this->getEventById($eventId);
        if (!$ev) {
            throw new \Exception(trans('events.messages.not_found'));
        }
        
        $discordService = new \App\Service\DiscordService();
        $isSync = !empty($ev['discord_event_id']);

        $payload = [
            'name' => $ev['name'],
            'description' => $ev['description'],
            'start_time' => date('c', strtotime($ev['start_time'])),
            'end_time' => $ev['end_time'] ? date('c', strtotime($ev['end_time'])) : null,
            'entity_type' => (int)$ev['entity_type'],
            'location' => $ev['location_name'] ?? trans('events.no_location_defined'),
            'channel_id' => $ev['channel_id'],
            'announce_channel_id' => $ev['channel_id'],
            'category' => $ev['category'],
            'category_name' => $ev['category_name'] ?? trans('events.general_category'),
            'allow_join' => $ev['allow_join'] ?? true,
            'allow_maybe' => $ev['allow_maybe'] ?? false,
            'allow_decline' => $ev['allow_decline'] ?? true,
            'allow_remove' => $ev['allow_remove'] ?? true,
        ];
                
        if (!empty($ev['image'])) {
            $data = is_resource($ev['image']) ? stream_get_contents($ev['image']) : $ev['image'];
            $payload['image'] = base64_encode($data);
        }

        if ($isSync) {
            $payload['discord_event_id'] = $ev['discord_event_id'];
            $payload['discord_message_id'] = $ev['discord_message_id'];
            $payload['discord_channel_id'] = $ev['discord_channel_id'];

            // Roster 
            $stmtRoster = $this->db->prepare("
                SELECT s.status, u.discord_id, u.discord_name, u.discord_nick, u.display_name, u.username 
                FROM discord_event_signups s 
                JOIN users u ON s.user_id = u.id 
                WHERE s.event_id = :eid 
                ORDER BY s.updated_at
            ");
            $stmtRoster->execute(['eid' => $eventId]);
            $roster = [EventSubscriptionStatus::ACCEPTED->value => [], EventSubscriptionStatus::MAYBE->value => [], EventSubscriptionStatus::DECLINED->value => []];
            foreach ($stmtRoster->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $name = $r['username'] ?: ($r['discord_nick'] ?: ($r['display_name'] ?: $r['discord_name']));
                if ($r['status'] === EventSubscriptionStatus::ACCEPTED->value) {
                    $roster[EventSubscriptionStatus::ACCEPTED->value][] = $name;
                } elseif ($r['status'] === EventSubscriptionStatus::MAYBE->value) {
                    $roster[EventSubscriptionStatus::MAYBE->value][] = $name;
                } elseif ($r['status'] === EventSubscriptionStatus::DECLINED->value) {
                    $roster[EventSubscriptionStatus::DECLINED->value][] = $name;
                }
            }
            $payload['roster'] = $roster;
            
            $payload['squads'] = $this->updatePublishedSquadsData($eventId);
            $payload['assignments'] = $this->updatePublishedAssignmentsData($eventId);
        }

        $endpoint = $isSync ? '/edit-event' : '/create-event';
        $res = $discordService->postToBot($endpoint, $payload);
        
        if (!$res || empty($res['success'])) {
            $err = $res['error'] ?? trans('events.messages.bot_error_response');
            throw new \Exception(trans('events.messages.bot_error', ['error' => $err]));
        }

        if (!$isSync) {
            // Update DB with new discord IDs and mark as synced
            $stmtUrl = $this->db->prepare("
                UPDATE discord_events 
                SET discord_event_id = :did, discord_message_id = :mid, discord_channel_id = :cid, needs_sync = 0 
                WHERE id = :id
            ");
            $stmtUrl->execute([
                'did' => $res['event_id'],
                'mid' => $res['message_id'],
                'cid' => $res['channel_id'],
                'id' => $eventId
            ]);

            // First publish: updatePublishedSquadsData() is skipped above (the
            // if ($isSync) block is not entered), so Star Comms nets are NOT
            // created.  Now that the event is fully published, persist the
            // published squads/assignments data and generate the Star Comms
            // nets for every squad that has members.
            $this->updatePublishedSquadsData($eventId);
            $this->updatePublishedAssignmentsData($eventId);
        } else {
            $this->db->prepare("UPDATE discord_events SET needs_sync = 0 WHERE id = ?")->execute([$eventId]);
        }

        // Collab: push participant count + vehicle list snapshot to the portal
        // whenever a shared event is (re-)published.  This keeps the
        // vehicle_list shown to partner orgs in sync after assignment changes
        // that go through the "Aggiorna" (re-sync) flow.
        if (!empty($ev['collab_share_id'])) {
            $this->pushCollabParticipantCount($eventId, (int)$ev['collab_share_id']);
        }

        return $res;
    }

    public function getEventParticipants(int $eventId): array
    {
        $stmt = $this->db->prepare("
            SELECT s.status, u.username, u.discord_nick, u.display_name, u.discord_name 
            FROM discord_event_signups s 
            JOIN users u ON s.user_id = u.id 
            WHERE s.event_id = :eid 
            ORDER BY s.updated_at
        ");
        $stmt->execute(['eid' => $eventId]);
        
        $participants = [
            EventSubscriptionStatus::ACCEPTED->value => [],
            EventSubscriptionStatus::MAYBE->value => [],
            EventSubscriptionStatus::DECLINED->value => []
        ];
        
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $p) {
            $name = $p['username'] ?: ($p['discord_nick'] ?: ($p['display_name'] ?: $p['discord_name']));
            $status = $p['status'];
            if (isset($participants[$status])) {
                $participants[$status][] = $name;
            }
        }
        return $participants;
    }

    public function getFinalizedEventParticipants(int $eventId): array
    {
        $stmt = $this->db->prepare("
            SELECT s.user_id, u.username, u.discord_nick, u.display_name, u.discord_name, s.minutes_present
            FROM discord_event_signups s 
            JOIN users u ON s.user_id = u.id 
            WHERE s.event_id = :eid AND s.status = :status AND s.minutes_present > 0
            ORDER BY s.updated_at
        ");
        $stmt->execute(['eid' => $eventId, 'status' => EventSubscriptionStatus::ACCEPTED->value]);
        
        $participants = [];
        
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $p) {
            $name = $p['username'] ?: ($p['discord_nick'] ?: ($p['display_name'] ?: $p['discord_name']));
            $participants[] = [
                'user_id' => (int) $p['user_id'],
                'username' => $name,
                'minutes_present' => (int) $p['minutes_present'],
            ];
        }
        return $participants;
    }

    public function getFinalizedEventParticipantsForEvents(array $eventIds): array
    {
        if (empty($eventIds)) {
            return [];
        }

        $placeholders = implode(',', array_map(fn(int $i): string => ":eid{$i}", range(0, count($eventIds) - 1)));
        $params = [];
        foreach ($eventIds as $i => $eid) {
            $params["eid{$i}"] = (int) $eid;
        }
        $params['status'] = EventSubscriptionStatus::ACCEPTED->value;

        $stmt = $this->db->prepare("
            SELECT s.user_id, u.username, u.discord_nick, u.display_name, u.discord_name, SUM(s.minutes_present) AS minutes_present
            FROM discord_event_signups s 
            JOIN users u ON s.user_id = u.id 
            WHERE s.event_id IN ({$placeholders}) AND s.status = :status
            GROUP BY s.user_id, u.username, u.discord_nick, u.display_name, u.discord_name
            ORDER BY minutes_present DESC
        ");
        $stmt->execute($params);
        
        $participants = [];
        
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $p) {
            $name = $p['username'] ?: ($p['discord_nick'] ?: ($p['display_name'] ?: $p['discord_name']));
            $participants[] = [
                'user_id' => (int) $p['user_id'],
                'username' => $name,
                'minutes_present' => (int) $p['minutes_present'],
            ];
        }
        return $participants;
    }

    public function getGeneratedSquadsData(int $eventId): array
    {
        $stmtSq = $this->db->prepare("SELECT id, name FROM discord_event_squads WHERE event_id = ? ORDER BY id ASC");
        $stmtSq->execute([$eventId]);
        $squads = $stmtSq->fetchAll(\PDO::FETCH_ASSOC);

        $squadsData = [];

        foreach ($squads as $sq) {
            $stmtM = $this->db->prepare("
                SELECT m.is_leader, u.username, u.discord_nick, u.display_name, u.discord_name, l.set_name 
                FROM discord_event_squad_members m
                JOIN users u ON m.user_id = u.id
                LEFT JOIN loadouts_fps l ON m.set_id = l.id
                WHERE m.squad_id = ?
            ");
            $stmtM->execute([$sq['id']]);
            $members = $stmtM->fetchAll(\PDO::FETCH_ASSOC);

            $membersList = [];
            foreach ($members as $m) {
                $membersList[] = [
                    'name' => $m['username'] ?: ($m['discord_nick'] ?: ($m['display_name'] ?: $m['discord_name'])),
                    'is_leader' => (bool)$m['is_leader'],
                    'set_name' => $m['set_name'] ?? ''
                ];
            }

            $squadsData[] = [
                'name' => $sq['name'],
                'members' => $membersList
            ];
        }
        
        return $squadsData;
    }

    public function updatePublishedSquadsData(int $eventId): array
    {
        $squadsData = $this->getGeneratedSquadsData($eventId);
        $stmtUpd = $this->db->prepare("UPDATE discord_events SET published_squads_data = ? WHERE id = ?");
        $stmtUpd->execute([json_encode($squadsData), $eventId]);

        // Star Comms: generate nets when squads are published.
        try {
            (new EventSquadService())->generateStarCommsNets($eventId);
        } catch (\Throwable $e) {
            error_log("[StarComms] generateStarCommsNets({$eventId}) during publish failed: " . $e->getMessage());
        }

        return $squadsData;
    }

    public function getGeneratedAssignmentsData(int $eventId): array
    {
        $stmt = $this->db->prepare("
            SELECT a.user_id, u.username, u.discord_nick, u.display_name, u.discord_name,
                   v.name as vehicle_name, a.location_type, 
                   l.name as location_name, l.parent_name as location_parent
            FROM discord_event_assignments a
            JOIN users u ON a.user_id = u.id
            JOIN scw_vehicles v ON a.vehicle_id = v.id
            LEFT JOIN scw_locations l ON a.location_id = l.id
            WHERE a.event_id = ?
        ");
        $stmt->execute([$eventId]);
        
        $assignments = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $a) {
            $assignments[] = [
                'user_name' => $a['username'] ?: ($a['discord_nick'] ?: ($a['display_name'] ?: $a['discord_name'])),
                'vehicle_name' => $a['vehicle_name'],
                'location_name' => $a['location_name'],
                'location_parent' => $a['location_parent'] ?? null,
            ];
        }
        
        return $assignments;
    }

    public function updatePublishedAssignmentsData(int $eventId): array
    {
        $assignments = $this->getGeneratedAssignmentsData($eventId);
        $stmtUpd = $this->db->prepare("UPDATE discord_events SET published_assignments_data = ? WHERE id = ?");
        $stmtUpd->execute([json_encode($assignments), $eventId]);
        return $assignments;
    }

    /**
     * Flag an event as needing re-sync to Discord (needs_sync = 1).
     *
     * Called by EventSquadController after any squad change (create/delete
     * squad, add/remove/update member) so the UI shows the "Aggiorna" button
     * and the next publish regenerates published_squads_data + Star Comms
     * nets.  Only flags events that are already published on Discord.
     */
    public function markEventNeedsSync(int $eventId): void
    {
        $this->db->prepare(
            "UPDATE discord_events
             SET needs_sync = 1
             WHERE id = ? AND (discord_event_id IS NOT NULL OR discord_message_id IS NOT NULL)"
        )->execute([$eventId]);
    }

    public function getUsefulVehiclesString(?string $usefulVehicleIdsJson): string
    {
        if (empty($usefulVehicleIdsJson)) {
            return '';
        }
        
        $v_ids = json_decode($usefulVehicleIdsJson, true);
        if (!is_array($v_ids) || empty($v_ids)) {
            return '';
        }
        
        $placeholders = implode(',', array_fill(0, count($v_ids), '?'));
        $stmt_v = $this->db->prepare("SELECT name FROM scw_vehicles WHERE id IN ($placeholders) ORDER BY name ASC"); // MVC Violation
        $stmt_v->execute($v_ids);
        return implode(', ', $stmt_v->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function hasUnsyncedChanges(array $event): bool
    {
        if (!empty($event['needs_sync'])) {
            return true;
        }

        // Normalize helper function
        $normalizeMembers = function($members) {
            if (!is_array($members)) return [];
            $out = [];
            foreach ($members as $m) {
                if (!is_array($m)) continue;
                $row = [
                    'name' => (string)($m['name'] ?? ''),
                    'is_leader' => (bool)($m['is_leader'] ?? false)
                ];
                if (!empty($m['set_name'])) {
                    $row['set_name'] = (string)$m['set_name'];
                }
                $out[] = $row;
            }
            return $out;
        };

        $normalizeSquads = function($squads) use ($normalizeMembers) {
            if (!is_array($squads)) return [];
            $out = [];
            foreach ($squads as $sq) {
                if (!is_array($sq)) continue;
                $out[] = [
                    'name' => (string)($sq['name'] ?? ''),
                    'members' => $normalizeMembers($sq['members'] ?? [])
                ];
            }
            return $out;
        };

        $currentSquads = $this->getGeneratedSquadsData($event['id']);
        $publishedSquads = !empty($event['published_squads_data']) ? json_decode($event['published_squads_data'], true) : [];
        if ($normalizeSquads($currentSquads) !== $normalizeSquads($publishedSquads)) {
            return true;
        }

        $currentAssignments = $this->getGeneratedAssignmentsData($event['id']);
        $publishedAssignments = !empty($event['published_assignments_data']) ? json_decode($event['published_assignments_data'], true) : [];
        // Note: For assignments, we can do a simple array comparison if they export exactly the same keys.
        // They both use getGeneratedAssignmentsData vs published_assignments_data.
        // It's safe because json_encode/decode over simple arrays like we have is consistent.
        if ($currentAssignments !== $publishedAssignments) {
            return true;
        }

        return false;
    }


    public function getAllAdminEvents(): array
    {
        $stmt = $this->db->query("
            SELECT e.*, c.category as category_name, u.username as creator_name 
            FROM discord_events e
            LEFT JOIN discord_events_category c ON e.category = c.id
            LEFT JOIN users u ON e.creator_id = u.id
            ORDER BY e.start_time DESC
        ");
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getUnassignedEventsByCreator(int $creatorId): array // getUnassignedEventsByCreatorOrParticipants
    {
        $stmt = $this->db->prepare("
            SELECT id, name, start_time 
            FROM discord_events 
            WHERE sell_group = 0 AND operation_id IS NULL AND creator_id = ?
            ORDER BY start_time DESC
        ");
        $stmt->execute([$creatorId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getUnassignedEventsByParticipants(int $creatorId): array // getUnassignedEventsByCreatorOrParticipants
    {
        $stmt = $this->db->prepare("
            SELECT DISTINCT e.id, e.name, e.start_time 
            FROM discord_events e
            JOIN discord_event_signups s ON e.id = s.event_id
            WHERE e.sell_group = 0 AND e.operation_id IS NULL AND s.user_id = ? AND s.status IN ('" . EventSubscriptionStatus::ACCEPTED->value . "', '" . EventSubscriptionStatus::MAYBE->value . "')
            ORDER BY e.start_time DESC
        ");
        $stmt->execute([$creatorId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getUnassignedEventsByCreatorOrParticipants(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT DISTINCT e.id, e.name, e.start_time, e.sell_group, c.category as category_name
            FROM discord_events e
            JOIN discord_events_category c ON e.category = c.id
            WHERE (e.discord_event_id IS NOT NULL OR e.discord_message_id IS NOT NULL)
              AND e.operation_id IS NULL 
              AND (
                  e.creator_id = :uid
                  OR EXISTS (
                      SELECT 1 FROM discord_event_signups s
                      WHERE s.event_id = e.id AND s.user_id = :uid2 AND s.status IN ('" . EventSubscriptionStatus::ACCEPTED->value . "', '" . EventSubscriptionStatus::MAYBE->value . "')
                  )
              )
            ORDER BY e.start_time DESC
        ");
        $stmt->execute([':uid' => $userId, ':uid2' => $userId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getAllUnassignedEvents(): array
    {
        $stmt = $this->db->prepare("
            SELECT DISTINCT e.id, e.name, e.start_time, e.sell_group, c.category as category_name
            FROM discord_events e
            LEFT JOIN discord_events_category c ON e.category = c.id
            WHERE (e.discord_event_id IS NOT NULL OR e.discord_message_id IS NOT NULL)
              AND e.operation_id IS NULL 
            ORDER BY e.start_time DESC
        ");
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Prepare event data from raw POST input.
     * Centralizes:
     * - end_time calculation from start_time + duration (hours)
     * - location parsing from composite "type|id" format
     * - image blob decoding from Cropper.js base64 data
     *
     * Used by EventController::store() and EventController::update().
     *
     * @param array $data  Raw $_POST data (will be modified in-place)
     * @return array  Prepared data with end_time, location_type, location_id, image set
     */
    public function prepareEventData(array $data): array
    {
        // Calculate end_time from duration (hours)
        $durationHours = (int)($data['duration'] ?? 4);
        $startTs = strtotime($data['start_time']);
        $data['end_time'] = date('Y-m-d H:i:s', $startTs + ($durationHours * 3600));

        // Extract location from location_data (format: "<type>|<id>")
        $data['location_type'] = null;
        $data['location_id'] = null;
        if (!empty($data['location_data'])) {
            $parsedLocation = \App\Enum\LocationType::parseComposite((string)$data['location_data']);
            if ($parsedLocation !== null) {
                $data['location_type'] = $parsedLocation['type'];
                $data['location_id'] = $parsedLocation['id'];
            }
        }

        // Image management using Cropper.js (base64 → PostgreSQL hex bytea format)
        $imageBlob = null;
        if (!empty($data['cropped_image'])) {
            $imgParts = explode(',', $data['cropped_image']);
            if (count($imgParts) > 1) {
                $rawBytes = base64_decode($imgParts[1]);
                // PostgreSQL uses hex format (\x...) for bytea strings passed via PDO without explicit bindParam
                $imageBlob = '\x' . bin2hex($rawBytes);
            }
        }
        $data['image'] = $imageBlob;

        return $data;
    }

    public function createEvent(array $data, int $creatorId): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO discord_events (
                name, category, entity_type, description, start_time, end_time, 
                location_type, location_id, creator_id, image, sell_group, needs_sync
            ) VALUES (
                :name, :category, :entity_type, :description, :start_time, :end_time, 
                :location_type, :location_id, :creator_id, :image, :sell_group, 1
            ) RETURNING id
        ");

        $stmt->execute([
            'name' => $data['name'],
            'category' => $data['category'],
            'entity_type' => $data['entity_type'] ?? 3,
            'description' => $data['description'] ?? null,
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'] ?? null,
            'location_type' => $data['location_type'] ?? null,
            'location_id' => $data['location_id'] ?? null,
            'creator_id' => $creatorId,
            'image' => $data['image'] ?? null,
            'sell_group' => $data['sell_group'] ?? 0
        ]);

        return (int)$stmt->fetchColumn();
    }

    public function updateEvent(int $id, array $data): bool
    {
        $stmt = $this->db->prepare("
            UPDATE discord_events SET 
                name = :name, 
                category = :category, 
                entity_type = :entity_type,
                description = :description, 
                start_time = :start_time, 
                end_time = :end_time, 
                location_type = :location_type, 
                location_id = :location_id,
                needs_sync = 1,
                image = COALESCE(:image, image) 
            WHERE id = :id
        ");

        $params = [
            'id' => $id,
            'name' => $data['name'],
            'category' => $data['category'],
            'entity_type' => $data['entity_type'] ?? 3,
            'description' => $data['description'] ?? null,
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'] ?? null,
            'location_type' => $data['location_type'] ?? null,
            'location_id' => $data['location_id'] ?? null,
            // 'sell_group' => $data['sell_group'] ?? 0,
            'image' => $data['image'] ?? null
        ];

        $result = $stmt->execute($params);

        // Collab: push event_data update if this is a shared original event
        if ($result) {
            $this->pushCollabEventDataUpdate($id);
        }

        return $result;
    }

    public function deleteEvent(int $id): bool
    {
        $ev = $this->getEventById($id);
        
        // Collab: withdraw/cancel share before deleting the event
        if ($ev && !empty($ev['collab_share_id'])) {
            $this->handleCollabEventDeletion($id);
        }

        // Collab: archive all relay nets if this org is the Star Comms host
        if ($ev) {
            try {
                $squadService = new \App\Service\EventSquadService();
                $squadService->archiveAllRelayNets($id);
            } catch (\Throwable $e) {
                error_log("archiveAllRelayNets on delete failed: " . $e->getMessage());
            }
        }
        
        if ($ev) {
            if (!empty($ev['discord_event_id']) || (!empty($ev['discord_channel_id']) && !empty($ev['discord_message_id']))) {
                $discordService = new \App\Service\DiscordService();
                $payload = [
                    'discord_event_id' => $ev['discord_event_id'] ?? null,
                    'discord_channel_id' => $ev['discord_channel_id'] ?? null,
                    'discord_message_id' => $ev['discord_message_id'] ?? null
                ];
                
                try {
                    $discordService->postToBot('/delete-event', $payload);
                } catch (\Exception $e) {
                    error_log("Failed to delete event on Discord: " . $e->getMessage());
                }
            }
        }

        $stmt = $this->db->prepare("DELETE FROM discord_events WHERE id = :id");
        return $stmt->execute(['id' => $id]);
    }

    public function getEventIdByOperationId(int $operationId): ?int
    {
        $stmt = $this->db->prepare("SELECT id FROM discord_events WHERE operation_id = ? LIMIT 1");
        $stmt->execute([$operationId]);
        $eventId = $stmt->fetchColumn();
        return $eventId ? (int)$eventId : null;
    }

    public function getEventsByOperationId(int $operationId): array
    {
        // Prima cerca gli eventi associati esplicitamente a questa operazione
        $stmt = $this->db->prepare("
            SELECT e.id, e.name, e.start_time, e.sell_group, c.category as category_name, e.creator_id, c.roles as category_roles
            FROM discord_events e
            JOIN discord_events_category c ON e.category = c.id
            WHERE e.operation_id = ?
            ORDER BY e.start_time DESC
        ");
        $stmt->execute([$operationId]);
        
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getEventsBySellGroup(): ?array
    {
        $stmt = $this->db->prepare("
            SELECT e.id, e.name, e.start_time, e.sell_group, c.category as category_name
            FROM discord_events e
            join discord_events_category c on e.category = c.id
            WHERE (e.discord_event_id IS NOT NULL OR e.discord_message_id IS NOT NULL)
              AND e.operation_id IS NULL
              AND e.sell_group = 1
            ORDER BY e.start_time DESC
        ");
        $stmt->execute();
        $events = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return !empty($events) ? $events : null;
    }

    public function isUserEventParticipant(int $eventId, int $userId): bool
    {
        $stmt = $this->db->prepare("
            SELECT 1 FROM discord_event_signups 
            WHERE event_id = ? AND user_id = ? AND status IN ('" . EventSubscriptionStatus::ACCEPTED->value . "', '" . EventSubscriptionStatus::MAYBE->value . "')
        ");
        $stmt->execute([$eventId, $userId]);
        return (bool)$stmt->fetchColumn();
    }

    public function assignOperationToEvent(int $eventId, int $operationId): void
    {
        $stmt = $this->db->prepare("UPDATE discord_events SET operation_id = ? WHERE id = ?");
        $stmt->execute([$operationId, $eventId]);

        // Attempt to backpropagate manager to the operation.
        // - Empty category (org event): manager_role=BANKER, manager_user_id=NULL
        // - UNIT_ROLE (Personal): manager_role=NULL, manager_user_id=creator_id
        // - Other roles: manager_role=role, manager_user_id=creator_id
        $event = $this->getEventById($eventId);
        if ($event) {
            $evManagerRole = null;
            if (!empty($event['category_roles'])) {
                $decoded = json_decode($event['category_roles'], true);
                if (is_array($decoded) && !empty($decoded)) {
                    $evManagerRole = strtolower(trim($decoded[0]));
                }
            }

            if (empty($evManagerRole)) {
                // Empty category → org event, manager is BANKER with no specific user
                $stmtUpdate = $this->db->prepare("UPDATE operations SET manager_role = ?, manager_user_id = ? WHERE id = ? AND manager_role IS NULL");
                $stmtUpdate->execute([\App\Enum\SystemRole::BANKER->value, null, $operationId]);
            } elseif ($evManagerRole === \App\Enum\SystemRole::UNIT_ROLE->value) {
                // UNIT_ROLE: only persist manager_user_id, keep manager_role as NULL
                $managerUserId = (int)$event['creator_id'];
                $stmtUpdate = $this->db->prepare("UPDATE operations SET manager_user_id = ? WHERE id = ? AND manager_role IS NULL");
                $stmtUpdate->execute([$managerUserId, $operationId]);
            } else {
                // Other roles: persist both manager_role and manager_user_id
                $managerUserId = (int)$event['creator_id'];
                $stmtUpdate = $this->db->prepare("UPDATE operations SET manager_role = ?, manager_user_id = ? WHERE id = ? AND manager_role IS NULL");
                $stmtUpdate->execute([$evManagerRole, $managerUserId, $operationId]);
            }
        }
    }

    public function unassignOperationFromEvent(int $eventId): void
    {
        $stmt = $this->db->prepare("UPDATE discord_events SET operation_id = NULL WHERE id = ?");
        $stmt->execute([$eventId]);
    }

    public function getParticipatingEventIds(int $userId): array
    {
        $stmt = $this->db->prepare("
            SELECT event_id FROM discord_event_signups 
            WHERE user_id = ? AND status IN ('" . EventSubscriptionStatus::ACCEPTED->value . "', '" . EventSubscriptionStatus::MAYBE->value . "')
        ");
        $stmt->execute([$userId]);
        $ids = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        return array_map('intval', $ids);
    }

    public function getActiveEventsForBot(): array
    {
        // Org-level Star Comms presence mode: when true, the site-side cron
        // (cron/starcomms_presence.php) is the presence source. Computed once
        // — the per-event 'starcomms_presence' key below refines it per event.
        $orgScPresence = (new StarCommsService())->isPresenceMonitoringActive();

        $stmt = $this->db->query("
            SELECT e.id, e.discord_channel_id, e.discord_message_id, e.start_time, e.end_time,
                   e.useful_vehicle_ids, e.published_useful_vehicle_ids, 
                   e.published_assignments_data, e.published_squads_data,
                   e.use_starcomms,
                   EXISTS (
                       SELECT 1 FROM discord_event_squads s
                       WHERE s.event_id = e.id AND s.starcomms_net_uid IS NOT NULL
                   ) AS has_starcomms_nets,
                   c.allow_join, c.allow_maybe, c.allow_decline, c.allow_remove
            FROM discord_events e
            LEFT JOIN discord_events_category c ON e.category = c.id
            WHERE e.start_time <= NOW() AND e.end_time >= NOW()
        ");
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $result = [];
        foreach ($events as $event) {
            $eventId = (int)$event['id'];
            $parts = $this->getEventParticipants($eventId);
            
            // Get participants Discord IDs
            $stmt_part = $this->db->prepare("
                SELECT u.discord_id 
                FROM discord_event_signups s
                JOIN users u ON s.user_id = u.id
                WHERE s.event_id = :eid AND s.status IN ('" . EventSubscriptionStatus::ACCEPTED->value . "', '" . EventSubscriptionStatus::MAYBE->value . "')
                ORDER BY s.updated_at
            ");
            $stmt_part->execute(['eid' => $eventId]);
            $event['participants'] = $stmt_part->fetchAll(PDO::FETCH_COLUMN);

            $useful_vehicles_str = $this->getUsefulVehiclesString($event['published_useful_vehicle_ids'] ?? null);
            
            $result[] = [
                'id' => $eventId,
                'start_time' => $event['start_time'],
                'end_time' => $event['end_time'],
                'participants' => $event['participants'],
                'channel_id' => $event['discord_channel_id'],
                'message_id' => $event['discord_message_id'],
                'allow_join' => (bool)($event['allow_join'] ?? true),
                'allow_maybe' => (bool)($event['allow_maybe'] ?? false),
                'allow_decline' => (bool)($event['allow_decline'] ?? true),
                'allow_remove' => (bool)($event['allow_remove'] ?? true),
                'roster' => [
                    'accepted' => $parts['accepted'] ?? [],
                    'maybe' => $parts['maybe'] ?? [],
                    'declined' => $parts['declined'] ?? []
                ],
                'assignments' => !empty($event['published_assignments_data']) ? json_decode($event['published_assignments_data'], true) : [],
                'squads' => !empty($event['published_squads_data']) ? json_decode($event['published_squads_data'], true) : [],
                'useful_vehicles' => $useful_vehicles_str,
                // Per-event presence source: true = the site cron counts this
                // event's presence from Star Comms nets; false = the bot must
                // monitor Discord voice channels for this event (per-event
                // toggle off, or no squad nets exist — e.g. creation failed or
                // the event has no squads). The bot treats an ABSENT key as
                // true (backward compat with containers not yet updated).
                'starcomms_presence' => $orgScPresence
                    && (int)($event['use_starcomms'] ?? 1) === 1
                    && (bool)($event['has_starcomms_nets'] ?? false),
            ];
        }
        return $result;
    }

    public function updatePresences(int $eventId, array $discordIds, float $increment): int
    {
        if (empty($discordIds)) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($discordIds), '?'));
        $stmt = $this->db->prepare("SELECT id FROM users WHERE discord_id IN ($placeholders)");
        $stmt->execute($discordIds);
        $userIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (empty($userIds)) {
            return 0;
        }

        $userIdPlaceholders = implode(',', array_fill(0, count($userIds), '?'));
        $updateStmt = $this->db->prepare("
            UPDATE discord_event_signups 
            SET minutes_present = minutes_present + ?
            WHERE event_id = ? AND user_id IN ($userIdPlaceholders)
        ");
        $params = array_merge([$increment, $eventId], $userIds);
        $updateStmt->execute($params);
        
        return $updateStmt->rowCount();
    }

    public function finalizeEndedEvents(float $thresholdPercent): array
    {
        // Find ended events not yet checked
        $stmt = $this->db->query("
            SELECT e.id, e.start_time, e.end_time, e.discord_channel_id, e.discord_message_id,
                   c.allow_decline, c.allow_remove
            FROM discord_events e
            LEFT JOIN discord_events_category c ON e.category = c.id
            WHERE e.end_time < NOW() AND e.attendance_checked = 0
        ");
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $finalized_events = [];

        foreach ($events as $event) {
            $eventId = (int)$event['id'];
            $start = strtotime($event['start_time']);
            $end = strtotime($event['end_time']);
            $duration_minutes = ($end - $start) / 60;

            if ($duration_minutes <= 0) {
                $this->db->prepare("UPDATE discord_events SET attendance_checked = 1 WHERE id = ?")->execute([$eventId]);
                continue;
            }

            $min_minutes = $duration_minutes * ($thresholdPercent / 100);

            // Step 1: Promote present 'maybe' users to 'accepted'
            $stmt_promote = $this->db->prepare("
                UPDATE discord_event_signups
                SET status = '" . EventSubscriptionStatus::ACCEPTED->value . "'
                WHERE event_id = :eid
                AND status = '" . EventSubscriptionStatus::MAYBE->value . "'
                AND minutes_present >= :min_mins
            ");
            $stmt_promote->execute([
                'eid' => $eventId,
                'min_mins' => $min_minutes
            ]);

            // Step 2: Demote non-present users (accepted/maybe with insufficient attendance)
            $stmt_to_demote = $this->db->prepare("
                SELECT user_id 
                FROM discord_event_signups 
                WHERE event_id = :eid 
                AND status IN ('" . EventSubscriptionStatus::ACCEPTED->value . "', '" . EventSubscriptionStatus::MAYBE->value . "')
                AND minutes_present < :min_mins
            ");
            $stmt_to_demote->execute([
                'eid' => $eventId,
                'min_mins' => $min_minutes
            ]);
            $users_to_demote = $stmt_to_demote->fetchAll(PDO::FETCH_COLUMN);

            $users_to_delete = []; // Track physically deleted users for cleanup

            if (!empty($users_to_demote)) {
                $placeholders = implode(',', array_fill(0, count($users_to_demote), '?'));
                $allow_decline = (bool)($event['allow_decline'] ?? true);
                $allow_remove = (bool)($event['allow_remove'] ?? false);

                if ($allow_decline) {
                    // Set status to 'declined'
                    $stmt_upd = $this->db->prepare("UPDATE discord_event_signups SET status = '" . EventSubscriptionStatus::DECLINED->value . "' WHERE event_id = ? AND user_id IN ($placeholders)");
                    $stmt_upd->execute(array_merge([$eventId], $users_to_demote));
                } elseif ($allow_remove) {
                    // Set status to 'removed' (keep the record)
                    $stmt_upd = $this->db->prepare("UPDATE discord_event_signups SET status = '" . EventSubscriptionStatus::REMOVED->value . "' WHERE event_id = ? AND user_id IN ($placeholders)");
                    $stmt_upd->execute(array_merge([$eventId], $users_to_demote));
                } else {
                    // Extreme fallback: physically delete the record
                    $stmt_del = $this->db->prepare("DELETE FROM discord_event_signups WHERE event_id = ? AND user_id IN ($placeholders)");
                    $stmt_del->execute(array_merge([$eventId], $users_to_demote));
                    $users_to_delete = $users_to_demote;
                }

                // Step 3: Clean up assignments and squads for demoted users
                // For declined/removed users, remove their assignments and squad memberships
                // For deleted users, also remove (they no longer have signup records)
                $stmt_del_assign = $this->db->prepare("DELETE FROM discord_event_assignments WHERE event_id = ? AND user_id IN ($placeholders)");
                $stmt_del_assign->execute(array_merge([$eventId], $users_to_demote));

                $stmt_del_squad = $this->db->prepare("
                    DELETE FROM discord_event_squad_members 
                    USING discord_event_squads s 
                    WHERE discord_event_squad_members.squad_id = s.id 
                    AND s.event_id = ? AND discord_event_squad_members.user_id IN ($placeholders)
                ");
                $stmt_del_squad->execute(array_merge([$eventId], $users_to_demote));

                $this->updatePublishedSquadsData($eventId);
                $this->updatePublishedAssignmentsData($eventId);
            }

            $this->db->prepare("UPDATE discord_events SET attendance_checked = 1 WHERE id = ?")->execute([$eventId]);

            // Fetch fresh event data for the bot
            $parts = $this->getEventParticipants($eventId);
            $stmt_json = $this->db->prepare("SELECT published_assignments_data, published_squads_data, published_useful_vehicle_ids, c.allow_join, c.allow_maybe, c.allow_decline, c.allow_remove FROM discord_events e LEFT JOIN discord_events_category c ON e.category = c.id WHERE e.id = ?");
            $stmt_json->execute([$eventId]);
            $ev_row = $stmt_json->fetch(PDO::FETCH_ASSOC);

            $useful_vehicles_str = $this->getUsefulVehiclesString($ev_row['published_useful_vehicle_ids'] ?? null);

            $finalized_events[] = [
                'id' => $eventId,
                'channel_id' => $event['discord_channel_id'],
                'message_id' => $event['discord_message_id'],
                'allow_join' => (bool)($ev_row['allow_join'] ?? true),
                'allow_maybe' => (bool)($ev_row['allow_maybe'] ?? false),
                'allow_decline' => (bool)($ev_row['allow_decline'] ?? true),
                'allow_remove' => (bool)($ev_row['allow_remove'] ?? true),
                'roster' => [
                    'accepted' => $parts['accepted'] ?? [],
                    'maybe' => $parts['maybe'] ?? [],
                    'declined' => $parts['declined'] ?? []
                ],
                'assignments' => !empty($ev_row['published_assignments_data']) ? json_decode($ev_row['published_assignments_data'], true) : [],
                'squads' => !empty($ev_row['published_squads_data']) ? json_decode($ev_row['published_squads_data'], true) : [],
                'useful_vehicles' => $useful_vehicles_str
            ];
        }

        return ['processed' => count($events), 'finalized_events' => $finalized_events];
    }

    /**
     * Get operation IDs for events where the specific user is the creator 
     * and the event category supports the given role as a manager.
     */
    public function getOperationIdsByManagerAndRole(int $userId, string $role): array
    {
        $stmt = $this->db->prepare("
            SELECT DISTINCT de.operation_id
            FROM discord_events de
            JOIN discord_events_category dec ON de.category = dec.id
            WHERE de.operation_id IS NOT NULL 
              AND de.creator_id = ?
              AND LOWER(dec.roles) LIKE ?
        ");
        $stmt->execute([$userId, '%\"' . strtolower(trim($role)) . '\"%']);
        
        $ids = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        return array_map('intval', $ids);
    }
    /**
     * Check if a user can add a transaction to an EVENT operation.
     *
     * Rules:
     * - Admin/Banker always allowed
     * - If operation has linked events → user must have participated in at least one
     * - If operation has NO linked events (generic org op) → user must have participated
     *   in at least one sell_group event (unlinked)
     * - If operationId is null (new operation) → user must have participated in at
     *   least one sell_group event OR be creator/participant of unassigned events
     *
     * @param int $userId
     * @param int|null $operationId Null means creating a new operation
     * @return bool
     */
    public function canUserAddToEventOperation(int $userId, ?int $operationId = null): bool
    {
        // Admin and Banker always allowed
        if (\user_can(\App\Enum\SystemRole::ADMIN) || \user_can(\App\Enum\SystemRole::BANKER)) {
            return true;
        }

        $participatingEventIds = $this->getParticipatingEventIds($userId);

        if ($operationId !== null && $operationId > 0) {
            // Check against a specific existing operation
            $linkedEvents = $this->getEventsByOperationId($operationId);

            if (!empty($linkedEvents)) {
                // Rule 1: Operation has linked events — user must have participated in at least one
                $linkedEventIds = array_map('intval', array_column($linkedEvents, 'id'));
                return !empty(array_intersect($participatingEventIds, $linkedEventIds));
            } else {
                // Rule 2: No linked events — generic org operation, check sell_group participation
                $sellGroupEvents = $this->getEventsBySellGroup();
                if ($sellGroupEvents === null || empty($sellGroupEvents)) {
                    return false;
                }
                $sellGroupEventIds = array_map('intval', array_column($sellGroupEvents, 'id'));
                return !empty(array_intersect($participatingEventIds, $sellGroupEventIds));
            }
        }

        // Rule for new operation (operationId is null)
        // User must have participated in at least one sell_group event
        // OR be creator/participant of unassigned events
        $sellGroupEvents = $this->getEventsBySellGroup();
        if ($sellGroupEvents !== null && !empty($sellGroupEvents)) {
            $sellGroupEventIds = array_map('intval', array_column($sellGroupEvents, 'id'));
            if (!empty(array_intersect($participatingEventIds, $sellGroupEventIds))) {
                return true;
            }
        }

        // Also allow if user is creator/participant of unassigned events
        $unassignedEvents = $this->getUnassignedEventsByCreatorOrParticipants($userId);
        return !empty($unassignedEvents);
    }

    // -------------------------------------------------------------------------
    // Collaboration: event sharing hooks
    // -------------------------------------------------------------------------

    /**
     * Count accepted+maybe participants for an event.
     */
    public function countAcceptedParticipants(int $eventId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM discord_event_signups
             WHERE event_id = :eid
               AND status IN ('"
            . EventSubscriptionStatus::ACCEPTED->value . "', '"
            . EventSubscriptionStatus::MAYBE->value . "')"
        );
        $stmt->execute([':eid' => $eventId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Push participant count to the portal for a shared event.
     * Called from signupUser() and from the cron job.
     * Pushes to ALL active share rows for the event (broadcast + targeted).
     */
    public function pushCollabParticipantCount(int $eventId, ?int $shareId = null): void
    {
        try {
            $count = $this->countAcceptedParticipants($eventId);
            $vehicleList = $this->buildVehicleList($eventId);
            $eventCollab = new EventCollabService();

            if ($shareId !== null && $shareId > 0) {
                // Push to the specific share_id (legacy path from signupUser)
                $eventCollab->updateParticipants($shareId, $count, $vehicleList);
            }

            // Also push to ALL active shares for this event (multi-row support)
            $sharesResult = $eventCollab->getEventSharesForEvent((string)$eventId);
            $shares = $sharesResult['shares'] ?? [];
            foreach ($shares as $share) {
                $sid = (int)($share['id'] ?? 0);
                if ($sid > 0 && $sid !== $shareId) {
                    $eventCollab->updateParticipants($sid, $count, $vehicleList);
                }
            }
        } catch (\Throwable $e) {
            error_log("pushCollabParticipantCount failed: " . $e->getMessage());
        }
    }

    /**
     * Push all shared events' participant counts to the portal (cron safety net).
     */
    public function pushAllCollabParticipantCounts(): void
    {
        $stmt = $this->db->query(
            'SELECT id, collab_share_id FROM discord_events
             WHERE collab_share_id IS NOT NULL'
        );
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $this->pushCollabParticipantCount((int)$row['id'], (int)$row['collab_share_id']);
        }
    }

    /**
     * Build a portable event_data snapshot for sharing.
     */
    public function buildEventDataSnapshot(int $eventId): array
    {
        $event = $this->getEventById($eventId);
        if ($event === null) {
            return [];
        }

        $imageBase64 = null;
        if (!empty($event['image'])) {
            $raw = $this->byteaToBinary($event['image']);
            if ($raw !== null) {
                $imageBase64 = base64_encode($raw);
            }
        }

        $vehicleList = $this->buildVehicleList($eventId);

        return [
            'title'         => $event['name'] ?? '',
            'description'   => $event['description'] ?? '',
            'image_base64'  => $imageBase64,
            'start_time'    => $event['start_time'] ?? null,
            'end_time'      => $event['end_time'] ?? null,
            'location_type' => $event['location_type'] ?? null,
            'location_name' => $event['location_name'] ?? null,
            'vehicle_list'  => $vehicleList,
        ];
    }

    /**
     * Build vehicle list from event assignments (names + counts, no user info).
     */
    public function buildVehicleList(int $eventId): array
    {
        $assignments = $this->getGeneratedAssignmentsData($eventId);
        $vehicleCounts = [];
        foreach ($assignments as $a) {
            $name = $a['vehicle_name'] ?? '';
            if ($name === '') {
                continue;
            }
            if (!isset($vehicleCounts[$name])) {
                $vehicleCounts[$name] = 0;
            }
            $vehicleCounts[$name]++;
        }
        $list = [];
        foreach ($vehicleCounts as $name => $count) {
            $list[] = ['vehicle_name' => $name, 'count' => $count];
        }
        return $list;
    }

    /**
     * Convert a PostgreSQL bytea value to binary string.
     */
    private function byteaToBinary($value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            if (str_starts_with($value, '\x')) {
                return hex2bin(substr($value, 2));
            }
            return $value;
        }
        if (is_resource($value)) {
            return stream_get_contents($value);
        }
        return null;
    }

    /**
     * Push event_data update to portal when sender edits a shared event.
     * Pushes to ALL active share rows for the event (broadcast + targeted).
     */
    public function pushCollabEventDataUpdate(int $eventId): void
    {
        $event = $this->getEventById($eventId);
        if ($event === null || empty($event['collab_share_id']) || (int)$event['is_shared_copy'] === 1) {
            return;
        }

        try {
            $eventData = $this->buildEventDataSnapshot($eventId);
            $eventCollab = new EventCollabService();

            // Push to ALL active shares for this event (multi-row support)
            $sharesResult = $eventCollab->getEventSharesForEvent((string)$eventId);
            $shares = $sharesResult['shares'] ?? [];
            if (!empty($shares)) {
                foreach ($shares as $share) {
                    $sid = (int)($share['id'] ?? 0);
                    if ($sid > 0) {
                        $eventCollab->updateEventShareData($sid, $eventData);
                    }
                }
            } else {
                // Fallback: push to the stored collab_share_id only
                $eventCollab->updateEventShareData((int)$event['collab_share_id'], $eventData);
            }
        } catch (\Throwable $e) {
            error_log("pushCollabEventDataUpdate failed: " . $e->getMessage());
        }
    }

    /**
     * Withdraw or cancel a share when an event is deleted.
     */
    public function handleCollabEventDeletion(int $eventId): void
    {
        $event = $this->getEventById($eventId);
        if ($event === null || empty($event['collab_share_id'])) {
            return;
        }

        try {
            $eventCollab = new EventCollabService();
            if ((int)$event['is_shared_copy'] === 1) {
                // Recipient deleting their copy → withdraw
                $eventCollab->withdrawEventShare((int)$event['collab_share_id']);
            } else {
                // Sender deleting original → cancel ALL shares for this event.
                // An event may have multiple share rows (broadcast + targeted),
                // so we fetch all active shares by original_event_ref and cancel
                // each one individually.
                $sharesResult = $eventCollab->getEventSharesForEvent((string)$eventId);
                $shares = $sharesResult['shares'] ?? [];
                if (!empty($shares)) {
                    foreach ($shares as $share) {
                        $sid = (int)($share['id'] ?? 0);
                        if ($sid > 0) {
                            $eventCollab->cancelEventShare($sid);
                        }
                    }
                } else {
                    // Fallback: cancel by the stored collab_share_id only
                    $eventCollab->cancelEventShare((int)$event['collab_share_id']);
                }
            }
        } catch (\Throwable $e) {
            error_log("handleCollabEventDeletion failed: " . $e->getMessage());
        }
    }
}