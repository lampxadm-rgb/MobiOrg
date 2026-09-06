<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Enum\LicenceAssignmentType;
use App\Enum\SystemRole;
use App\Service\LicenceService;
use App\Service\LoggerService;
use App\Service\UserService;

/**
 * LicenceController
 *
 * Single-page vehicle driving licences: GET /licences shows the catalogue to
 * every authenticated user; the page embeds the management section (CRUD,
 * ADMIN-only) and the assignment section (ADMIN + Discord roles enabled via
 * the /admin/roles toggle) as HTMX-loaded partials.
 *
 * Permission model (re-checked server-side per action):
 * - Catalogue (index)          → any authenticated user (router auth guard)
 * - CRUD (create/update/delete) → ADMIN only (user_can)
 * - Assign/revoke              → ADMIN or LicenceService::userCanAssign()
 */
class LicenceController extends Controller
{
    private LicenceService $licenceService;

    public function __construct()
    {
        $this->licenceService = new LicenceService();
    }

    /**
     * Catalogue + management shell. Authenticated users only (route is NOT
     * in $publicRoutes — the router-level requireAuthOrRedirect covers guests).
     */
    public function index()
    {
        $licences = $this->licenceService->getAllLicences();
        $vehiclesByLicence = $this->licenceService->getVehiclesForLicencesBatch($licences);

        $currentUserId = (int)($_SESSION['user_id'] ?? 0);
        $myLicenceIds = [];
        if ($currentUserId > 0) {
            foreach ($this->licenceService->getLicencesForUser($currentUserId) as $row) {
                $myLicenceIds[(int)$row['id']] = true;
            }
        }

        $canAssign = $this->licenceService->userCanAssign($_SESSION['user_roles'] ?? []);

        // Username list for the assign modal datalist. Loaded only for
        // assigners (ADMIN + enabled Discord roles): regular users viewing
        // the catalogue never need the full username list.
        $assignableUsers = $canAssign ? (new UserService())->findAll() : [];

        $this->render('licences/index', [
            'pageTitle'          => trans('licences.title'),
            'licences'           => $licences,
            'vehiclesByLicence'  => $vehiclesByLicence,
            'myLicenceIds'       => $myLicenceIds,
            'canManage'          => user_can(SystemRole::ADMIN),
            'canAssign'          => $canAssign,
            'assignableUsers'    => $assignableUsers,
        ]);
    }

    // =========================================================================
    // CRUD (ADMIN only)
    // =========================================================================

    public function create()
    {
        if (!user_can(SystemRole::ADMIN)) {
            $this->addFlash('danger', trans('licences.errors.not_authorized'));
            $this->redirect('/licences');
            return;
        }

        try {
            $licenceId = $this->licenceService->createLicence($this->licencePayloadFromPost(), (int)$_SESSION['user_id']);
            (new LoggerService())->info('ADMIN', 'Created licence', [
                'licence_id' => $licenceId,
                'code'       => strtoupper(trim($this->getPostString('code'))),
            ]);
            $this->addFlash('success', trans('licences.flash_created'));
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('danger', $e->getMessage());
        } catch (\Exception $e) {
            (new LoggerService())->error('ADMIN', 'Failed to create licence', ['error' => $e->getMessage()]);
            $this->addFlash('danger', trans('licences.errors.save_failed'));
        }
        $this->redirect('/licences');
    }

    public function update()
    {
        if (!user_can(SystemRole::ADMIN)) {
            $this->addFlash('danger', trans('licences.errors.not_authorized'));
            $this->redirect('/licences');
            return;
        }

        $licenceId = $this->getInt('licence_id', 0);
        if ($licenceId <= 0 || $this->licenceService->getLicenceById($licenceId) === null) {
            $this->addFlash('danger', trans('licences.errors.not_found'));
            $this->redirect('/licences');
            return;
        }

        try {
            $this->licenceService->updateLicence($licenceId, $this->licencePayloadFromPost());
            (new LoggerService())->info('ADMIN', 'Updated licence', ['licence_id' => $licenceId]);
            $this->addFlash('success', trans('licences.flash_updated'));
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('danger', $e->getMessage());
        } catch (\Exception $e) {
            (new LoggerService())->error('ADMIN', 'Failed to update licence', ['error' => $e->getMessage()]);
            $this->addFlash('danger', trans('licences.errors.save_failed'));
        }
        $this->redirect('/licences');
    }

    public function delete()
    {
        if (!user_can(SystemRole::ADMIN)) {
            $this->addFlash('danger', trans('licences.errors.not_authorized'));
            $this->redirect('/licences');
            return;
        }

        $licenceId = $this->getInt('licence_id', 0);
        if ($licenceId <= 0) {
            $this->addFlash('danger', trans('licences.errors.not_found'));
            $this->redirect('/licences');
            return;
        }

        if ($this->licenceService->deleteLicence($licenceId)) {
            (new LoggerService())->info('ADMIN', 'Deleted licence', ['licence_id' => $licenceId]);
            $this->addFlash('success', trans('licences.flash_deleted'));
        } else {
            $this->addFlash('danger', trans('licences.errors.not_found'));
        }
        $this->redirect('/licences');
    }

