<div class="container mt-4">
    <div class="row mb-4 align-items-center">
        <div class="col-6">
            <h1 class="mb-0"><?= htmlspecialchars($event['category_name']) ?></h1>
        </div>
        <div class="col-6 text-end">
            <?php if (isset($canManageEvent) && $canManageEvent): ?>
                <div class="btn-group me-2">
                    <?php if (!empty($eventEnded)): ?>
                        <span class="btn btn-outline-info disabled" title="<?= trans('events.show.manage_squads_title') ?>" aria-disabled="true">
                            <i class="bi bi-shield"></i>
                        </span>
                        <span class="btn btn-outline-info disabled" title="<?= trans('events.show.manage_assignments_title') ?>" aria-disabled="true">
                            <i class="bi bi-car-front"></i>
                        </span>
                    <?php else: ?>
                        <a href="/events/squads?id=<?= $event['id'] ?>" class="btn btn-outline-info" title="<?= trans('events.show.manage_squads_title') ?>">
                            <i class="bi bi-shield"></i>
                        </a>
                        <a href="/events/assignments?id=<?= $event['id'] ?>" class="btn btn-outline-info" title="<?= trans('events.show.manage_assignments_title') ?>">
                            <i class="bi bi-car-front"></i>
                        </a>
                    <?php endif; ?>
                    <?php if (empty($event['discord_event_id'])): ?>
                        <?php if (isset($canEditEvent) && $canEditEvent && empty($eventEnded)): ?>
                            <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#publishEventModal" title="<?= trans('events.show.publish_discord_title') ?>">
                                <i class="bi bi-discord"></i> Pubblica
                            </button>
                        <?php endif; ?>
                    <?php elseif (!empty($hasUnsyncedChanges) && empty($eventEnded)): ?>
                        <button class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#publishEventModal" title="<?= trans('events.show.sync_discord_title') ?>">
                            <i class="bi bi-arrow-repeat"></i> Aggiorna
                        </button>
                    <?php else: ?>
                        <span class="btn btn-outline-success disabled" title="<?= trans('events.show.already_synced_title') ?>" style="opacity: 1;">
                            <i class="bi bi-check-circle"></i>
                        </span>
                    <?php endif; ?>
                    <?php if (isset($canEditEvent) && $canEditEvent): ?>
                        <?php if (empty($eventEnded)): ?>
                            <a href="/events/edit?id=<?= $event['id'] ?>" class="btn btn-outline-secondary" title="<?= trans('events.show.edit_title') ?>">
                                <i class="bi bi-pencil"></i>
                            </a>
                        <?php else: ?>
                            <span class="btn btn-outline-secondary disabled" title="<?= trans('events.show.edit_title') ?>" aria-disabled="true">
                                <i class="bi bi-pencil"></i>
                            </span>
                        <?php endif; ?>
                        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteEventModal" title="<?= trans('events.show.remove_event_title') ?>">
                            <i class="bi bi-trash"></i>
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if (isset($eventShareable) && $eventShareable && isset($canManageEvent) && $canManageEvent): ?>
                <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#shareEventModal" title="<?= trans('admin_collab.event_share_btn') ?>">
                    <i class="bi bi-share"></i> <?= trans('admin_collab.event_share_btn') ?>
                </button>
            <?php endif; ?>
            <?php if ((int)($event['is_shared_copy'] ?? 0) === 1 && isset($canManageEvent) && $canManageEvent && empty($eventEnded)): ?>
                <button class="btn btn-outline-warning" data-bs-toggle="modal" data-bs-target="#withdrawEventModal" title="<?= trans('admin_collab.event_share_withdraw') ?>">
                    <i class="bi bi-box-arrow-right"></i> <?= trans('admin_collab.event_share_withdraw') ?>
                </button>
            <?php endif; ?>
            <?php if (!empty($starCommsOrgActive) && isset($canManageEvent) && $canManageEvent && empty($eventEnded)): ?>
                <?php $useScBtn = (bool)($useStarComms ?? true); ?>
                <?php if ($useScBtn): ?>
                    <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#starCommsOffModal" title="<?= trans('events.starcomms_disable') ?>">
                        <i class="bi bi-broadcast"></i> <?= trans('events.starcomms_usage_on_short') ?>
                    </button>
                <?php else: ?>
                    <form action="/events/toggle-starcomms" method="POST" class="d-inline" id="starCommsOnForm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= htmlspecialchars($event['id']) ?>">
                        <button type="submit" class="btn btn-outline-success" title="<?= trans('events.starcomms_enable') ?>">
                            <i class="bi bi-broadcast"></i> <?= trans('events.starcomms_usage_off_short') ?>
                        </button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php
        $status_color = '#ccc';
        if ($event['my_status'] === \App\Enum\EventSubscriptionStatus::ACCEPTED->value) $status_color = '#4caf50';
        elseif ($event['my_status'] === \App\Enum\EventSubscriptionStatus::MAYBE->value) $status_color = '#ff9800';
        elseif ($event['my_status'] === \App\Enum\EventSubscriptionStatus::DECLINED->value) $status_color = '#f44336';
    
        // Date formatting
        $start_ts = strtotime($event['start_time']);
        $end_ts = $event['end_time'] ? strtotime($event['end_time']) : ($start_ts + 3600);
    
        $locale = \App\Core\Translator::getLocale();
        $timezone = date_default_timezone_get();
        $fmt = new IntlDateFormatter($locale, IntlDateFormatter::FULL, IntlDateFormatter::SHORT, $timezone);
        $fmt->setPattern("EEEE d MMMM yyyy HH:mm");
        $date_str = ucfirst($fmt->format($start_ts));
        if ($event['end_time']) {
            $date_str .= ' - ' . date('H:i', $end_ts);
        }
    
        // Google Link
        $g_start = gmdate('Ymd\THis\Z', $start_ts);
        $g_end = gmdate('Ymd\THis\Z', $end_ts);
        $g_link = "https://www.google.com/calendar/render?action=TEMPLATE&text=" . urlencode($event['name']) . "&dates=$g_start/$g_end&details=" . urlencode($event['description']) . "&location=" . urlencode(\App\Service\ScwService::formatLocationLabel($event['location_name'] ?? '', $event['location_parent'] ?? ''));
    
        // Countdown
        $now = time();
        $diff = $start_ts - $now;
        $countdown = '';
        if ($diff > 0) {
            $days = floor($diff / 86400);
            $hours = floor(($diff % 86400) / 3600);
            if ($days > 0) $countdown = trans('events.show.countdown_days', ['days' => $days]);
            elseif ($hours > 0) $countdown = trans('events.show.countdown_hours', ['hours' => $hours]);
            else $countdown = trans('events.show.countdown_soon');
        } else {
            $countdown = trans('events.show.countdown_ended');
        }
    ?>

    <div class="event-card admin-card p-4 mb-4" style="border-radius:8px; box-shadow:0 2px 5px rgba(0,0,0,0.1); border-left: 5px solid <?= $status_color ?>;">
        
        <div class="d-flex justify-content-between align-items-start">
            <div class="flex-grow-1 pe-4">
                <h3 class="mt-0 fw-bold"><?= htmlspecialchars($event['name']) ?></h3>
                <p class="mb-1"><strong><?= $date_str ?></strong> <a href="<?= $g_link ?>" target="_blank" class="text-decoration-none">[Add to Google]</a></p>
                <p class="mb-1">🕒 <?= $countdown ?></p>
            </div>
        </div>

        <div class="mt-3">
            <?php if (!empty($event['location_name'])): ?>
                <p class="mb-1"><strong><i class="bi bi-geo-alt"></i> <?= trans('events.show.location') ?></strong> <?= htmlspecialchars(\App\Service\ScwService::formatLocationLabel($event['location_name'], $event['location_parent'] ?? '')) ?></p>
            <?php endif; ?>
            <?php 
                $types = [1 => 'Stage Instance', 2 => 'Voice', 3 => 'External'];
                $eType = $types[$event['entity_type'] ?? 3] ?? 'External';
            ?>
            <p class="mb-2"><strong><i class="bi bi-discord"></i> <?= trans('events.show.discord_type') ?></strong> <?= $eType ?></p>
            <?php if (!empty($starCommsOrgActive)): ?>
                <?php
                    // Per-event Star Comms usage badge (org-level activation is
                    // active). Shows whether THIS event uses Star Comms nets or
                    // falls back to Discord voice channels for presence.
                    $useSc = (bool)($useStarComms ?? true);
                ?>
                <p class="mb-2">
                    <strong><i class="bi bi-broadcast"></i> <?= trans('events.starcomms_usage') ?></strong>
                    <?php if ($useSc): ?>
                        <span class="badge text-bg-success"><?= trans('events.starcomms_usage_on') ?></span>
                    <?php else: ?>
                        <span class="badge text-bg-secondary"><?= trans('events.starcomms_usage_off') ?></span>
                        <small class="text-muted d-block mt-1"><?= trans('events.starcomms_presence_discord') ?></small>
                    <?php endif; ?>
                </p>
            <?php endif; ?>
            <div class="mt-3">
                <?= nl2br(htmlspecialchars(strip_tags($event['description']))) ?>
            </div>
        </div>

        <?php
            // ===================================================================
            // CROSS-ORG COLLABORATION SECTION (under the title/description).
            // Shown for both the original shared event (is_shared_copy=0) and
            // for accepted copies (is_shared_copy=1) when collab_share_id is
            // present and the portal registry returned share detail.
            // - Copies: badge "Condiviso da {from_org.name}" + sync button.
            // - Originals: badge "Evento condiviso con {N} org".
            // - Both: list of OTHER participating orgs with live participant
            //   counts (own org filtered out by the controller).
            // - Registry unreachable: muted fallback.
            // ===================================================================
            $hasCollab = !empty($event['collab_share_id']);
            $isSharedCopy = (int)($event['is_shared_copy'] ?? 0) === 1;
            $collabAvailable = $hasCollab && $collabShare !== null;
        ?>
        <?php if ($hasCollab): ?>
        <div class="card border-info mb-3 mt-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-share"></i>
                    <?php if ($isSharedCopy && $collabAvailable && !empty($collabShare['from_org']['name'])): ?>
                        <?= trans('admin_collab.event_share_shared_by_label', ['name' => htmlspecialchars($collabShare['from_org']['name'])]) ?>
                    <?php elseif ($isSharedCopy): ?>
                        <?= trans('admin_collab.event_share_shared_by') ?>
                    <?php else: ?>
                        <?= trans('admin_collab.event_share_original_header', ['count' => count($collabParticipants)]) ?>
                    <?php endif; ?>
                </span>
                <?php if ($isSharedCopy && !empty($event['collab_last_sync'])): ?>
                    <small class="text-muted"><i class="bi bi-clock-history"></i> <?= trans('admin_collab.event_share_last_sync') ?>: <?= htmlspecialchars($event['collab_last_sync']) ?></small>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (!$collabAvailable): ?>
                    <p class="text-muted small mb-2"><?= trans('admin_collab.event_share_participants_unavailable') ?></p>
                <?php else: ?>
                    <?php
                        // Star Comms relay info from event_data
                        $scAvailable = !empty($collabShare['event_data']['starcomms_available']);
                        $scHostName  = $collabShare['event_data']['starcomms_host_org_name'] ?? '';
                        $scHostId    = $collabShare['event_data']['starcomms_host_org_id'] ?? null;
                        // Launcher URLs minted by the host for this org (partner view)
                        $scLaunchers = $starcommsLaunchers ?? [];
                    ?>
                    <?php if ($scAvailable): ?>
                        <div class="alert alert-warning py-2 mb-2">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <i class="bi bi-broadcast"></i>
                                <strong><?= trans('admin_collab.event_share_starcomms_available') ?></strong>
                                <?php if ($scHostName): ?>
                                    <span class="badge text-bg-warning"><?= trans('admin_collab.starcomms_host_badge') ?>: <?= htmlspecialchars($scHostName) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">(<?= trans('admin_collab.event_share_starcomms_host_none') ?>)</span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($scLaunchers) && empty($eventEnded)): ?>
                                <div class="mt-2">
                                    <div class="small text-muted mb-1"><?= trans('admin_collab.starcomms_join_links') ?>:</div>
                                    <?php
                                    // Single shard-level link: prefer __shard__ entry, fall
                                    // back to first entry for legacy data before re-sync.
                                    $scLink = null;
                                    foreach ($scLaunchers as $lnk) {
                                        if (($lnk['squad_name'] ?? '') === '__shard__') {
                                            $scLink = $lnk;
                                            break;
                                        }
                                    }
                                    if ($scLink === null) {
                                        $scLink = $scLaunchers[0];
                                    }
                                    $lnkDirectUri = $scLink['direct_uri'] ?? null;
                                    $lnkWebUrl = $scLink['launcher_url'] ?? '';
                                    ?>
                                    <a href="<?= htmlspecialchars($lnkWebUrl) ?>"
                                       data-starcomms-direct="<?= $lnkDirectUri !== null ? htmlspecialchars($lnkDirectUri) : '' ?>"
                                       data-starcomms-web="<?= htmlspecialchars($lnkWebUrl) ?>"
                                       target="_blank" rel="noopener noreferrer"
                                       class="btn btn-warning btn-sm me-1 mb-1 sc-launch-btn">
                                        <i class="bi bi-broadcast-pin"></i>
                                        <?= trans('admin_collab.starcomms_join') ?>
                                    </a>
                                    <div class="small text-muted mt-1"><?= trans('admin_collab.starcomms_join_help') ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
