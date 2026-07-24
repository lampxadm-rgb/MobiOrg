<?php

declare(strict_types=1);

namespace App\Core;

use App\Enum\SystemRole;
use App\Model\User;
use App\Service\EventCategoryService;
use App\Service\EventService;

/**
 * EventContextTrait
 *
 * Centralizes event permission logic shared across event-related controllers:
 * - EventController, EventSquadController, EventAssignmentController, AdminEventController
 *
 * Provides:
 * - getManageableCategories(User $user): categories the user can manage (admin or role-matched)
 * - getManageableCategoryIds(User $user): convenience wrapper returning just IDs
 * - getEventAndCheckPerms(int $eventId): loads event, checks admin/creator/manager, redirects on failure
 *
 * The trait expects the consuming controller to have $eventService and $eventCategoryService
 * properties (or it will lazy-instantiate them).
 */
trait EventContextTrait
{
    protected function getEventCategoryService(): EventCategoryService
    {
        if (!isset($this->eventCategoryService)) {
            $this->eventCategoryService = new EventCategoryService();
        }
        return $this->eventCategoryService;
    }

    protected function getEventService(): EventService
    {
        if (!isset($this->eventService)) {
            $this->eventService = new EventService();
        }
        return $this->eventService;
    }

    /**
     * Get categories the user is allowed to manage based on their roles.
     *
     * Admin → all categories.
     * Others → categories whose roles match the user's system roles or Discord role IDs.
     *
     * @return array<Category|int|array>  Array of category objects/arrays (depends on EventCategoryService::getAll())
     */
    protected function getManageableCategories(User $user): array
    {
        $categories = $this->getEventCategoryService()->getAll();

        if (user_can(SystemRole::ADMIN)) {
            return $categories;
        }

        $userRoles = $user->getRolesArray();
        $manageable = [];

        foreach ($categories as $cat) {
            $catRoles = $this->extractCategoryRoles($cat);
            foreach ($catRoles as $roleStr) {
                // Match against SystemRole enum (new-style system_roles)
                $sysRole = SystemRole::tryFrom($roleStr);
                if ($sysRole && user_can($sysRole)) {
                    $manageable[] = $cat;
                    break;
                }
                // Fallback: match against Discord role IDs (old-style)
                if (in_array($roleStr, $userRoles, true)) {
                    $manageable[] = $cat;
                    break;
                }
            }
        }

        return $manageable;
    }

    /**
     * Convenience: return just the manageable category IDs.
     */
    protected function getManageableCategoryIds(User $user): array
    {
        return array_map(
            fn($cat) => is_object($cat) ? $cat->id : (int)($cat['id'] ?? 0),
            $this->getManageableCategories($user)
        );
    }

    /**
     * Load an event and check that the user has permission to manage it.
     *
     * Permission granted if: ADMIN, event creator, or manager of the event's category.
     * On failure: adds a flash message and redirects (exits).
     *
     * @return array  The event array (never returns on failure — exits via redirect)
     */
    protected function getEventAndCheckPerms(int $eventId, ?User $user = null): array
    {
        if (!$eventId) {
            $this->addFlash('error', trans('events.messages.invalid_event_id'));
            $this->redirect('/events');
            exit;
        }

        $event = $this->getEventService()->getEventById($eventId);

        if (!$event) {
            $this->addFlash('error', trans('events.messages.not_found'));
            $this->redirect('/events');
            exit;
        }

        if ($user === null) {
            $user = $this->getCurrentUserForEvent();
        }

        $isAdmin = user_can(SystemRole::ADMIN);
        $isCreator = ((int)$event['creator_id'] === ($user->id ?? 0));
        $manageableIds = $this->getManageableCategoryIds($user);
        $isManager = in_array($event['category'], $manageableIds, true);

        // CAPTAIN capability: squad/assignment management on published, non-UNIT_ROLE events.
        // A CAPTAIN can manage squads and vehicle assignments (and trigger the
        // "Aggiorna" re-sync) for any event whose category is NOT a unit-role
        // category.  Unit-role (personal/unit) events remain exclusive to the
        // creator and administrators.  The unit-role check is delegated to
        // EventCategoryService (SRP — the service owns category business logic).
        $isCaptain = user_can(SystemRole::CAPTAIN)
            && !$this->getEventCategoryService()->isUnitRoleCategory((int)$event['category']);

        if (!$isAdmin && !$isCreator && !$isManager && !$isCaptain) {
            $this->addFlash('error', trans('events.messages.no_manage_event_permission'));
            $this->redirect('/events/show?id=' . $eventId);
            exit;
        }

        return $event;
    }

    /**
     * Extract roles array from a category (handles both object and array formats).
     */
    private function extractCategoryRoles($cat): array
    {
        if (is_object($cat)) {
            return method_exists($cat, 'getRolesArray')
                ? $cat->getRolesArray()
                : (json_decode($cat->roles ?? '[]', true) ?: []);
        }
        if (is_array($cat)) {
            $roles = $cat['roles'] ?? '[]';
            return is_array($roles) ? $roles : (json_decode($roles, true) ?: []);
        }
        return [];
    }

    /**
     * Get the current authenticated user for event permission checks.
     * Override in controllers that already have $this->user.
     */
    private function getCurrentUserForEvent(): ?User
    {
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            return null;
        }
        $userService = new \App\Service\UserService();
        return $userService->find((int)$userId);
    }
}