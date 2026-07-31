<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Enum\SystemRole;
use App\Service\StarCommsService;
use App\Service\SystemSettingService;

/**
 * Admin controller for the Star Comms integration settings page
 * (``/admin/starcomms``).
 *
 * Lets the org admin configure the connection (self-hosted or centrally
 * hosted shard URL + API key), toggle the presence source, and test the
 * connection against the Star Comms Owner API.
 */
class AdminStarCommsController extends Controller
{
    private SystemSettingService $settingService;
    private StarCommsService $starComms;

    public function __construct()
    {
        if (!isset($_SESSION['user_id'])) {
            $this->redirect('/login');
        }
        $this->settingService = new SystemSettingService();
        $this->starComms      = new StarCommsService();
    }

    /**
     * Guard: only admins may access Star Comms settings.
     */
    protected function enforceAdmin(): void
    {
        if (!user_can(SystemRole::ADMIN)) {
            $this->addFlash('danger', trans('admin.errors.access_denied'));
            $this->redirect('/');
            exit;
        }
    }

    /**
     * GET /admin/starcomms — render the settings form.
     */
    public function index(): void
    {
        $this->enforceAdmin();

        $cfg = [
            'enabled'        => (bool)$this->settingService->get('starcomms_enabled', '0'),
            'mode'           => (string)$this->settingService->get('starcomms_mode', 'self'),
            'shard_url'      => (string)$this->settingService->get('starcomms_shard_url', ''),
            'api_key'        => (string)$this->settingService->get('starcomms_api_key', ''),
            'presence_source' => (string)$this->settingService->get('starcomms_presence_source', 'starcomms'),
            'safety_delay'   => (float)$this->settingService->get('starcomms_net_safety_delay_hours', '2'),
            'leader_net_name' => (string)$this->settingService->get('starcomms_leader_net_name', ''),
            'leader_net_uid'  => (string)$this->settingService->get('starcomms_leader_net_uid', ''),
        ];

        $this->render('admin/starcomms_config', [
            'pageTitle' => trans('admin_starcomms.title'),
            'cfg'       => $cfg,
        ]);
    }

    /**
     * POST /admin/starcomms/save — persist settings (PRG).
     */
    public function save(): void
    {
        $this->enforceAdmin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $enabled          = isset($_POST['enabled']) ? '1' : '0';
        $mode             = $_POST['mode'] ?? 'self';
        $shardUrl         = trim($_POST['shard_url'] ?? '');
        $apiKey           = trim($_POST['api_key'] ?? '');
        $presenceSource   = $_POST['presence_source'] ?? 'starcomms';
        $safetyDelay      = max(0, (float)($_POST['safety_delay'] ?? 2));
        $leaderNetName    = trim($_POST['leader_net_name'] ?? '');

        // Keep the ``scok_`` prefix if present; do not strip it.
        if ($apiKey !== '' && !str_starts_with($apiKey, 'scok_')) {
            // accept the key as-is — the API may evolve to different prefixes
        }

        // Mask the API key in logs
        $logger = new \App\Service\LoggerService();
        $logger->info('ADMIN', 'Updated Star Comms settings', [
            'enabled'         => $enabled,
            'mode'            => $mode,
            'shard_url'       => $shardUrl,
            'api_key_masked'  => $apiKey !== '' ? substr($apiKey, 0, 6) . '…' : '(empty)',
            'presence_source' => $presenceSource,
            'safety_delay'    => $safetyDelay,
        ]);

        $this->settingService->set('starcomms_enabled', $enabled);
        $this->settingService->set('starcomms_mode', in_array($mode, ['self', 'central'], true) ? $mode : 'self');
        $this->settingService->set('starcomms_shard_url', $shardUrl);
        $this->settingService->set('starcomms_api_key', $apiKey);
        $this->settingService->set('starcomms_presence_source', in_array($presenceSource, ['discord', 'starcomms'], true) ? $presenceSource : 'starcomms');
        $this->settingService->set('starcomms_net_safety_delay_hours', (string)$safetyDelay);
        $this->settingService->set('starcomms_leader_net_name', $leaderNetName !== '' ? $leaderNetName : null);

        // Coupling: if Star Comms Premium is no longer active (disabled, or
        // shard URL/API key removed), automatically disable share_starcomms
        // in the collaboration settings so the portal knows this org is no
        // longer a candidate host. This is Level 1 of the auto-revoke flow.
        $premiumNow = $enabled === '1' && $shardUrl !== '' && $apiKey !== '';
        if (!$premiumNow) {
            try {
                $collab = new \App\Service\CollabClientService();
                $settings = $collab->getSettings();
                if ($settings !== null && !empty($settings['share_starcomms'])) {
                    $collab->updateSettings([
                        'visibility'        => $settings['visibility'] ?? 'closed',
                        'share_warehouses'  => $settings['share_warehouses'] ?? false,
                        'share_trade'       => $settings['share_trade'] ?? false,
                        'share_events'      => $settings['share_events'] ?? false,
                        'share_starcomms'   => false,
                        'shared_warehouses' => $settings['shared_warehouses'] ?? [],
                        'description'       => $settings['description'] ?? '',
                    ]);
                }
            } catch (\Throwable $e) {
                // Best-effort — don't fail the save if collab API is unreachable
                error_log('[StarComms] Auto-disable share_starcomms failed: ' . $e->getMessage());
            }
        }

        $this->addFlash('success', trans('admin_starcomms.saved_success'));
        $this->redirect('/admin/starcomms');
    }

    /**
     * POST /admin/starcomms/test — HTMX endpoint that tests the connection
     * and returns a partial with the result.
     */
    public function test(): void
    {
        $this->enforceAdmin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        // If the admin typed new values in the form before testing, persist
        // them first so the test uses the latest config.
        $shardUrl = trim($_POST['shard_url'] ?? '');
        $apiKey   = trim($_POST['api_key'] ?? '');
        if ($shardUrl !== '' && $apiKey !== '') {
            $this->settingService->set('starcomms_shard_url', $shardUrl);
            $this->settingService->set('starcomms_api_key', $apiKey);
        }

        $result = $this->starComms->testConnection();

        $this->renderPartial('admin/_starcomms_test_result', [
            'result' => $result,
        ]);
    }

    /**
     * POST /admin/starcomms/rename-leader-net — HTMX endpoint that renames
     * the permanent leader net in Star Comms.
     */
    public function renameLeaderNet(): void
    {
        $this->enforceAdmin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $newName = trim($_POST['leader_net_name'] ?? '');
        if ($newName === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'starcomms.leader_net_rename_empty']);
            return;
        }

        $uid = $this->starComms->getLeaderNetUid();
        if ($uid === '') {
            $this->jsonResponse(['ok' => false, 'message' => 'starcomms.leader_net_rename_not_created']);
            return;
        }

        $ok = $this->starComms->renameNet($uid, $newName);
        if ($ok) {
            $this->settingService->set('starcomms_leader_net_name', $newName);
        }
        $this->jsonResponse(['ok' => $ok, 'message' => $ok ? 'starcomms.leader_net_renamed' : 'starcomms.leader_net_rename_failed']);
    }
}