<?php if (!empty($scLaunchers) && empty($eventEnded)): ?>
<script>
(function() {
    // Star Comms launcher: attempt the starcomms:// protocol URI directly,
    // then fall back to the web launcher page if the protocol isn't handled.
    // This mirrors the standard custom-protocol detection pattern (Discord,
    // Steam, Zoom): set window.location to the protocol URI, then after a
    // short delay open the web URL in a new tab as a fallback. If the desktop
    // client opens, the timer is cleared by the visibilitychange event.
    document.querySelectorAll('.sc-launch-btn').forEach(function(btn) {
        btn.addEventListener('click', function(ev) {
            var directUri = btn.getAttribute('data-starcomms-direct');
            var webUrl    = btn.getAttribute('data-starcomms-web') || btn.href;
            // If no direct URI was stored, try to extract the starcomms://
            // protocol URI embedded in the web launcher URL's ?uri= param.
            // The Star Comms API wraps it as:
            //   https://star-comms.org/launch?uri=starcomms%3A%2F%2Flaunch%3F...
            // This lets us fix existing links without a host re-sync.
            if (!directUri && webUrl) {
                try {
                    var qIdx = webUrl.indexOf('?');
                    if (qIdx !== -1) {
                        var params = new URLSearchParams(webUrl.substring(qIdx + 1));
                        var encoded = params.get('uri');
                        if (encoded) {
                            var decoded = decodeURIComponent(encoded);
                            if (decoded.indexOf('starcomms://') === 0) {
                                directUri = decoded;
                            }
                        }
                    }
                } catch (e) { /* ignore parse errors — fall through to web URL */ }
            }
            if (!directUri) {
                // No direct URI — let the default <a> behavior open the web page
                return;
            }
            ev.preventDefault();
            var fallbackTimer = null;
            var opened = false;
            function onVis() {
                if (document.hidden) {
                    opened = true;
                    if (fallbackTimer) { clearTimeout(fallbackTimer); fallbackTimer = null; }
                }
            }
            document.addEventListener('visibilitychange', onVis);
            // Attempt to open the starcomms:// protocol
            window.location.href = directUri;
            // Fallback: if the page is still visible after 2.5s, the protocol
            // wasn't registered — open the web launcher page in a new tab.
            fallbackTimer = setTimeout(function() {
                document.removeEventListener('visibilitychange', onVis);
                if (!opened) {
                    window.open(webUrl, '_blank', 'noopener,noreferrer');
                }
            }, 2500);
        });
    });
})();
</script>
<?php endif; ?>
                    <?php if (!empty($collabParticipants)): ?>
                        <h6 class="text-muted small text-uppercase mb-2"><?= trans('admin_collab.event_share_participating_orgs') ?></h6>
                        <ul class="list-group list-group-flush mb-2">
                            <?php foreach ($collabParticipants as $p): ?>
                                <li class="list-group-item px-0">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span>
                                            <i class="bi bi-people-fill text-primary"></i> <?= htmlspecialchars($p['org']['name'] ?? '') ?>
                                            <?php if ($scHostId !== null && (int)($p['org']['id'] ?? 0) === (int)$scHostId): ?>
                                                <span class="badge text-bg-warning ms-1" title="<?= trans('admin_collab.starcomms_host_badge') ?>"><i class="bi bi-broadcast"></i></span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="badge bg-primary rounded-pill"><?= (int)($p['participant_count'] ?? 0) ?></span>
                                    </div>
                                    <?php if (!empty($p['vehicle_list'])): ?>
                                        <div class="mt-1 small">
                                            <i class="bi bi-truck text-muted"></i>
                                            <?php foreach ($p['vehicle_list'] as $v): ?>
                                                <span class="badge text-bg-light"><?= htmlspecialchars($v['vehicle_name'] ?? '') ?> ×<?= (int)($v['count'] ?? 0) ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="text-muted small mb-2"><?= trans('admin_collab.event_share_no_participants') ?></p>
                    <?php endif; ?>

                    <?php if (!empty($externalOrgNames)): ?>
                        <div class="mt-2 small">
                            <i class="bi bi-broadcast-pin text-warning"></i>
                            <?= trans('events.external_orgs.external_badge') ?>:
                            <?php foreach ($externalOrgNames as $idx => $extName): ?>
                                <span class="badge text-bg-warning"><?= htmlspecialchars($extName) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php
                    // Metadata sync is handled automatically by cron/collab_sync.php
                    // (every 5 min). The manual "Sync Now" button has been removed
                    // — it was redundant with the cron job.
                    ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php
        // ===================================================================
        // STAR COMMS EXTERNAL-ORG RELAY (lazy-loaded HTMX panel).
        // For event managers only, when Star Comms is active for this event
        // (org Premium + per-event use_starcomms toggle) and the event has
        // not ended. Lets the host manually register external (non-portal)
        // orgs by Discord guild ID, share the shard launcher link, and
        // assign their members to the event's nets.
        // ===================================================================
        if ($canManageEvent && $starCommsOrgActive && $useStarComms && empty($eventEnded)):
        ?>
        <div hx-get="/events/external-orgs?event_id=<?= (int)$event['id'] ?>"
             hx-trigger="load" hx-swap="innerHTML">
            <div class="card border-warning mb-3 mt-3">
                <div class="card-body text-center py-4">
                    <div class="spinner-grow spinner-grow-sm text-warning" role="status"></div>
                    <span class="ms-2 text-muted small"><?= trans('events.external_orgs.loading') ?></span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php
            $visible_lists = 0;
            if ($event['allow_join'] ?? true) $visible_lists++;
            if ($event['allow_maybe'] ?? false) $visible_lists++;
            if ($event['allow_decline'] ?? true) $visible_lists++;
            $list_style = ($visible_lists === 1) ? 'width:100%; column-count: 2; column-gap: 32px;' : 'display:flex; flex-direction:column; align-items:flex-start;';
        ?>
        <?php if (!empty($event['discord_message_id'])): ?>
        <div class="event-participants mt-4 pt-3" style="font-size:0.9em; border-top:1px solid var(--bs-border-color); display:flex; gap:32px; flex-wrap: wrap;">
            
            <?php if ($event['allow_join'] ?? true): ?>
            <div style="flex:1; min-width:120px;">
                <strong>✅ <?= trans('events.show.participating') ?> (<?= count($participants[\App\Enum\EventSubscriptionStatus::ACCEPTED->value] ?? []) ?>):</strong>
                <div style="margin-top: 8px; <?= $list_style ?>">
                <?php if (empty($participants[\App\Enum\EventSubscriptionStatus::ACCEPTED->value])): ?>
                    <div>Nessuno</div>
                <?php else: ?>
                    <?php foreach ($participants[\App\Enum\EventSubscriptionStatus::ACCEPTED->value] as $a): ?>
                        <div style="break-inside: avoid;"><?= htmlspecialchars($a) ?></div>
                    <?php endforeach; ?>
                <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($event['allow_maybe'] ?? false): ?>
            <div style="flex:1; min-width:120px;">
                <strong>🤔 <?= trans('events.show.maybe') ?> (<?= count($participants[\App\Enum\EventSubscriptionStatus::MAYBE->value] ?? []) ?>):</strong>
                <div style="margin-top: 8px; <?= $list_style ?>">
                <?php if (empty($participants[\App\Enum\EventSubscriptionStatus::MAYBE->value])): ?>
                    <div>Nessuno</div>
                <?php else: ?>
                    <?php foreach ($participants[\App\Enum\EventSubscriptionStatus::MAYBE->value] as $m): ?>
                        <div style="break-inside: avoid;"><?= htmlspecialchars($m) ?></div>
                    <?php endforeach; ?>
                <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($event['allow_decline'] ?? true): ?>
            <div style="flex:1; min-width:120px;">
                <strong>❌ <?= trans('events.show.declining') ?> (<?= count($participants[\App\Enum\EventSubscriptionStatus::DECLINED->value] ?? []) ?>):</strong>
                <div style="margin-top: 8px; <?= $list_style ?>">
                <?php if (empty($participants[\App\Enum\EventSubscriptionStatus::DECLINED->value])): ?>
                    <div>Nessuno</div>
                <?php else: ?>
                    <?php foreach ($participants[\App\Enum\EventSubscriptionStatus::DECLINED->value] as $d): ?>
                        <div style="break-inside: avoid;"><?= htmlspecialchars($d) ?></div>
                    <?php endforeach; ?>
                <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; // end if discord_message_id ?>

        <?php if (!empty($squads)): ?>
        <div class="mt-4 pt-3" style="border-top:1px solid var(--bs-border-color);">
            <div class="row">
            <?php foreach ($squads as $sq): ?>
                <div class="col-md-6 mb-3">
                    <strong>🛡️ <?= htmlspecialchars($sq['name']) ?></strong>
                    <div style="margin-top: 8px;">
                    <?php 
                    $members = $sq['members'] ?? [];
                    usort($members, function($a, $b) {
                        return ($b['is_leader'] ?? 0) <=> ($a['is_leader'] ?? 0);
                    });
                    if (empty($members)): ?>
                        <div class="text-muted">Nessun membro</div>
                    <?php else: ?>
                        <?php foreach ($members as $m): 
                            $name = $m['username'] ?? $m['name'] ?? $m['user_name'] ?? $m['discord_nick'] ?? $m['display_name'] ?? $m['discord_name'] ?? 'Unknown';
                        ?>
                            <div>
                                <?= !empty($m['is_leader']) ? '👑' : '•' ?>
                                <?= htmlspecialchars($name) ?>
                                <?php if (!empty($m['set_name'])): ?>
                                    <span class="text-muted">(<?= htmlspecialchars(trim($m['set_name'])) ?>)</span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($assignments)): ?>
        <div class="mt-4 pt-3" style="border-top:1px solid var(--bs-border-color);">
            <div class="mb-3"><strong>🚀 Assegnazioni</strong></div>
            <div style="column-count: 1;" class="d-md-none">
            <?php foreach ($assignments as $a): 
                $u = $a['username'] ?? $a['user_name'] ?? $a['discord_nick'] ?? $a['display_name'] ?? $a['discord_name'] ?? 'Unknown';
                $v = $a['vehicle_name'] ?? $a['vehicle'] ?? 'Unknown';
                $l = \App\Service\ScwService::formatLocationLabel($a['location_name'] ?? $a['location'] ?? 'Unknown', $a['location_parent'] ?? '');
            ?>
                <div style="break-inside: avoid; margin-bottom: 4px;">
                    <strong><?= htmlspecialchars($u) ?></strong>: <?= htmlspecialchars($v) ?> @ <?= htmlspecialchars($l) ?>
                </div>
            <?php endforeach; ?>
            </div>
            <div style="column-count: 2; column-gap: 32px;" class="d-none d-md-block">
            <?php foreach ($assignments as $a): 
                $u = $a['username'] ?? $a['user_name'] ?? $a['discord_nick'] ?? $a['display_name'] ?? $a['discord_name'] ?? 'Unknown';
                $v = $a['vehicle_name'] ?? $a['vehicle'] ?? 'Unknown';
                $l = \App\Service\ScwService::formatLocationLabel($a['location_name'] ?? $a['location'] ?? 'Unknown', $a['location_parent'] ?? '');
            ?>
                <div style="break-inside: avoid; margin-bottom: 4px;">
                    <strong><?= htmlspecialchars($u) ?></strong>: <?= htmlspecialchars($v) ?> @ <?= htmlspecialchars($l) ?>
                </div>
            <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($event['image'])): ?>
            <?php 
                $imgSrc = '';
                if (is_resource($event['image'])) {
                    $data = stream_get_contents($event['image']);
                    $imgSrc = 'data:image/png;base64,' . base64_encode($data);
                } else {
                    $imgSrc = htmlspecialchars($event['image']);
                    if (strpos($imgSrc, 'http') !== 0 && strpos($imgSrc, 'data:') !== 0) {
                        $imgSrc = 'data:image/png;base64,' . base64_encode($event['image']);
                    }
                }
            ?>
            <div class="w-100 mt-4">
                <img src="<?= $imgSrc ?>" alt="Event Image" style="width:100%; border-radius:4px; object-fit: cover; aspect-ratio: 64/9;">
            </div>
        <?php endif; ?>

        <?php if (!empty($event['discord_message_id'])): ?>
        <div class="event-actions mt-4">
            <?php if (time() > $end_ts): ?>
                <span class="text-danger fst-italic"><?= trans('events.show.event_ended') ?></span>
            <?php else: ?>
                <?php if ($event['allow_join'] ?? true): ?>
                    <button type="button" class="btn btn-success px-4" onclick="toggleSignup(<?= $event['id'] ?>, '<?= \App\Enum\EventSubscriptionStatus::ACCEPTED->value ?>')"><?= trans('events.show.join_btn') ?></button>
                <?php endif; ?>
                <?php if ($event['allow_maybe'] ?? false): ?>
                    <button type="button" class="btn btn-warning px-4" onclick="toggleSignup(<?= $event['id'] ?>, '<?= \App\Enum\EventSubscriptionStatus::MAYBE->value ?>')"><?= trans('events.show.maybe_btn') ?></button>
                <?php endif; ?>
                <?php if ($event['allow_decline'] ?? true): ?>
                    <button type="button" class="btn btn-danger px-4" onclick="toggleSignup(<?= $event['id'] ?>, '<?= \App\Enum\EventSubscriptionStatus::DECLINED->value ?>')"><?= trans('events.show.decline_btn') ?></button>
                <?php endif; ?>
                <?php if ($event['allow_remove'] ?? true): ?>
                    <button type="button" class="btn btn-secondary px-4" onclick="toggleSignup(<?= $event['id'] ?>, '<?= \App\Enum\EventSubscriptionStatus::REMOVED->value ?>')"><?= trans('events.show.cancel_btn') ?></button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php endif; // end if discord_message_id ?>
    </div>
