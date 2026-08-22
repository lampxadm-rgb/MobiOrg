<?php
/**
 * @var string  $pageTitle
 * @var array|null $settings         Collaboration settings (or null if portal unreachable)
 * @var array  $friends              List of friend entries
 * @var array  $discovery            List of discoverable orgs
 * @var array  $invitable            List of orgs available to invite as a friend (open/friends_only, not already a friend)
 * @var array  $incoming             List of incoming requests
 * @var array  $outgoing             List of outgoing requests
 * @var int    $pendingCount         Number of pending requests
 * @var bool   $portalReachable      Whether the portal API responded
 */
use App\Enum\SystemRole;
?>
<div class="container-fluid py-4">
    <div class="d-flex align-items-center justify-content-between mb-4 gap-2">
        <h1 class="h3 mb-0">
            <i class="bi bi-people-fill"></i> <?= htmlspecialchars($pageTitle) ?>
        </h1>
    </div>

    <?php if (!$portalReachable): ?>
        <div class="alert alert-warning d-flex align-items-center gap-2" role="alert">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span><?= trans('admin_collab.portal_unreachable') ?></span>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- ===================== SETTINGS CARD ===================== -->
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header">
                    <h2 class="card-title h5 mb-0">
                        <i class="bi bi-gear"></i> <?= trans('admin_collab.settings_title') ?>
                    </h2>
                </div>
                <div class="card-body">
                    <p class="text-muted small"><?= trans('admin_collab.settings_desc') ?></p>
                    <form method="post" action="/admin/collaboration/settings">
                        <?= csrf_field() ?>

                        <!-- Visibility -->
                        <label class="form-label fw-bold"><?= trans('admin_collab.visibility') ?></label>
                        <div class="mb-3">
                            <?php foreach (['open', 'friends_only', 'closed'] as $mode): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="visibility"
                                        id="vis_<?= $mode ?>" value="<?= $mode ?>"
                                        <?= ($settings['visibility'] ?? 'closed') === $mode ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="vis_<?= $mode ?>">
                                        <?= trans('admin_collab.visibility_' . $mode) ?>
                                        <div class="form-text"><?= trans('admin_collab.visibility_' . $mode . '_desc') ?></div>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <hr>

                        <!-- Share flags -->
                        <label class="form-label fw-bold"><?= trans('admin_collab.share_resources') ?></label>
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="share_wh"
                                    name="share_warehouses"
                                    <?= !empty($settings['share_warehouses']) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="share_wh"><?= trans('admin_collab.share_warehouses') ?></label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="share_tr"
                                    name="share_trade"
                                    <?= !empty($settings['share_trade']) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="share_tr"><?= trans('admin_collab.share_trade') ?></label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="share_ev"
                                    name="share_events"
                                    <?= !empty($settings['share_events']) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="share_ev"><?= trans('admin_collab.share_events') ?></label>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="share_sc"
                                    name="share_starcomms"
                                    <?= !$starcommsPremium ? 'disabled' : '' ?>
                                    <?= !empty($settings['share_starcomms']) ? 'checked' : '' ?>>
                                <label class="form-check-label <?= !$starcommsPremium ? 'text-muted' : '' ?>" for="share_sc" <?= !$starcommsPremium ? 'title="' . trans('admin_collab.share_starcomms_requires_premium') . '"' : '' ?>>
                                    <i class="bi bi-broadcast"></i> <?= trans('admin_collab.share_starcomms') ?>
                                </label>
                                <?php if (!$starcommsPremium): ?>
                                    <div class="form-text"><?= trans('admin_collab.share_starcomms_requires_premium') ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Warehouse selection -->
                        <div class="mb-3" id="warehouseSelection">
                            <label class="form-label fw-bold"><?= trans('admin_collab.shared_warehouses') ?></label>
                            <div class="row g-2">
                                <?php
                                $warehouseRoles = [
                                    SystemRole::BANKER->value,
                                    SystemRole::STOREKEEPER->value,
                                    SystemRole::CAPTAIN->value,
                                    SystemRole::MERCHANT->value,
                                ];
                                $selected = $settings['shared_warehouses'] ?? [];
                                foreach ($warehouseRoles as $role):
                                ?>
                                    <div class="col-6">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox"
                                                name="shared_warehouses[]" value="<?= $role ?>"
                                                id="wh_<?= $role ?>"
                                                <?= in_array($role, $selected, true) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="wh_<?= $role ?>">
                                                <?= trans('roles.' . $role) ?>
                                            </label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="form-text"><?= trans('admin_collab.shared_warehouses_desc') ?></div>
                        </div>

                        <!-- Description -->
                        <div class="mb-3">
                            <label class="form-label fw-bold" for="collab_desc"><?= trans('admin_collab.description') ?></label>
                            <textarea class="form-control" id="collab_desc" name="description" rows="3"
                                maxlength="500" placeholder="<?= trans('admin_collab.description_placeholder') ?>"><?= htmlspecialchars($settings['description'] ?? '') ?></textarea>
                            <div class="form-text"><?= trans('admin_collab.description_help') ?></div>
                        </div>

                        <button type="submit" class="btn btn-primary d-flex align-items-center gap-2">
                            <i class="bi bi-save"></i> <?= trans('common.save') ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ===================== FRIENDS CARD ===================== -->
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header">
                    <h2 class="card-title h5 mb-0">
                        <i class="bi bi-person-plus"></i> <?= trans('admin_collab.friends_title') ?>
                    </h2>
                </div>
                <div class="card-body">
                    <!-- Invite form -->
                    <form method="post" action="/admin/collaboration/friends/invite" class="mb-4">
                        <?= csrf_field() ?>
                        <label class="form-label fw-bold"><?= trans('admin_collab.invite_friend') ?></label>
                        <?php if (!empty($invitable)): ?>
                            <select class="form-select mb-2" name="friend_slug" required>
                                <option value=""><?= trans('admin_collab.invite_friend_select') ?></option>
                                <?php foreach ($invitable as $org): ?>
                                    <option value="<?= htmlspecialchars($org['slug'] ?? '') ?>">
                                        <?= htmlspecialchars($org['name'] ?? '') ?> (@<?= htmlspecialchars($org['slug'] ?? '') ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-outline-primary">
                                <i class="bi bi-send"></i> <?= trans('admin_collab.invite') ?>
                            </button>
                        <?php else: ?>
                            <select class="form-select mb-2" name="friend_slug" disabled required>
                                <option value=""><?= trans('admin_collab.invite_friend_none') ?></option>
                            </select>
                            <button type="submit" class="btn btn-outline-primary" disabled>
                                <i class="bi bi-send"></i> <?= trans('admin_collab.invite') ?>
                            </button>
                        <?php endif; ?>
                        <div class="form-text"><?= trans('admin_collab.invite_friend_desc') ?></div>
                    </form>

                    <hr>

                    <!-- Friends list -->
                    <h3 class="h6 mb-3"><?= trans('admin_collab.friends_list') ?></h3>
                    <?php if (empty($friends)): ?>
                        <p class="text-muted small"><?= trans('admin_collab.no_friends') ?></p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($friends as $friend): ?>
                                <?php
                                $friendName = $friend['friend_org']['name'] ?? '?';
                                $friendSlug = $friend['friend_org']['slug'] ?? '';
                                $status = $friend['status'] ?? 'pending';
                                $direction = $friend['direction'] ?? 'outgoing';
                                ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <div>
                                        <span class="fw-bold"><?= htmlspecialchars($friendName) ?></span>
                                        <span class="text-muted small">@<?= htmlspecialchars($friendSlug) ?></span>
                                        <div class="small">
                                            <?php if ($status === 'accepted'): ?>
                                                <span class="badge bg-success"><?= trans('admin_collab.status_accepted') ?></span>
                                            <?php elseif ($status === 'pending' && $direction === 'incoming'): ?>
                                                <span class="badge bg-warning"><?= trans('admin_collab.status_pending_incoming') ?></span>
                                            <?php elseif ($status === 'pending'): ?>
                                                <span class="badge bg-secondary"><?= trans('admin_collab.status_pending_outgoing') ?></span>
                                            <?php elseif ($status === 'blocked'): ?>
                                                <span class="badge bg-danger"><?= trans('admin_collab.status_blocked') ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-1">
                                        <?php if ($status === 'pending' && $direction === 'incoming'): ?>
                                            <form method="post" action="/admin/collaboration/friends/respond" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="friend_org_id" value="<?= (int)$friend['friend_org']['id'] ?>">
                                                <input type="hidden" name="action" value="accept">
                                                <button type="submit" class="btn btn-sm btn-success" title="<?= trans('admin_collab.accept') ?>">
                                                    <i class="bi bi-check-lg"></i>
                                                </button>
                                            </form>
                                            <form method="post" action="/admin/collaboration/friends/respond" class="d-inline">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="friend_org_id" value="<?= (int)$friend['friend_org']['id'] ?>">
                                                <input type="hidden" name="action" value="decline">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary" title="<?= trans('admin_collab.decline') ?>">
                                                    <i class="bi bi-x-lg"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($status === 'accepted'): ?>
                                            <form method="post" action="/admin/collaboration/friends/remove" class="d-inline"
                                                onsubmit="return confirm('<?= trans('admin_collab.confirm_remove_friend') ?>')">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="friend_org_id" value="<?= (int)$friend['friend_org']['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="<?= trans('admin_collab.remove') ?>">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ===================== DISCOVERY CARD ===================== -->
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header">
                    <h2 class="card-title h5 mb-0">
                        <i class="bi bi-search"></i> <?= trans('admin_collab.discovery_title') ?>
                    </h2>
                </div>
                <div class="card-body">
                    <p class="text-muted small"><?= trans('admin_collab.discovery_desc') ?></p>
                    <?php if (empty($discovery)): ?>
                        <p class="text-muted"><?= trans('admin_collab.no_discovery') ?></p>
                    <?php else: ?>
                        <div class="list-group">
                            <?php foreach ($discovery as $org): ?>
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <span class="fw-bold"><?= htmlspecialchars($org['org']['name']) ?></span>
                                            <span class="text-muted small">@<?= htmlspecialchars($org['org']['slug']) ?></span>
                                            <?php if (!empty($org['description'])): ?>
                                                <p class="small text-muted mb-0 mt-1"><?= htmlspecialchars($org['description']) ?></p>
                                            <?php endif; ?>
                                            <div class="mt-1">
                                                <?php if (!empty($org['share_warehouses'])): ?>
                                                    <span class="badge text-bg-primary"><?= trans('admin_collab.share_warehouses') ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($org['share_trade'])): ?>
                                                    <span class="badge text-bg-info"><?= trans('admin_collab.share_trade') ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($org['share_events'])): ?>
                                                    <span class="badge text-bg-success"><?= trans('admin_collab.share_events') ?></span>
                                                <?php endif; ?>
                                                <?php if (!empty($org['share_starcomms'])): ?>
                                                    <span class="badge text-bg-warning" title="<?= trans('admin_collab.share_starcomms') ?>"><i class="bi bi-broadcast"></i></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <form method="post" action="/admin/collaboration/requests/create">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="to_org_id" value="<?= (int)$org['org']['id'] ?>">
                                            <input type="hidden" name="request_type" value="general">
                                            <button type="submit" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-send"></i> <?= trans('admin_collab.send_request') ?>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ===================== NEW REQUEST CARD ===================== -->
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header">
                    <h2 class="card-title h5 mb-0">
                        <i class="bi bi-send-plus"></i> <?= trans('admin_collab.new_request_title') ?>
                    </h2>
                </div>
                <div class="card-body">
                    <form method="post" action="/admin/collaboration/requests/create">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label class="form-label fw-bold" for="req_type"><?= trans('admin_collab.request_type') ?></label>
                            <select class="form-select" name="request_type" id="req_type">
                                <?php foreach (['warehouse_share', 'trade_inquiry', 'event_invite', 'general'] as $type): ?>
                                    <option value="<?= $type ?>"><?= trans('admin_collab.request_type_' . $type) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" id="is_broadcast" name="is_broadcast">
                            <label class="form-check-label" for="is_broadcast"><?= trans('admin_collab.broadcast') ?></label>
                            <div class="form-text"><?= trans('admin_collab.broadcast_desc') ?></div>
                        </div>
                        <div class="mb-3" id="targetOrgGroup">
                            <label class="form-label fw-bold" for="to_org_id"><?= trans('admin_collab.target_org') ?></label>
                            <select class="form-select" name="to_org_id" id="to_org_id">
                                <option value="0"><?= trans('admin_collab.select_target') ?></option>
                                <?php foreach ($discovery as $org): ?>
                                    <option value="<?= (int)$org['org']['id'] ?>">
                                        <?= htmlspecialchars($org['org']['name']) ?> (@<?= htmlspecialchars($org['org']['slug']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" for="req_message"><?= trans('admin_collab.message') ?></label>
                            <textarea class="form-control" name="message" id="req_message" rows="3"
                                maxlength="2000" placeholder="<?= trans('admin_collab.message_placeholder') ?>"></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary d-flex align-items-center gap-2">
                            <i class="bi bi-send"></i> <?= trans('admin_collab.send_request') ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ===================== INCOMING REQUESTS ===================== -->
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header">
                    <h2 class="card-title h5 mb-0">
                        <i class="bi bi-inbox"></i> <?= trans('admin_collab.incoming_title') ?>
                        <?php if ($pendingCount > 0): ?>
                            <span class="badge rounded-pill bg-danger ms-2"><?= $pendingCount ?></span>
                        <?php endif; ?>
                    </h2>
                </div>
                <div class="card-body">
                    <?php if (empty($incoming)): ?>
                        <p class="text-muted small"><?= trans('admin_collab.no_incoming') ?></p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($incoming as $req): ?>
                                <li class="list-group-item px-0">
                                    <div class="d-flex justify-content-between align-items-start mb-1">
                                        <div>
                                            <span class="fw-bold"><?= htmlspecialchars($req['from_org']['name'] ?? '?') ?></span>
                                            <span class="badge text-bg-secondary ms-1">
                                                <?= trans('admin_collab.request_type_' . ($req['request_type'] ?? 'general')) ?>
                                            </span>
                                            <?php if ($req['is_broadcast']): ?>
                                                <span class="badge text-bg-warning ms-1"><?= trans('admin_collab.broadcast_label') ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-muted"><?= htmlspecialchars($req['created_at'] ?? '') ?></small>
                                    </div>
                                    <?php if (!empty($req['message'])): ?>
                                        <p class="small text-muted mb-2"><?= nl2br(htmlspecialchars($req['message'])) ?></p>
                                    <?php endif; ?>
                                    <div class="d-flex gap-1">
                                        <form method="post" action="/admin/collaboration/requests/respond">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                                            <input type="hidden" name="response" value="accepted">
                                            <button type="submit" class="btn btn-sm btn-success">
                                                <i class="bi bi-check-lg"></i> <?= trans('admin_collab.accept') ?>
                                            </button>
                                        </form>
                                        <form method="post" action="/admin/collaboration/requests/respond">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="request_id" value="<?= (int)$req['id'] ?>">
                                            <input type="hidden" name="response" value="declined">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">
                                                <i class="bi bi-x-lg"></i> <?= trans('admin_collab.decline') ?>
                                            </button>
                                        </form>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ===================== OUTGOING REQUESTS ===================== -->
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header">
                    <h2 class="card-title h5 mb-0">
                        <i class="bi bi-outbox"></i> <?= trans('admin_collab.outgoing_title') ?>
                    </h2>
                </div>
                <div class="card-body">
                    <?php if (empty($outgoing)): ?>
                        <p class="text-muted small"><?= trans('admin_collab.no_outgoing') ?></p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($outgoing as $req): ?>
                                <li class="list-group-item px-0">
                                    <div class="d-flex justify-content-between align-items-start mb-1">
                                        <div>
                                            <span class="small text-muted"><?= trans('admin_collab.to') ?>:</span>
                                            <span class="fw-bold">
                                                <?= $req['to_org']
                                                    ? htmlspecialchars($req['to_org']['name'] ?? '?')
                                                    : '<span class="badge text-bg-warning">' . trans('admin_collab.broadcast_label') . '</span>' ?>
                                            </span>
                                            <span class="badge text-bg-secondary ms-1">
                                                <?= trans('admin_collab.request_type_' . ($req['request_type'] ?? 'general')) ?>
                                            </span>
                                        </div>
                                        <small>
                                            <?php
                                            $statusClass = [
                                                'pending' => 'bg-secondary',
                                                'accepted' => 'bg-success',
                                                'declined' => 'bg-danger',
                                                'expired' => 'bg-warning text-dark',
                                            ];
                                            $cls = $statusClass[$req['status'] ?? 'pending'] ?? 'bg-secondary';
                                            ?>
                                            <span class="badge <?= $cls ?>"><?= trans('admin_collab.status_' . ($req['status'] ?? 'pending')) ?></span>
                                        </small>
                                    </div>
                                    <?php if (!empty($req['message'])): ?>
                                        <p class="small text-muted mb-0"><?= nl2br(htmlspecialchars($req['message'])) ?></p>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ===================== INCOMING EVENT INVITES ===================== -->
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header">
                    <h2 class="card-title h5 mb-0">
                        <i class="bi bi-calendar-event"></i> <?= trans('admin_collab.event_shares_incoming') ?>
                        <?php if (!empty($incomingEventShares)): ?>
                            <span class="badge bg-danger ms-1"><?= count($incomingEventShares) ?></span>
                        <?php endif; ?>
                    </h2>
                </div>
                <div class="card-body">
                    <?php if (empty($incomingEventShares)): ?>
                        <p class="text-muted small"><?= trans('admin_collab.event_shares_no_incoming') ?></p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($incomingEventShares as $share): ?>
                                <?php $ed = $share['event_data'] ?? []; ?>
                                <li class="list-group-item px-0">
                                    <div class="d-flex justify-content-between align-items-start mb-1">
                                        <div>
                                            <span class="small text-muted"><?= trans('admin_collab.event_share_shared_by') ?>:</span>
                                            <span class="fw-bold"><?= htmlspecialchars($share['from_org']['name'] ?? '?') ?></span>
                                        </div>
                                    </div>
                                    <div class="mb-2">
                                        <strong><?= htmlspecialchars($ed['title'] ?? 'Unknown') ?></strong>
                                        <?php if (!empty($ed['start_time'])): ?>
                                            <div class="small text-muted">
                                                <i class="bi bi-clock"></i> <?= htmlspecialchars($ed['start_time']) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($ed['location_name'])): ?>
                                            <div class="small text-muted">
                                                <i class="bi bi-geo-alt"></i> <?= htmlspecialchars($ed['location_name']) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($ed['vehicle_list'])): ?>
                                            <div class="small text-muted">
                                                <i class="bi bi-truck"></i> <?= trans('admin_collab.event_share_vehicles') ?>:
                                                <?php foreach ($ed['vehicle_list'] as $v): ?>
                                                    <span class="badge text-bg-light"><?= htmlspecialchars($v['vehicle_name']) ?> ×<?= (int)$v['count'] ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php
                                        // Star Comms relay block — the Claim Host button is shown
                                        // whenever the local org has Premium + share_starcomms,
                                        // regardless of the starcomms_available flag (which was
                                        // set at share creation based on the SENDER's Premium).
                                        // A recipient with Premium can claim host even if the
                                        // sender had none. The portal claimStarCommsHost()
                                        // sets starcomms_available=true as part of the claim.
                                        $scHost = $ed['starcomms_host_org_name'] ?? '';
                                        $canClaimSc = $starcommsPremium && !empty($settings['share_starcomms']);
                                        ?>
                                        <?php if (!empty($ed['starcomms_available']) || $canClaimSc): ?>
                                            <div class="small">
                                                <i class="bi bi-broadcast"></i>
                                                <?php if (!empty($ed['starcomms_available'])): ?>
                                                    <?= trans('admin_collab.event_share_starcomms_available') ?>
                                                <?php else: ?>
                                                    <?= trans('admin_collab.event_share_starcomms_can_host') ?>
                                                <?php endif; ?>
                                                <?php if ($scHost): ?>
                                                    <span class="badge text-bg-warning ms-1">
                                                        <i class="bi bi-broadcast"></i>
                                                        <?= trans('admin_collab.starcomms_host_badge') ?>: <?= htmlspecialchars($scHost) ?>
                                                    </span>
                                                <?php elseif ($canClaimSc): ?>
                                                    <form method="post" action="/admin/collaboration/events/claim-host" class="d-inline-block ms-1">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="share_id" value="<?= (int)$share['id'] ?>">
                                                        <button type="submit" class="btn btn-outline-warning btn-sm">
                                                            <i class="bi bi-broadcast"></i> <?= trans('admin_collab.claim_starcomms_host') ?>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="text-muted ms-1">(<?= trans('admin_collab.event_share_starcomms_host_none') ?>)</span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($share['message'])): ?>
                                            <p class="small text-muted mt-1 mb-0"><?= nl2br(htmlspecialchars($share['message'])) ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <!-- Accept form with category selection -->
                                    <form method="post" action="/admin/collaboration/events/accept" class="d-inline-block">
                                                        <?= csrf_field() ?>
                                        <input type="hidden" name="share_id" value="<?= (int)$share['id'] ?>">
                                        <select name="category_id" class="form-select form-select-sm d-inline-block w-auto" required>
                                            <option value=""><?= trans('admin_collab.event_share_choose_category') ?>...</option>
                                            <?php
                                            $ecs = new \App\Service\EventCategoryService();
                                            $cats = $ecs->getAll();
                                            foreach ($cats as $cat):
                                                if (!user_can(SystemRole::ADMIN) && !in_array($cat->id, \App\Core\EventContextTrait::getManageableCategoryIds(\App\Service\UserService::getCurrentUser()))):
                                                    continue;
                                                endif;
                                            ?>
                                                <option value="<?= (int)$cat->id ?>"><?= htmlspecialchars($cat->category) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-success btn-sm">
                                            <i class="bi bi-check-lg"></i> <?= trans('admin_collab.accept') ?>
                                        </button>
                                    </form>
                                    <!-- Decline form -->
                                    <form method="post" action="/admin/collaboration/events/decline" class="d-inline-block">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="share_id" value="<?= (int)$share['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm">
                                            <i class="bi bi-x-lg"></i> <?= trans('admin_collab.decline') ?>
                                        </button>
                                    </form>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ===================== ACCEPTED EVENT SHARES ===================== -->
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header">
                    <h2 class="card-title h5 mb-0">
                        <i class="bi bi-calendar-check"></i> <?= trans('admin_collab.event_share_accepted_title') ?>
                        <?php if (!empty($acceptedEventShares)): ?>
                            <span class="badge bg-success ms-1"><?= count($acceptedEventShares) ?></span>
                        <?php endif; ?>
                    </h2>
                </div>
                <div class="card-body">
                    <?php if (empty($acceptedEventShares)): ?>
                        <p class="text-muted small"><?= trans('admin_collab.event_share_accepted_empty') ?></p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($acceptedEventShares as $share): ?>
                                <?php $ed = $share['event_data'] ?? []; ?>
                                <li class="list-group-item px-0">
                                    <div class="d-flex justify-content-between align-items-start mb-1">
                                        <div>
                                            <span class="small text-muted"><?= trans('admin_collab.event_share_shared_by') ?>:</span>
                                            <span class="fw-bold"><?= htmlspecialchars($share['from_org']['name'] ?? '?') ?></span>
                                        </div>
                                        <span class="badge bg-success"><?= trans('admin_collab.event_share_status_accepted') ?></span>
                                    </div>
                                    <div class="mb-2">
                                        <strong><?= htmlspecialchars($ed['title'] ?? 'Unknown') ?></strong>
                                        <?php if (!empty($ed['start_time'])): ?>
                                            <div class="small text-muted">
                                                <i class="bi bi-clock"></i> <?= htmlspecialchars($ed['start_time']) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($ed['location_name'])): ?>
                                            <div class="small text-muted">
                                                <i class="bi bi-geo-alt"></i> <?= htmlspecialchars($ed['location_name']) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php
                                        // Star Comms relay block — the Claim Host button is shown
                                        // whenever the local org has Premium + share_starcomms,
                                        // regardless of the starcomms_available flag (which was
                                        // set at share creation based on the SENDER's Premium).
                                        // A recipient with Premium can claim host even if the
                                        // sender had none. The portal claimStarCommsHost()
                                        // sets starcomms_available=true as part of the claim.
                                        $scHost = $ed['starcomms_host_org_name'] ?? '';
                                        $canClaimSc = $starcommsPremium && !empty($settings['share_starcomms']);
                                        ?>
                                        <?php if (!empty($ed['starcomms_available']) || $canClaimSc): ?>
                                            <div class="small mt-1">
                                                <i class="bi bi-broadcast"></i>
                                                <?php if (!empty($ed['starcomms_available'])): ?>
                                                    <?= trans('admin_collab.event_share_starcomms_available') ?>
                                                <?php else: ?>
                                                    <?= trans('admin_collab.event_share_starcomms_can_host') ?>
                                                <?php endif; ?>
                                                <?php if ($scHost): ?>
                                                    <span class="badge text-bg-warning ms-1">
                                                        <i class="bi bi-broadcast"></i>
                                                        <?= trans('admin_collab.starcomms_host_badge') ?>: <?= htmlspecialchars($scHost) ?>
                                                    </span>
                                                <?php elseif ($canClaimSc): ?>
                                                    <form method="post" action="/admin/collaboration/events/claim-host" class="d-inline-block ms-1">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="share_id" value="<?= (int)$share['id'] ?>">
                                                        <button type="submit" class="btn btn-outline-warning btn-sm">
                                                            <i class="bi bi-broadcast"></i> <?= trans('admin_collab.claim_starcomms_host') ?>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="text-muted ms-1">(<?= trans('admin_collab.event_share_starcomms_host_none') ?>)</span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php
                                        // Resolve the local event id from local_event_ref
                                        // (stored as "event:{id}" or plain id at accept time).
                                        $localId = 0;
                                        $ref = (string)($share['local_event_ref'] ?? '');
                                        if ($ref !== '') {
                                            if (preg_match('/(\d+)/', $ref, $mref)) {
                                                $localId = (int)$mref[1];
                                            }
                                        }
                                        ?>
                                        <?php if ($localId > 0): ?>
                                            <a href="/events/show?id=<?= $localId ?>" class="btn btn-outline-primary btn-sm">
                                                <i class="bi bi-eye"></i> <?= trans('admin_collab.event_share_accepted_view') ?>
                                            </a>
                                        <?php endif; ?>
                                        <?php
                                        // Hide the Withdraw button once the shared event has ended
                                        // (matches the $eventEnded gate in events/show.php).
                                        $eventEnded = !empty($ed['end_time']) && strtotime((string)$ed['end_time']) <= time();
                                        ?>
                                        <?php if (!$eventEnded): ?>
                                            <form method="post" action="/admin/collaboration/events/withdraw" class="d-inline-block">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="share_id" value="<?= (int)$share['id'] ?>">
                                                <button type="submit" class="btn btn-outline-warning btn-sm">
                                                    <i class="bi bi-box-arrow-right"></i> <?= trans('admin_collab.event_share_withdraw') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ===================== OUTGOING EVENT SHARES ===================== -->
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header">
                    <h2 class="card-title h5 mb-0">
                        <i class="bi bi-calendar2-week"></i> <?= trans('admin_collab.event_shares_outgoing') ?>
                    </h2>
                </div>
                <div class="card-body">
                    <?php if (empty($outgoingEventShares)): ?>
                        <p class="text-muted small"><?= trans('admin_collab.event_shares_no_outgoing') ?></p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($outgoingEventShares as $share): ?>
                                <?php $ed = $share['event_data'] ?? []; ?>
                                <li class="list-group-item px-0">
                                    <div class="d-flex justify-content-between align-items-start mb-1">
                                        <div>
                                            <strong><?= htmlspecialchars($ed['title'] ?? 'Unknown') ?></strong>
                                            <div class="small text-muted">
                                                <?= trans('admin_collab.event_share_shared_with') ?>:
                                                <?= $share['is_broadcast']
                                                    ? '<span class="badge text-bg-warning">' . trans('admin_collab.broadcast_label') . '</span>'
                                                    : htmlspecialchars($share['to_org']['name'] ?? '?') ?>
                                            </div>
                                        </div>
                                        <div>
                                            <?php
                                            $statusClass = [
                                                'pending' => 'bg-secondary',
                                                'accepted' => 'bg-success',
                                                'declined' => 'bg-danger',
                                                'cancelled' => 'bg-warning text-dark',
                                                'expired' => 'bg-warning text-dark',
                                            ];
                                            $cls = $statusClass[$share['status'] ?? 'pending'] ?? 'bg-secondary';
                                            ?>
                                            <span class="badge <?= $cls ?>"><?= trans('admin_collab.event_share_status_' . ($share['status'] ?? 'pending')) ?></span>
                                        </div>
                                    </div>
                                    <?php if (!empty($share['responses'])): ?>
                                        <div class="small mt-1">
                                            <?php foreach ($share['responses'] as $resp): ?>
                                                <span class="badge <?= $resp['response'] === 'accepted' ? 'bg-success' : ($resp['response'] === 'declined' ? 'bg-danger' : 'bg-secondary') ?> me-1">
                                                    <?= htmlspecialchars($resp['org']['name'] ?? '?') ?>: <?= trans('admin_collab.event_share_status_' . $resp['response']) ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($share['participants'])): ?>
                                        <div class="small mt-1">
                                            <?php foreach ($share['participants'] as $p): ?>
                                                <span class="badge text-bg-light me-1">
                                                    <?= htmlspecialchars($p['org']['name'] ?? '?') ?>: <?= (int)$p['participant_count'] ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php
                                    // Show Star Comms host info on outgoing shares (sender view)
                                    $outScHost = $ed['starcomms_host_org_name'] ?? '';
                                    $outScAvail = !empty($ed['starcomms_available']);
                                    ?>
                                    <?php if ($outScAvail): ?>
                                        <div class="small mt-1">
                                            <i class="bi bi-broadcast"></i>
                                            <?php if ($outScHost): ?>
                                                <span class="badge text-bg-warning ms-1">
                                                    <i class="bi bi-broadcast"></i>
                                                    <?= trans('admin_collab.starcomms_host_badge') ?>: <?= htmlspecialchars($outScHost) ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted ms-1">(<?= trans('admin_collab.event_share_starcomms_host_none') ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php
                                    // Resolve the sender's local event id from original_event_ref
                                    // (stored as (string)$eventId at share creation time).
                                    $localId = 0;
                                    $ref = (string)($share['original_event_ref'] ?? '');
                                    if ($ref !== '') {
                                        if (preg_match('/(\d+)/', $ref, $mref)) {
                                            $localId = (int)$mref[1];
                                        }
                                    }
                                    ?>
                                    <div class="d-flex flex-wrap gap-2 mt-1">
                                        <?php if ($localId > 0): ?>
                                            <a href="/events/show?id=<?= $localId ?>" class="btn btn-outline-primary btn-sm">
                                                <i class="bi bi-eye"></i> <?= trans('admin_collab.event_share_accepted_view') ?>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($share['status'] === 'pending'): ?>
                                            <form method="post" action="/admin/collaboration/events/cancel" class="d-inline-block">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="share_id" value="<?= (int)$share['id'] ?>">
                                                <button type="submit" class="btn btn-outline-warning btn-sm"
                                                        onclick="return confirm('<?= trans('admin_collab.event_share_cancel_confirm') ?>')">
                                                    <i class="bi bi-x-circle"></i> <?= trans('admin_collab.event_share_cancel') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
    // Toggle the target org select based on broadcast checkbox
    (function() {
        var broadcast = document.getElementById('is_broadcast');
        var targetGroup = document.getElementById('targetOrgGroup');
        if (!broadcast || !targetGroup) return;
        function update() {
            targetGroup.style.display = broadcast.checked ? 'none' : '';
        }
        broadcast.addEventListener('change', update);
        update();
    })();
</script>