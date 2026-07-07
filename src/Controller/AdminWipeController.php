<?php

namespace App\Controller;

use App\Core\Controller;
use App\Enum\SystemRole;
use App\Enum\WipeOperation;
use App\Service\BackupService;
use App\Service\LoggerService;
use App\Service\SystemSettingService;
use App\Service\WipeService;
use Throwable;

/**
 * AdminWipeController
 *
 * Admin UI for the database wipe / periodic-close system. Every destructive
 * action requires a mandatory dry-run preview first and a typed "WIPE"
 * confirmation. CSRF is handled globally by AppMiddleware.
 */
class AdminWipeController extends Controller
{
    private WipeService $wipeService;
    private BackupService $backupService;
    private SystemSettingService $settingService;

    public function __construct(
        WipeService $wipeService,
        BackupService $backupService,
        SystemSettingService $settingService
    ) {
        if (!user_can(SystemRole::ADMIN)) {
            $this->redirect('/');
            exit;
        }
        $this->wipeService    = $wipeService;
        $this->backupService  = $backupService;
        $this->settingService = $settingService;
    }

    /**
     * Wipe dashboard: cards per operation + annual close + scheduling.
     */
    public function index(): void
    {
        $scheduledDate    = $this->settingService->get('wipe_scheduled_date', '');
        $scheduledEnabled = (bool)$this->settingService->get('wipe_scheduled_enabled', '0');
        $scheduledScope    = $this->settingService->get('wipe_scheduled_scope', 'annual');
        $keepCredits      = (bool)$this->settingService->get('wipe_keep_credits', '0');

        $this->render('admin/wipe/index', [
            'pageTitle'        => trans('wipe.dashboard_title'),
            'operations'       => WipeOperation::cases(),
            'scheduledDate'    => $scheduledDate,
            'scheduledEnabled' => $scheduledEnabled,
            'scheduledScope'   => $scheduledScope,
            'keepCredits'      => $keepCredits,
        ]);
    }

    /**
     * HTMX partial: render a dry-run preview for the requested operation.
     */
    public function preview(): void
    {
        $opValue = $this->getQuery('op', '');
        $isAnnual = $this->getQuery('annual', '') === '1';
        $options = $this->readOptionsFromQuery();

        if ($isAnnual) {
            // Combined annual close preview (1b + 2c + 3b + 5 + 6)
            try {
                $preview = $this->wipeService->previewAnnualClose($options);
            } catch (Throwable $e) {
                $this->jsonResponse(['error' => $e->getMessage()], 500);
                return;
            }
            $this->renderPartial('admin/wipe/preview', [
                'preview'    => $preview,
                'op'         => WipeOperation::AUEC_FINANCIAL_CLOSE, // anchor
                'options'    => ['annual' => true, 'keep_credits' => $options['keep_credits'] ?? false],
                'confirmKey' => 'ANNUAL',
            ]);
            return;
        }

        $op = $this->resolveOperation($opValue);
        if ($op === null) {
            $this->jsonResponse(['error' => 'Invalid operation'], 400);
            return;
        }
        try {
            $preview = $this->wipeService->preview($op, $options);
        } catch (Throwable $e) {
            $this->jsonResponse(['error' => $e->getMessage()], 500);
            return;
        }
        $this->renderPartial('admin/wipe/preview', [
            'preview'    => $preview,
            'op'         => $op,
            'options'    => $options,
            'confirmKey' => $op->value,
        ]);
    }

    /**
     * POST: execute a wipe operation (or annual close). Requires the admin
     * to type "WIPE" in the confirm_text field.
     */
    public function execute(): void
    {
        $opValue    = $this->getPost('op', '');
        $confirm    = $this->getPostString('confirm_text', '');
        $isAnnual   = $this->getPost('annual', '') === '1';
        $options    = $this->readOptionsFromPost();

        if (strtoupper(trim($confirm)) !== 'WIPE') {
            $this->addFlash('danger', trans('wipe.confirm.type_wipe_mismatch'));
            $this->redirect('/admin/wipe');
            return;
        }

        try {
            if ($isAnnual) {
                $backupId = $this->wipeService->executeAnnualClose($options, $this->currentAdminId());
                $msg = trans('wipe.execute_annual_success');
            } else {
                $op = $this->resolveOperation($opValue);
                if ($op === null) {
                    $this->addFlash('danger', trans('wipe.invalid_operation'));
                    $this->redirect('/admin/wipe');
                    return;
                }
                $backupId = $this->wipeService->executeOperation($op, $options, $this->currentAdminId());
                $msg = trans('wipe.execute_success');
            }
            $this->logAction($isAnnual ? 'ANNUAL_CLOSE' : $opValue, $backupId);
            $this->addFlash('success', $msg);
        } catch (Throwable $e) {
            $this->addFlash('danger', trans('wipe.execute_failed') . ': ' . $e->getMessage());
        }
        $this->redirect('/admin/wipe/backups');
    }