</div>

<?php
    // ===================================================================
    // LINKED OPERATION / SELL GROUP BLOCK (below the event card)
    // - If the event has an operation_id (or is a sell_group event with a
    //   generic PENDING operation available) → link to /operation?id=XX
    //   + the operation's approved-transactions cash net.
    // - If sell_group=1 but no generic operation exists yet → badge only.
    // The link uses the `return_to` param (Operations domain convention,
    // copilot-instructions §8) so the operation detail "back" button returns
    // to this event page.
    // ===================================================================
    $linkedOperationId = $linkedOperationId ?? null;
    $operationCash     = $operationCash ?? null;
    $isSellGroup       = $isSellGroup ?? false;
?>
<?php if ($linkedOperationId !== null || $isSellGroup): ?>
<div class="card mb-3">
    <div class="card-body py-2">
        <?php if ($linkedOperationId !== null): ?>
            <?php
                $cashAbs    = abs((int)$operationCash);
                $cashSign   = $operationCash >= 0 ? '+' : '-';
                $cashClass  = $operationCash >= 0 ? 'text-success' : 'text-danger';
                $opLinkFrom = '/events/show?id=' . (int)$event['id'];
                $opLink     = '/operation?id=' . (int)$linkedOperationId . '&return_to=' . urlencode($opLinkFrom);
            ?>
            <p class="mb-0">
                <i class="bi bi-link-45deg"></i>
                <strong><?= trans('events.show.linked_operation') ?>:</strong>
                <a href="<?= htmlspecialchars($opLink) ?>" class="fw-bold"><?= '#' . (int)$linkedOperationId ?></a>
                &nbsp;
                <strong><?= trans('events.show.operation_cash') ?>:</strong>
                <span class="fw-bold <?= $cashClass ?>"><?= $cashSign ?><?= number_format($cashAbs, 0, ',', '.') ?></span> aUEC
            </p>
        <?php else: ?>
            <p class="mb-0 text-muted">
                <i class="bi bi-tag"></i>
                <span class="badge bg-secondary"><?= trans('events.sell_group') ?></span>
                <?= trans('events.show.sell_group_no_operation') ?>
            </p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if (isset($canManageEvent) && $canManageEvent): ?>
