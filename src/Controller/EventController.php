<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Enum\LocationType;
use App\Service\EventService;
use App\Service\EventCategoryService;
use App\Model\User;
use App\Enum\SystemRole;

class EventController extends Controller
{
    private EventService $eventService;
    private \App\Service\UserService $userService;
    private EventCategoryService $eventCategoryService;

    public function __construct()
    {
        $this->eventService = new EventService();
        $this->userService = new \App\Service\UserService();
        $this->eventCategoryService = new EventCategoryService();
    }

    /**
     * Helper to get categories the user is allowed to manage based on their roles
     */
    protected function getManageableCategories(User $user): array
    {
        $categories = $this->eventCategoryService->getAll();
        
        if (user_can(SystemRole::ADMIN)) {
            return $categories;
        }

        $userRoles = $user->getRolesArray();

        $manageable = [];
        foreach ($categories as $cat) {
            $catRoles = $cat->getRolesArray();
            
            // Check if either have matching discord role IDs, OR if cat has system_roles that the user has
            foreach ($catRoles as $roleStr) {
                // If it matches a system role string directly (since we just changed the UI to save system_roles)
                $sysRole = SystemRole::tryFrom($roleStr);
                if ($sysRole && user_can($sysRole)) {
                    $manageable[] = $cat;
                    break;
                }
                // Fallback for old discord_role_id
                if (in_array($roleStr, $userRoles)) {
                    $manageable[] = $cat;
                    break;
                }
            }
        }

        return $manageable;
    }

    public function index(): void
    {
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/login');
        }
        $user = $this->userService->find((int)$_SESSION['user_id']);
        if (!$user) {
            $this->redirect('/login');
        }

        // Recupera sia eventi attivi per gli utenti normali sia gli eventi storici? 
        // L'utente dice: "Gli utenti senza privilegi... visualizzare solo gli eventi attivi... 
        // Gli utenti con privilegi... possono anche creare/modificare/eliminare"
        $events = $this->eventService->getActiveEvents($user->id);
        
        // Filtra eventi non pubblicati (visibili solo ad admin e creatore)
        $isAdmin = user_can(SystemRole::ADMIN);
        $events = array_filter($events, function($e) use ($user, $isAdmin) {
            $isPublished = !empty($e['discord_event_id']);
            if ($isPublished) {
                return true;
            }
            return $isAdmin || (int)$e['creator_id'] === $user->id;
        });
        
        $manageableCategories = $this->getManageableCategories($user);
        $manageableIds = array_map(fn($cat) => $cat->id, $manageableCategories);