    /**
     * List all backup records.
     */
    public function backups(): void
    {
        $page   = max(1, $this->getQueryInt('page', 1));
        $perPage = 25;
        $offset = ($page - 1) * $perPage;
        $backups = $this->backupService->listBackups($perPage, $offset);
        $total   = $this->backupService->countBackups();
        $totalPages = (int)ceil($total / $perPage);

        $this->render('admin/wipe/backups', [
            'pageTitle'  => trans('wipe.backups.title'),
            'backups'    => $backups,
            'currentPage' => $page,
            'totalPages' => $totalPages,
        ]);
    }

    /**
     * View a single backup detail + archive table list.
     */
    public function backupView(): void
    {
        $id = $this->getQueryInt('id', 0);
        $backup = $this->backupService->getBackup($id);
        if ($backup === null) {
            $this->addFlash('danger', trans('wipe.backups.not_found'));
            $this->redirect('/admin/wipe/backups');
            return;
        }
        $archiveTables = $this->backupService->getArchiveTables($id);
        $this->render('admin/wipe/backup_view', [
            'pageTitle'     => trans('wipe.backups.view_title'),
            'backup'         => $backup,
            'archiveTables' => $archiveTables,
        ]);
    }

    /**
     * HTMX partial: paginated browse of one archive table.
     */
    public function browseArchive(): void
    {
        $backupId = $this->getQueryInt('id', 0);
        $table    = $this->getQuery('table', '');
        $page     = max(1, $this->getQueryInt('page', 1));
        $perPage  = 25;

        $backup = $this->backupService->getBackup($backupId);
        if ($backup === null) {
            $this->jsonResponse(['error' => 'Backup not found'], 404);
            return;
        }
        try {
            $result = $this->backupService->browseArchive($table, $backupId, $page, $perPage);
        } catch (Throwable $e) {
            $this->jsonResponse(['error' => $e->getMessage()], 400);
            return;
        }
        $totalPages = (int)ceil($result['total'] / $perPage);
        $this->renderPartial('admin/wipe/browse_archive', [
            'rows'        => $result['rows'],
            'table'       => $table,
            'backupId'    => $backupId,
            'currentPage' => $page,
            'totalPages'  => $totalPages,
            'total'       => $result['total'],
        ]);
    }

    /**
     * POST: save the scheduling settings.
     */
    public function updateSchedule(): void
    {
        $date    = $this->getPostString('wipe_scheduled_date', '');
        $enabled = $this->getPost('wipe_scheduled_enabled', '0') === '1' ? '1' : '0';
        $scope   = $this->getPostString('wipe_scheduled_scope', 'annual');
        $keep    = $this->getPost('wipe_keep_credits', '0') === '1' ? '1' : '0';

        // Validate date format if provided.
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $this->addFlash('danger', trans('wipe.schedule.invalid_date'));
            $this->redirect('/admin/wipe');
            return;
        }

        $this->settingService->set('wipe_scheduled_date', $date !== '' ? $date : null);
        $this->settingService->set('wipe_scheduled_enabled', $enabled);
        $this->settingService->set('wipe_scheduled_scope', $scope);
        $this->settingService->set('wipe_keep_credits', $keep);

        $this->addFlash('success', trans('wipe.schedule.saved'));
        $this->redirect('/admin/wipe');
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    private function resolveOperation(string $value): ?WipeOperation
    {
        foreach (WipeOperation::cases() as $op) {
            if ($op->value === $value) {
                return $op;
            }
        }
        return null;
    }

    private function readOptionsFromQuery(): array
    {
        $opt = [];
        if ($this->getQuery('keep_credits', '') === '1') {
            $opt['keep_credits'] = true;
        }
        return $opt;
    }

    private function readOptionsFromPost(): array
    {
        $opt = [];
        if ($this->getPost('keep_credits', '') === '1') {
            $opt['keep_credits'] = true;
        }
        return $opt;
    }

    private function currentAdminId(): int
    {
        return (int)($_SESSION['user_id'] ?? 0);
    }

    private function logAction(string $action, int $backupId): void
    {
        try {
            $logger = new LoggerService();
            $logger->log('info', 'wipe', "Wipe executed: {$action} (backup #{$backupId}) by admin #" . $this->currentAdminId(), [], $this->currentAdminId());
        } catch (Throwable) {
            // Logging is best-effort; never fail the wipe for it.
        }
    }
}