<!-- Modal Conferma Pubblicazione / Aggiornamento -->
<div class="modal fade" id="publishEventModal" tabindex="-1" aria-labelledby="publishEventModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="publishEventModalLabel"><?= empty($event['discord_event_id']) ? trans('events.show.publish_discord_title') : trans('events.show.sync_discord_title') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <?= empty($event['discord_event_id']) 
            ? trans('events.show.publish_msg_long')
            : trans('events.show.sync_msg') 
        ?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('events.show.cancel_btn') ?></button>
        <form action="/events/publish" method="POST" class="d-inline" id="publishForm">
    <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= htmlspecialchars($event['id']) ?>">
            <button type="submit" class="btn <?= empty($event['discord_event_id']) ? 'btn-primary' : 'btn-warning' ?>" id="btnConfirmPublish">
                <i class="bi bi-arrow-repeat"></i> <?= empty($event['discord_event_id']) ? trans('events.show.publish_btn') : trans('events.show.update_btn') ?>
            </button>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Modal Conferma Eliminazione -->
<?php if (isset($canEditEvent) && $canEditEvent): ?>
<div class="modal fade" id="deleteEventModal" tabindex="-1" aria-labelledby="deleteEventModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="deleteEventModalLabel"><?= trans('events.show.confirm_delete_modal_title') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <?= trans('events.show.delete_msg_long') ?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('events.show.cancel_btn') ?></button>
        <form action="/events/delete" method="POST" class="d-inline" id="deleteForm">
    <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= htmlspecialchars($event['id']) ?>">
            <button type="submit" class="btn btn-danger" id="btnConfirmDelete">
                <i class="bi bi-trash"></i> <?= trans('events.show.delete_event_btn') ?>
            </button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>
