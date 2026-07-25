<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Core\Controller;
use App\Enum\SystemRole;
use App\Service\DiscordService;
use App\Service\EventCategoryService;
use App\Service\EventService;
use App\Service\UserService;

class EventApiController extends Controller
{
    public function __construct()
    {
    }

    /**
     * Get Discord channels from the bot for admin UI dropdowns.
     * Requires authenticated admin user (session-based).
     */
    public function getDiscordChannels(): void
    {
        if (!isset($_SESSION['user_id']) || !user_can(SystemRole::ADMIN)) {
            $this->jsonResponse(['error' => trans('api.errors.unauthorized')], 403);
            return;
        }

        $discordService = new DiscordService();
        $channels = $discordService->getChannels();

        $this->jsonResponse(['channels' => $channels]);
    }

    /**
     * Get channels for discord event categories (replaces discord_get_event_channels.php)
     */
    public function getChannels(): void
    {
        $categoryService = new EventCategoryService();
        $channels = $categoryService->getDistinctChannelIds();

        // Convert bigints to strings to avoid precision loss on JSON parsing in Python
        $channels = array_map('strval', $channels);

        $this->jsonResponse(['status' => 'ok', 'channels' => $channels]);
    }

    /**
     * Save subscription from discord bot (replaces discord_event_signup.php)
     */
    public function saveSubscription(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        
        $discord_message_id = $data['message_id'] ?? null;
        $discord_id = $data['discord_id'] ?? null;
        $status = $data['status'] ?? null; // accepted, declined, maybe
        $force_expired = $data['force_expired'] ?? false;

        // Ensure string types — bot may send these as integers in JSON
        if ($discord_id !== null) {
            $discord_id = (string)$discord_id;
        }
        if ($discord_message_id !== null) {
            $discord_message_id = (string)$discord_message_id;
        }

        if (!$discord_message_id || !$discord_id || !$status) {
            $this->jsonResponse(['error' => trans('api.errors.missing_parameters')], 400);
            return;
        }

        // Trova l'evento dal message_id
        $eventService = new \App\Service\EventService();
        $event = $eventService->getEventByMessageId((string)$discord_message_id);
        
        if (!$event) {
            $this->jsonResponse(['error' => trans('api.errors.event_not_found')], 404);
            return;
        }
        $eventId = $event['id'];

        // Check expiration
        $end_ts = $event['end_time'] ? strtotime($event['end_time']) : (strtotime($event['start_time']) + 3600);
        if (time() > $end_ts && !$force_expired) {
            $this->jsonResponse(['error' => trans('api.errors.event_ended')], 403);
            return;
        }

        // Trova l'utente o provane la creazione al volo dal payload
        $user_data = $data['user_data'] ?? [];
        $userService = new \App\Service\UserService();
        $user = $userService->findOrCreateFromDiscord((string)$discord_id, $user_data);
        $userId = $user ? $user->getId() : null;

        if (!$userId) {
            $this->jsonResponse(['error' => trans('api.errors.user_not_registered')], 404);
            return;
        }

        $success = $eventService->signupUser($eventId, $userId, $status, false);

        // Recupera Roster Aggiornato tramite EventService
        $participants = $eventService->getEventParticipants($eventId);
        
        $cleanedData = $eventService->cleanPublishedData($eventId, $event);
        $squads = $cleanedData['squads'];
        $assignments = $cleanedData['assignments'];

        $this->jsonResponse([
            'status' => 'ok',
            'allow_join' => (bool)($event['allow_join'] ?? true),
            'allow_maybe' => (bool)($event['allow_maybe'] ?? false),
            'allow_decline' => (bool)($event['allow_decline'] ?? true),
            'accepted' => $participants[\App\Enum\EventSubscriptionStatus::ACCEPTED->value] ?? [],
            'maybe' => $participants[\App\Enum\EventSubscriptionStatus::MAYBE->value] ?? [],
            'declined' => $participants[\App\Enum\EventSubscriptionStatus::DECLINED->value] ?? [],
            'assignments' => $assignments,
            'squads' => $squads,
            // Cross-org: pass the share id so the bot can refresh the
            // participating-orgs header message after a signup change.
            'collab_share_id' => (int)($event['collab_share_id'] ?? 0) ?: null,
            'is_shared_copy' => (int)($event['is_shared_copy'] ?? 0) === 1,
        ]);
    }

    /**
     * Mark presence from Discord voice channel (replaces presence.php)
     */
    public function markPresence(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $action = $data['action'] ?? '';
        $eventService = new \App\Service\EventService();

        if ($action === 'get_active_events') {
            $events = $eventService->getActiveEventsForBot();
            $this->jsonResponse(['status' => 'ok', 'events' => $events]);
            return;
        }

        if ($action === 'update_presence') {
            $eventId = $data['event_id'] ?? null;
            $discordIds = $data['discord_ids'] ?? [];
            $increment = isset($data['increment']) ? floatval($data['increment']) : 1;

            if ($eventId && !empty($discordIds)) {
                $updated = $eventService->updatePresences((int)$eventId, $discordIds, $increment);
                $this->jsonResponse(['status' => 'ok', 'updated' => $updated]);
                return;
            }
            $this->jsonResponse(['status' => 'ok', 'updated' => 0]);
            return;
        }
        
        if ($action === 'finalize_events') {
            $threshold_percent = isset($data['threshold_percent']) ? floatval($data['threshold_percent']) : 0;
            if ($threshold_percent <= 0) {
                $this->jsonResponse(['error' => trans('api.errors.invalid_threshold')], 400);
                return;
            }

            $result = $eventService->finalizeEndedEvents($threshold_percent);
            $this->jsonResponse(array_merge(['status' => 'ok'], $result));
            return;
        }

        $this->jsonResponse(['error' => trans('api.errors.invalid_action')], 400);
    }
}