    /**
     * HTMX live preview of the auto-filter vehicle list.
     * GET /licences/preview (hx-include of the licence form):
     *   career_filter[], role_filter[], size_filter[] (PHP array notation)
     */
    public function previewVehicles()
    {
        $careers = $this->getStringList('career_filter');
        $roles = $this->getStringList('role_filter');
        $sizes = array_map('intval', $this->getStringList('size_filter'));

        $vehicles = $this->licenceService->previewVehicles($careers, $roles, $sizes);
        $this->renderPartial('licences/partials/licence_vehicle_preview', [
            'vehicles' => $vehicles,
        ]);
    }

    // =========================================================================
    // Assignment (ADMIN + enabled roles)
    // =========================================================================

    public function assign()
    {
        if (!$this->licenceService->userCanAssign($_SESSION['user_roles'] ?? [])) {
            $this->addFlash('danger', trans('licences.errors.not_authorized'));
            $this->redirect('/licences');
            return;
        }

        $licenceId = $this->getInt('licence_id', 0);
        $username = trim($this->getPostString('username', ''));
        $userId = $this->getInt('user_id', 0);

        if ($licenceId <= 0 || $this->licenceService->getLicenceById($licenceId) === null) {
            $this->addFlash('danger', trans('licences.errors.not_found'));
            $this->redirect('/licences');
            return;
        }

        // Resolve user: explicit id (autocomplete) or username fallback.
        if ($userId <= 0 && $username !== '') {
            $userId = $this->licenceService->findUserIdByUsername($username) ?? 0;
        }
        if ($userId <= 0) {
            $this->addFlash('danger', trans('licences.errors.user_not_found'));
            $this->redirect('/licences');
            return;
        }

        if ($this->licenceService->assignLicence($userId, $licenceId, (int)$_SESSION['user_id'])) {
            (new LoggerService())->info('LICENCE', 'Assigned licence', [
                'licence_id' => $licenceId,
                'user_id'    => $userId,
                'by'         => $_SESSION['user_id'] ?? null,
            ]);
            $this->addFlash('success', trans('licences.flash_assigned'));
        } else {
            $this->addFlash('warning', trans('licences.flash_already_assigned'));
        }
        $this->redirect('/licences');
    }

    public function revoke()
    {
        if (!$this->licenceService->userCanAssign($_SESSION['user_roles'] ?? [])) {
            $this->addFlash('danger', trans('licences.errors.not_authorized'));
            $this->redirect('/licences');
            return;
        }

        $licenceId = $this->getInt('licence_id', 0);
        $userId = $this->getInt('user_id', 0);

        if ($licenceId <= 0 || $userId <= 0) {
            $this->addFlash('danger', trans('licences.errors.not_found'));
            $this->redirect('/licences');
            return;
        }

        if ($this->licenceService->revokeLicence($userId, $licenceId)) {
            (new LoggerService())->info('LICENCE', 'Revoked licence', [
                'licence_id' => $licenceId,
                'user_id'    => $userId,
                'by'         => $_SESSION['user_id'] ?? null,
            ]);
            $this->addFlash('success', trans('licences.flash_revoked'));
        } else {
            $this->addFlash('danger', trans('licences.errors.not_found'));
        }
        $this->redirect('/licences');
    }

    /**
     * HTMX: holders list for the assign modal.
     * GET /licences/holders?licence_id=
     */
    public function holders()
    {
        $licenceId = $this->getQueryInt('licence_id', 0);
        $this->renderPartial('licences/partials/licence_holders', [
            'licence' => $licenceId > 0 ? $this->licenceService->getLicenceById($licenceId) : null,
            'holders' => $licenceId > 0 ? $this->licenceService->getLicenceHolders($licenceId) : [],
        ]);
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Build the licence data payload from $_POST (create/update).
     *
     * @return array<string, mixed>
     */
    private function licencePayloadFromPost(): array
    {
        $type = $this->getPostString('assignment_type', LicenceAssignmentType::MANUAL->value);
        if (LicenceAssignmentType::tryFrom($type) === null) {
            $type = LicenceAssignmentType::MANUAL->value;
        }

        return [
            'code'            => $this->getPostString('code'),
            'name'            => $this->getPostString('name'),
            'description'     => $this->getPostString('description'),
            'icon'            => $this->getPostString('icon', '🪪'),
            'assignment_type' => $type,
            'vehicle_ids'     => array_map('intval', $_POST['vehicle_ids'] ?? []),
            'career_filter'   => $_POST['career_filter'] ?? [],
            'role_filter'     => $_POST['role_filter'] ?? [],
            'size_filter'     => array_map('intval', $_POST['size_filter'] ?? []),
        ];
    }

    /**
     * Read a list of string values from $_POST (supports PHP's `key[]` syntax).
     *
     * @return array<int, string>
     */
    private function getStringList(string $key): array
    {
        $raw = $_POST[$key] ?? $_GET[$key] ?? [];
        if (!is_array($raw)) {
            $raw = [$raw];
        }
        return array_values(array_filter(array_map('strval', $raw), fn($v) => $v !== ''));
    }
}