<!-- Modal Conferma Disattivazione Star Comms per l'evento -->
<?php if (!empty($starCommsOrgActive) && isset($canManageEvent) && $canManageEvent && empty($eventEnded) && !empty($useStarComms)): ?>
<div class="modal fade" id="starCommsOffModal" tabindex="-1" aria-labelledby="starCommsOffModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="starCommsOffModalLabel"><?= trans('events.starcomms_confirm_off_title') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <?= trans('events.starcomms_confirm_off_body') ?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('events.show.cancel_btn') ?></button>
        <form action="/events/toggle-starcomms" method="POST" class="d-inline" id="starCommsOffForm">
    <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= htmlspecialchars($event['id']) ?>">
            <button type="submit" class="btn btn-danger" id="btnConfirmStarCommsOff">
                <i class="bi bi-broadcast"></i> <?= trans('events.starcomms_disable') ?>
            </button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>
<?php endif; // end canManageEvent modal block ?>

<script>
function toggleSignup(eventId, status) {
    const formData = new FormData();
    formData.append('event_id', eventId);
    formData.append('status', status);
    
    fetch('/events/signup', {
        method: 'POST',
        headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            window.location.reload();
        } else {
            alert(data.error || '<?= addslashes(trans("events.show.generic_error")) ?>');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        alert('<?= addslashes(trans("events.show.network_error")) ?>');
    });
}