        $this->render('events/index', [
            'events' => $events,
            'title' => function_exists('trans') ? trans('events.title') : 'Lista Eventi',
            'manageableCategories' => $manageableCategories,
            'manageableIds' => $manageableIds
        ]);
    }

    public function show(): void
    {
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/login');
        }
        $user = $this->userService->find((int)$_SESSION['user_id']);
        if (!$user) {
            $this->redirect('/login');
        }

        $eventId = (int)($_GET['id'] ?? 0);
        if (!$eventId) {
            $this->redirect('/events');
        }

        $event = $this->eventService->getEventWithUserStatus($eventId, $user->id);
        if (!$event) {
            $this->redirect('/events');
            return;
        }

        // Controllo visibilità: eventi non pubblicati sono visibili solo ad admin o creatore
        $isPublished = !empty($event['discord_event_id']);
        if (!$isPublished) {
            if (!user_can(SystemRole::ADMIN) && (int)$event['creator_id'] !== $user->id) {
                $this->addFlash('danger', 'Questo evento non è ancora stato pubblicato ed è visibile solo al suo creatore o agli amministratori.');
                $this->redirect('/events');
                return;
            }
        }

        $manageableCategories = $this->getManageableCategories($user);
        $manageableIds = array_map(fn($cat) => $cat->id, $manageableCategories);

        $canManageEvent = false;
        if (in_array($event['category'], $manageableIds)) {
            if (user_can(SystemRole::ADMIN) || (int)$event['creator_id'] === $user->id) {
                $canManageEvent = true;
            }
        }

        $participants = $this->eventService->getEventParticipants($eventId);
        $hasUnsyncedChanges = $this->eventService->hasUnsyncedChanges($event);

        $squads = $this->eventService->getGeneratedSquadsData($eventId);
        $assignments = $this->eventService->getGeneratedAssignmentsData($eventId);

        $this->render('events/show', [
            'event' => $event,
            'user' => $user,
            'title' => $event['name'],
            'participants' => $participants,
            'manageableIds' => $manageableIds,
            'canManageEvent' => $canManageEvent,
            'hasUnsyncedChanges' => $hasUnsyncedChanges,
            'squads' => $squads,
            'assignments' => $assignments
        ]);
    }

    public function signup(): void
    {
        if (!isset($_SESSION['user_id'])) {
            $this->jsonResponse(['error' => 'Unauthorized'], 401);
            return;
        }
        $user = $this->userService->find((int)$_SESSION['user_id']);
        if (!$user) {
            $this->jsonResponse(['error' => 'Unauthorized'], 401);
            return;
        }

        $eventId = (int)($_POST['event_id'] ?? 0);
        $status = $_POST['status'] ?? '';

        if ($eventId && in_array($status, [\App\Enum\EventSubscriptionStatus::ACCEPTED->value, \App\Enum\EventSubscriptionStatus::DECLINED->value, \App\Enum\EventSubscriptionStatus::MAYBE->value, \App\Enum\EventSubscriptionStatus::REMOVED->value])) {
            $this->eventService->signupUser($eventId, $user->id, $status);
            $this->jsonResponse(['success' => true]);
        } else {
            $this->jsonResponse(['error' => 'Invalid data'], 400);
        }
    }

    // --- CRUD EVENTI (PRIVILEGIATI / ADMIN) ---

    public function create(): void
    {
        if (!isset($_SESSION['user_id'])) $this->redirect('/login');
        $user = $this->userService->find((int)$_SESSION['user_id']);
        
        $categories = $this->getManageableCategories($user);
        if (empty($categories)) {
            $this->addFlash('danger', 'Non hai i permessi per creare eventi.');
            $this->redirect('/events');
            return;
        }

        $uexService = new \App\Service\UexService(); 
        $locations = $uexService->getLocations();

        $this->render('events/form', [
            'pageTitle' => trans('admin.create_event') ?? 'Crea Evento',
            'categories' => $categories,
            'locations' => $locations
        ]);
    }

    public function store(): void
    {
        if (!isset($_SESSION['user_id'])) $this->redirect('/login');
        
        if ($this->isPost()) {
            $user = $this->userService->find((int)$_SESSION['user_id']);
            $manageableIds = array_map(fn($cat) => $cat->id, $this->getManageableCategories($user));
            
            $data = $_POST;

            if (!in_array($data['category'], $manageableIds)) {
                $this->addFlash('danger', 'Non hai i permessi per gestire questa categoria.');
                $this->redirect('/events');
                return;
            }

            if ($this->eventCategoryService->isSellGroup((int)$data['category'])) {
                $data['sell_group'] = 1;
            }
            
            // Calcola end_time da duration (ore)
            $durationHours = (int)($data['duration'] ?? 4);
            $startTs = strtotime($data['start_time']);
            $data['end_time'] = date('Y-m-d H:i:s', $startTs + ($durationHours * 3600));

            // Estrai location da location_data (formato: "<type>|<id>")
            $data['location_type'] = null;
            $data['location_id'] = null;
            if (!empty($data['location_data'])) {
                $parsedLocation = LocationType::parseComposite((string)$data['location_data']);
                if ($parsedLocation !== null) {
                    $data['location_type'] = $parsedLocation['type'];
                    $data['location_id'] = $parsedLocation['id'];
                }
            }

            // Image management using Cropper.js
            $imageBlob = null;
            if (!empty($_POST['cropped_image'])) {
                $imgParts = explode(',', $_POST['cropped_image']);
                if (count($imgParts) > 1) {
                    $rawBytes = base64_decode($imgParts[1]);
                    // Postgres usa il formato hex (\x...) per le stringhe passate come bytea in PDO senza bindParam esplicito
                    $imageBlob = '\x' . bin2hex($rawBytes);
                }
            }
            $data['image'] = $imageBlob;

            try {
                $newId = $this->eventService->createEvent($data, $user->id);
                $this->addFlash('success', 'Evento creato con successo. Attendere sincronizzazione bot.');
                $this->redirect('/events/show?id=' . $newId);
                return;
            } catch (\Exception $e) {
                $this->addFlash('danger', 'Errore: ' . $e->getMessage());
            }

            $this->redirect('/events');
        }
    }

    public function edit(): void
    {
        if (!isset($_SESSION['user_id'])) $this->redirect('/login');
        
        $id = (int)($_GET['id'] ?? 0);
        $event = $this->eventService->getEventById($id);

        if (!$event) {
            $this->addFlash('danger', 'Evento non trovato.');
            $this->redirect('/events');
            return;
        }

        $user = $this->userService->find((int)$_SESSION['user_id']);
        $categories = $this->getManageableCategories($user);
        $manageableIds = array_map(fn($cat) => $cat->id, $categories);

        if (!in_array($event['category'], $manageableIds)) {
            $this->addFlash('danger', 'Accesso negato a questo evento.');
            $this->redirect('/events');
            return;
        }

        if (!user_can(SystemRole::ADMIN) && (int)$event['creator_id'] !== $user->id) {
            $this->addFlash('danger', 'Non hai i permessi per modificare questo evento (solo il creatore o un amministratore possono farlo).');
            $this->redirect('/events');
            return;
        }

        $uexService = new \App\Service\UexService(); 
        $locations = $uexService->getLocations();

        $this->render('events/form', [
            'pageTitle' => trans('admin.edit_event') ?? 'Modifica Evento',
            'categories' => $categories,
            'locations' => $locations,
            'event' => $event
        ]);
    }

    public function update(): void
    {
        if (!isset($_SESSION['user_id'])) $this->redirect('/login');
        
        $id = (int)($_GET['id'] ?? 0);
        if ($this->isPost() && $id > 0) {
            $event = $this->eventService->getEventById($id);
            $data = $_POST;

            if (!$event) {
                $this->redirect('/events');
                return;
            }

            $user = $this->userService->find((int)$_SESSION['user_id']);
            $manageableIds = array_map(fn($cat) => $cat->id, $this->getManageableCategories($user));

            // Check old category
            if (!in_array($event['category'], $manageableIds)) {
                $this->addFlash('danger', 'Non hai i permessi per gestire questo evento.');
                $this->redirect('/events');
                return;
            }
            // Check new category
            if (!in_array($data['category'], $manageableIds)) {
                $this->addFlash('danger', 'Non hai i permessi per spostare l\'evento in questa categoria.');
                $this->redirect('/events');
                return;
            }

            if (!user_can(SystemRole::ADMIN) && (int)$event['creator_id'] !== $user->id) {
                $this->addFlash('danger', 'Non hai i permessi per modificare questo evento (solo il creatore o un amministratore possono farlo).');
                $this->redirect('/events');
                return;
            }
            
            // Calcola end_time da duration (ore)
            $durationHours = (int)($data['duration'] ?? 4);
            $startTs = strtotime($data['start_time']);
            $data['end_time'] = date('Y-m-d H:i:s', $startTs + ($durationHours * 3600));

            // Estrai location da location_data (formato: "<type>|<id>")
            $data['location_type'] = null;
            $data['location_id'] = null;
            if (!empty($data['location_data'])) {
                $parsedLocation = LocationType::parseComposite((string)$data['location_data']);
                if ($parsedLocation !== null) {
                    $data['location_type'] = $parsedLocation['type'];
                    $data['location_id'] = $parsedLocation['id'];
                }
            }

            // Image management using Cropper.js
            $imageBlob = null;
            if (!empty($_POST['cropped_image'])) {
                $imgParts = explode(',', $_POST['cropped_image']);
                if (count($imgParts) > 1) {
                    $rawBytes = base64_decode($imgParts[1]);
                    // Postgres usa il formato hex (\x...) per le stringhe passate come bytea in PDO
                    $imageBlob = '\x' . bin2hex($rawBytes);
                }
            }
            $data['image'] = $imageBlob;

            try {
                $this->eventService->updateEvent($id, $data);
                $this->addFlash('success', 'Evento aggiornato con successo. Attendere sincronizzazione bot.');
                $this->redirect('/events/show?id=' . $id);
                return;
            } catch (\Exception $e) {
                $this->addFlash('danger', 'Errore: ' . $e->getMessage());
            }

            $this->redirect('/events');
        }
    }


    public function delete(): void
    {
        if (!isset($_SESSION['user_id'])) $this->redirect('/login');
        
        $id = (int)($_POST['id'] ?? 0);
        if ($this->isPost() && $id > 0) {
            $event = $this->eventService->getEventById($id);

            if (!$event) {
                $this->redirect('/events');
                return;
            }

            $user = $this->userService->find((int)$_SESSION['user_id']);
            $manageableIds = array_map(fn($cat) => $cat->id, $this->getManageableCategories($user));

            if (!in_array($event['category'], $manageableIds)) {
                $this->addFlash('danger', 'Non hai i permessi per eliminare questo evento.');
                $this->redirect('/events');
                return;
            }

            if (!user_can(SystemRole::ADMIN) && (int)$event['creator_id'] !== $user->id) {
                $this->addFlash('danger', 'Non hai i permessi per eliminare questo evento (solo il creatore o un amministratore possono farlo).');
                $this->redirect('/events');
                return;
            }

            try {
                $this->eventService->deleteEvent($id);
                $this->addFlash('success', 'Evento eliminato con successo. Attendere sincronizzazione bot.');
            } catch (\Exception $e) {
                $this->addFlash('danger', 'Errore: ' . $e->getMessage());
            }

            $this->redirect('/events');
        }
    }

    public function publish(): void
    {
        if (!isset($_SESSION['user_id'])) {
            $this->addFlash('danger', 'Non autorizzato');
            $this->redirect('/login');
            return;
        }
        
        $id = (int)($_POST['id'] ?? 0);
        if ($this->isPost() && $id > 0) {
            $event = $this->eventService->getEventById($id);

            if (!$event) {
                $this->addFlash('danger', 'Evento non trovato');
                $this->redirect('/events');
                return;
            }

            $userService = new \App\Service\UserService();
            $user = $userService->find((int)$_SESSION['user_id']);
            $manageableIds = array_map(fn($cat) => $cat->id, $this->getManageableCategories($user));

            if (!in_array($event['category'], $manageableIds)) {
                $this->addFlash('danger', 'Non hai i permessi per gestire questa categoria.');
                $this->redirect('/events');
                return;
            }

            if (!user_can(SystemRole::ADMIN) && (int)$event['creator_id'] !== $user->id) {
                $this->addFlash('danger', 'Non hai i permessi per pubblicare questo evento (solo il creatore o un amministratore possono farlo).');
                $this->redirect('/events');
                return;
            }

            try {
                $this->eventService->publishEventToDiscord($id);
                $this->addFlash('success', 'Evento pubblicato con successo su Discord!');
            } catch (\Exception $e) {
                $this->addFlash('danger', 'Errore: ' . $e->getMessage());
            }
            $this->redirect('/events/show?id=' . $id);
        } else {
            $this->addFlash('danger', 'Richiesta non valida');
            $this->redirect('/events');
        }
    }
}