document.addEventListener('DOMContentLoaded', function() {
    const publishForm = document.getElementById('publishForm');
    if (publishForm) {
        publishForm.addEventListener('submit', function() {
            const btn = document.getElementById('btnConfirmPublish');
            btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span> <?= trans('events.show.publishing') ?>';
            btn.disabled = true;
        });
    }

    const deleteForm = document.getElementById('deleteForm');
    if (deleteForm) {
        deleteForm.addEventListener('submit', function() {
            const btn = document.getElementById('btnConfirmDelete');
            btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span> <?= trans('events.show.deleting') ?>';
            btn.disabled = true;
        });
    }
});
</script>

<!-- ===================== SHARE EVENT MODAL ===================== -->
<?php if (isset($eventShareable) && $eventShareable && isset($canManageEvent) && $canManageEvent): ?>
<?php
// Data is prepared by EventController::show():
// - $discoveryOrgs: available orgs to share with
// - $existingShares: active shares for this event (from portal)
$portalReachable = $discoveryOrgs !== null;
// Detect existing broadcast share
$hasExistingBroadcast = false;
$invitedOrgIds = [];
$invitedOrgs = []; // [org_id => ['share' => shareRow, 'response' => responseRow|null]]
if (!empty($existingShares)) {
    foreach ($existingShares as $share) {
        if ($share['is_broadcast'] ?? false) {
            $hasExistingBroadcast = true;
        } elseif ($share['to_org'] !== null) {
            $oid = (int)$share['to_org']['id'];
            $invitedOrgIds[] = $oid;
            $invitedOrgs[$oid] = $share;
        }
    }
}
// Remaining orgs (discovery minus already-invited)
$remainingOrgs = [];
if (!empty($discoveryOrgs)) {
    foreach ($discoveryOrgs as $org) {
        $oid = (int)$org['org']['id'];
        if (!in_array($oid, $invitedOrgIds, true)) {
            $remainingOrgs[] = $org;
        }
    }
}
?>
<div class="modal fade" id="shareEventModal" tabindex="-1" aria-labelledby="shareEventModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="shareEventModalLabel"><i class="bi bi-share"></i> <?= trans('admin_collab.event_share_modal_title') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <?php if (!$portalReachable): ?>
          <div class="alert alert-warning"><?= trans('admin_collab.portal_unreachable') ?></div>
        <?php elseif (empty($discoveryOrgs)): ?>
          <div class="alert alert-info"><?= trans('admin_collab.no_discovery') ?></div>
        <?php else: ?>

          <?php if ($hasExistingBroadcast): ?>
            <!-- Already shared with all — no re-broadcast possible -->
            <div class="alert alert-success">
              <i class="bi bi-check-circle"></i> <?= trans('admin_collab.event_share_already_broadcast') ?>
            </div>
            <?php if (!empty($existingShares[0]['responses'])): ?>
              <h6 class="text-muted small text-uppercase mb-2"><?= trans('admin_collab.event_share_shared_with') ?></h6>
              <ul class="list-group mb-3">
                <?php foreach ($existingShares[0]['responses'] as $resp): ?>
                  <li class="list-group-item d-flex justify-content-between align-items-center px-2">
                    <span><i class="bi bi-people text-primary"></i> <?= htmlspecialchars($resp['org']['name'] ?? '') ?></span>
                    <?php
                      $respBadge = match($resp['response'] ?? '') {
                        'accepted' => '<span class="badge bg-success">' . trans('admin_collab.event_share_status_accepted') . '</span>',
                        'declined' => '<span class="badge bg-danger">' . trans('admin_collab.event_share_status_declined') . '</span>',
                        'withdrawn' => '<span class="badge bg-secondary">' . trans('admin_collab.event_share_status_withdrawn') . '</span>',
                        default => '<span class="badge bg-warning">' . trans('admin_collab.event_share_status_pending') . '</span>',
                      };
                      echo $respBadge;
                    ?>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
            <!-- Cancel broadcast button -->
            <form action="/admin/collaboration/events/cancel" method="POST" class="mt-3" id="cancelBroadcastForm">
              <?= csrf_field() ?>
              <input type="hidden" name="share_id" value="<?= (int)($existingShares[0]['id'] ?? 0) ?>">
              <input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>">
              <button type="submit" class="btn btn-outline-danger btn-sm" data-confirm="<?= trans('admin_collab.event_share_cancel_confirm') ?>">
                <i class="bi bi-x-circle"></i> <?= trans('admin_collab.event_share_cancel') ?>
              </button>
            </form>

          <?php else: ?>
            <!-- Targeted shares (if any) + option to share with more -->
            <?php if (!empty($invitedOrgs)): ?>
              <h6 class="text-muted small text-uppercase mb-2"><?= trans('admin_collab.event_share_already_shared_orgs') ?></h6>
              <ul class="list-group mb-3">
                <?php foreach ($invitedOrgs as $oid => $share): ?>
                  <li class="list-group-item d-flex justify-content-between align-items-center px-2">
                    <span><i class="bi bi-people text-primary"></i> <?= htmlspecialchars($share['to_org']['name'] ?? '') ?></span>
                    <div class="d-flex align-items-center gap-2">
                      <?php
                        // Determine status from share row status (targeted share status IS the response)
                        $shareStatus = $share['status'] ?? 'pending';
                        $statusBadge = match($shareStatus) {
                          'accepted' => '<span class="badge bg-success">' . trans('admin_collab.event_share_status_accepted') . '</span>',
                          'declined' => '<span class="badge bg-danger">' . trans('admin_collab.event_share_status_declined') . '</span>',
                          'cancelled' => '<span class="badge bg-secondary">' . trans('admin_collab.event_share_status_cancelled') . '</span>',
                          default => '<span class="badge bg-warning">' . trans('admin_collab.event_share_status_pending') . '</span>',
                        };
                        echo $statusBadge;
                      ?>
                      <?php if ($shareStatus === 'pending' || $shareStatus === 'accepted'): ?>
                        <form action="/admin/collaboration/events/cancel-org" method="POST" class="d-inline" id="cancelOrgForm_<?= $oid ?>">
                          <?= csrf_field() ?>
                          <input type="hidden" name="share_id" value="<?= (int)$share['id'] ?>">
                          <input type="hidden" name="to_org_id" value="<?= $oid ?>">
                          <input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>">
                          <button type="submit" class="btn btn-outline-danger btn-sm" data-confirm="<?= trans('admin_collab.event_share_cancel_org_confirm') ?>">
                            <i class="bi bi-x-circle"></i>
                          </button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>

            <?php if (empty($remainingOrgs)): ?>
              <div class="alert alert-info"><?= trans('admin_collab.event_share_no_additional_orgs') ?></div>
            <?php else: ?>
              <form action="/admin/collaboration/events/share" method="POST" id="shareEventForm">
                <?= csrf_field() ?>
                <input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>">

                <?php if (empty($invitedOrgs)): ?>
                  <!-- First share: show broadcast option -->
                  <div class="mb-3">
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="is_broadcast" id="share_broadcast" checked>
                      <label class="form-check-label" for="share_broadcast">
                        <strong><?= trans('admin_collab.event_share_broadcast') ?></strong>
                        <div class="small text-muted"><?= trans('admin_collab.event_share_broadcast_desc') ?></div>
                      </label>
                    </div>
                  </div>
                <?php endif; ?>

                <div class="mb-3" id="shareOrgsList" <?= empty($invitedOrgs) ? 'style="display:none;"' : '' ?>>
                  <label class="form-label fw-bold">
                    <?= !empty($invitedOrgs) ? trans('admin_collab.event_share_remaining_orgs') : trans('admin_collab.event_share_select_orgs') ?>:
                  </label>
                  <div class="row">
                    <?php foreach ($remainingOrgs as $org): ?>
                      <div class="col-md-6 mb-1">
                        <div class="form-check">
                          <input class="form-check-input" type="checkbox" name="to_org_ids[]" value="<?= (int)$org['org']['id'] ?>" id="org_<?= (int)$org['org']['id'] ?>">
                          <label class="form-check-label" for="org_<?= (int)$org['org']['id'] ?>">
                            <?= htmlspecialchars($org['org']['name']) ?>
                            <small class="text-muted">(<?= htmlspecialchars($org['org']['slug']) ?>)</small>
                          </label>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>

                <div class="mb-3">
                  <label class="form-label"><?= trans('admin_collab.event_share_message') ?></label>
                  <textarea name="message" class="form-control" rows="2"
                    placeholder="<?= trans('admin_collab.event_share_message_placeholder') ?>"></textarea>
                </div>

                <?php
                $sc = new \App\Service\StarCommsService();
                if ($sc->isNetGenerationActive()):
                ?>
                  <div class="alert alert-info">
                    <i class="bi bi-broadcast"></i> <strong><?= trans('admin_collab.event_share_starcomms_host') ?></strong>
                    <div class="small"><?= trans('admin_collab.event_share_starcomms_host_desc') ?></div>
                  </div>
                <?php endif; ?>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        <?php endif; ?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('events.show.cancel_btn') ?></button>
        <?php if ($portalReachable && !empty($discoveryOrgs) && !$hasExistingBroadcast && !empty($remainingOrgs)): ?>
          <button type="submit" form="shareEventForm" class="btn btn-primary" id="btnConfirmShare">
            <i class="bi bi-share"></i>
            <?= !empty($invitedOrgs) ? trans('admin_collab.event_share_share_additional') : trans('admin_collab.event_share_btn') ?>
          </button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<script>
(function() {
    var broadcast = document.getElementById('share_broadcast');
    var orgsList = document.getElementById('shareOrgsList');
    if (broadcast && orgsList) {
        function update() {
            orgsList.style.display = broadcast.checked ? 'none' : '';
        }
        broadcast.addEventListener('change', update);
        update();
    }
    var form = document.getElementById('shareEventForm');
    if (form) {
        form.addEventListener('submit', function() {
            var btn = document.getElementById('btnConfirmShare');
            if (btn) {
                btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span>';
                btn.disabled = true;
            }
        });
    }
})();
</script>
<?php endif; ?>

<!-- ===================== WITHDRAW EVENT MODAL ===================== -->
<?php if ((int)($event['is_shared_copy'] ?? 0) === 1 && !empty($event['collab_share_id']) && isset($canManageEvent) && $canManageEvent && empty($eventEnded)): ?>
<div class="modal fade" id="withdrawEventModal" tabindex="-1" aria-labelledby="withdrawEventModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="withdrawEventModalLabel"><i class="bi bi-box-arrow-right"></i> <?= trans('admin_collab.event_share_withdraw') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p><?= trans('admin_collab.event_share_withdraw_confirm') ?></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('events.show.cancel_btn') ?></button>
        <form action="/admin/collaboration/events/withdraw" method="POST" class="d-inline" id="withdrawForm">
          <?= csrf_field() ?>
          <input type="hidden" name="share_id" value="<?= (int)$event['collab_share_id'] ?>">
          <input type="hidden" name="event_id" value="<?= (int)$event['id'] ?>">
          <button type="submit" class="btn btn-warning" id="btnConfirmWithdraw">
            <i class="bi bi-box-arrow-right"></i> <?= trans('admin_collab.event_share_withdraw') ?>
          </button>
        </form>
      </div>
    </div>
  </div>
</div>
<script>
(function() {
    var form = document.getElementById('withdrawForm');
    if (form) {
        form.addEventListener('submit', function() {
            var btn = document.getElementById('btnConfirmWithdraw');
            btn.innerHTML = '<span class="spinner-grow spinner-grow-sm" role="status" aria-hidden="true"></span>';
            btn.disabled = true;
        });
    }
})();
</script>
<?php endif; ?>

<?php
// NOTE: The old "SHARED EVENT INFO" (for shared copies) and
// "SHARED EVENT PARTICIPANTS" (for originals) sections that lived here were
// replaced by the unified cross-org collaboration section rendered near the
// top of the event card (under the title/description). That section uses the
// $collabShare + $collabParticipants variables prepared by
// EventController::show() via EventCollabService::getEventShareDetail().
?>
