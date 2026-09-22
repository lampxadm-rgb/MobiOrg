<?php
/**
 * Star Comms external-org relay panel (HTMX partial).
 *
 * Variables available (from EventStarCommsExternalController::renderExternalOrgsPartial):
 * - $event, $orgs, $netOptions, $rosterOperators, $launcher, $starCommsActive, $eventEnded
 *
 * This partial is BOTH the lazy-load target and the POST re-render response:
 * every action swaps #external-orgs-container via outerHTML.
 */
?>
<div class="card border-warning mb-3 mt-3" id="external-orgs-container">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-broadcast-pin"></i> <?= trans('events.external_orgs.title') ?></span>
        <?php if (!empty($orgs)): ?>
            <span class="badge text-bg-warning"><?= count($orgs) ?></span>
        <?php endif; ?>
    </div>
    <div class="card-body">

        <?php if (!$starCommsActive): ?>
            <div class="alert alert-warning py-2 mb-3">
                <i class="bi bi-exclamation-triangle"></i>
                <?= trans('events.external_orgs.no_premium') ?>
            </div>
        <?php endif; ?>

        <?php if ($eventEnded): ?>
            <div class="alert alert-secondary py-2 mb-3">
                <i class="bi bi-clock-history"></i>
                <?= trans('events.external_orgs.event_ended') ?>
            </div>
        <?php endif; ?>

        <?php if (!$eventEnded): ?>
        <!-- ── Shard launcher link ─────────────────────────────────────── -->
        <div class="mb-3">
            <?php if ($launcher !== null && !empty($launcher['launcher_url'])): ?>
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="bi bi-link-45deg"></i></span>
                    <input type="text" class="form-control" id="sc-external-launcher-url"
                           value="<?= htmlspecialchars($launcher['launcher_url']) ?>" readonly>
                    <button type="button" class="btn btn-outline-warning"
                            id="sc-external-launcher-copy"
                            data-sc-copy-target="#sc-external-launcher-url"
                            title="<?= trans('events.external_orgs.copy_link') ?>">
                        <i class="bi bi-clipboard"></i> <?= trans('events.external_orgs.copy_link') ?>
                    </button>
                </div>
                <div class="form-text">
                    <?= trans('events.external_orgs.link_help') ?>
                </div>
            <?php else: ?>
                <div class="alert alert-warning py-2 mb-0">
                    <i class="bi bi-exclamation-triangle"></i>
                    <?= trans('events.external_orgs.no_launcher') ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- ── Add external org form ───────────────────────────────────── -->
        <form hx-post="/events/external-orgs/add?event_id=<?= (int)$event['id'] ?>"
              hx-target="#external-orgs-container" hx-swap="outerHTML"
              class="mb-3">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
            <div class="row g-2">
                <div class="col-md-4">
                    <label class="form-label small mb-1"><?= trans('events.external_orgs.guild_id') ?></label>
                    <input type="text" name="guild_id" class="form-control form-control-sm"
                           inputmode="numeric" pattern="[0-9]{15,21}" autocomplete="off"
                           placeholder="123456789012345678" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label small mb-1"><?= trans('events.external_orgs.org_name') ?></label>
                    <input type="text" name="org_name" class="form-control form-control-sm"
                           maxlength="100" autocomplete="off"
                           placeholder="<?= trans('events.external_orgs.org_name_placeholder') ?>" required>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-warning btn-sm w-100"
                            <?= ($starCommsActive ? '' : 'disabled') ?>>
                        <i class="bi bi-plus-circle"></i> <?= trans('events.external_orgs.add') ?>
                    </button>
                </div>
            </div>
        </form>
        <?php endif; ?>

        <!-- ── Registered external orgs ────────────────────────────────── -->
        <?php if (empty($orgs)): ?>
            <p class="text-muted small mb-0"><?= trans('events.external_orgs.none') ?></p>
        <?php else: ?>
            <?php foreach ($orgs as $org): ?>
            <div class="card mb-2">
                <div class="card-header py-2 d-flex justify-content-between align-items-center">
                    <span>
                        <i class="bi bi-people"></i>
                        <strong><?= htmlspecialchars($org['org_name'] ?: ('#' . $org['guild_id'])) ?></strong>
                        <span class="badge text-bg-secondary ms-1" title="<?= trans('events.external_orgs.guild_id') ?>">
                            <i class="bi bi-discord"></i> <?= htmlspecialchars($org['guild_id']) ?>
                        </span>
                    </span>
                    <?php if (!$eventEnded): ?>
                    <form hx-post="/events/external-orgs/remove?event_id=<?= (int)$event['id'] ?>"
                          hx-target="#external-orgs-container" hx-swap="outerHTML" class="m-0">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                        <input type="hidden" name="org_id" value="<?= (int)$org['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2"
                                title="<?= trans('events.external_orgs.remove') ?>"
                                data-confirm="<?= trans('events.external_orgs.confirm_remove') ?>"
                                data-confirm-btn-class="btn-danger"
                                data-confirm-btn-text="<?= trans('common.confirm') ?>"
                                data-confirm-title="<?= trans('events.external_orgs.remove') ?>">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
                <div class="card-body py-2">
                    <!-- Assignments table -->
                    <?php if (empty($org['assignments'])): ?>
                        <p class="text-muted small mb-2"><?= trans('events.external_orgs.no_assignments') ?></p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush mb-2">
                            <?php foreach ($org['assignments'] as $a): ?>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <span class="small">
                                    <i class="bi bi-person-badge"></i>
                                    <code><?= htmlspecialchars($a['discord_id']) ?></code>
                                    <span class="badge text-bg-light ms-1" title="<?= htmlspecialchars($a['net_uid']) ?>">
                                        <i class="bi bi-broadcast"></i>
                                        <?= htmlspecialchars($a['net_name']) ?>
                                    </span>
                                </span>
                                <?php if (!$eventEnded): ?>
                                <form hx-post="/events/external-orgs/unassign?event_id=<?= (int)$event['id'] ?>"
                                      hx-target="#external-orgs-container" hx-swap="outerHTML" class="m-0">
                                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                                    <input type="hidden" name="assignment_id" value="<?= (int)$a['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary py-0 px-2"
                                            title="<?= trans('events.external_orgs.unassign') ?>">
                                        <i class="bi bi-person-dash"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <!-- Assign member form (hidden until nets exist) -->
                    <?php if (!$eventEnded && !empty($netOptions)): ?>
                    <form hx-post="/events/external-orgs/assign?event_id=<?= (int)$event['id'] ?>"
                          hx-target="#external-orgs-container" hx-swap="outerHTML">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                        <input type="hidden" name="org_id" value="<?= (int)$org['id'] ?>">
                        <div class="row g-2">
                            <div class="col-6">
                                <input type="text" name="discord_id" class="form-control form-control-sm"
                                       list="sc-external-roster-<?= (int)$org['id'] ?>"
                                       inputmode="numeric" autocomplete="off"
                                       placeholder="<?= trans('events.external_orgs.discord_id') ?>" required>
                                <datalist id="sc-external-roster-<?= (int)$org['id'] ?>">
                                    <?php foreach ((array)$rosterOperators as $op): ?>
                                        <option value="<?= htmlspecialchars($op['userId']) ?>">
                                            <?= htmlspecialchars($op['displayName'] !== '' ? ($op['displayName'] . ' (' . $op['userId'] . ')') : $op['userId']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </datalist>
                            </div>
                            <div class="col-5">
                                <select name="net_uid" class="form-select form-select-sm" required>
                                    <option value="" disabled selected><?= trans('events.external_orgs.net') ?></option>
                                    <?php foreach ($netOptions as $uid => $label): ?>
                                        <option value="<?= htmlspecialchars($uid) ?>"><?= htmlspecialchars($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-1 d-flex align-items-center">
                                <button type="submit" class="btn btn-sm btn-success py-0 px-2"
                                        <?= ($starCommsActive ? '' : 'disabled') ?>
                                        title="<?= trans('events.external_orgs.assign') ?>">
                                    <i class="bi bi-person-plus"></i>
                                </button>
                            </div>
                        </div>
                        <?php if (!empty($rosterOperators)): ?>
                            <div class="form-text small mt-1">
                                <i class="bi bi-info-circle"></i> <?= trans('events.external_orgs.roster_hint') ?>
                            </div>
                        <?php endif; ?>
                    </form>
                    <?php elseif (!$eventEnded && empty($netOptions)): ?>
                        <div class="alert alert-light py-2 small mb-0">
                            <i class="bi bi-info-circle"></i> <?= trans('events.external_orgs.no_nets') ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($launcher['launcher_url'])): ?>
<script>
(function() {
    // Copy-to-clipboard for the shard launcher link (host shares it manually
    // with the external org — e.g. via Discord DM). Prefers the direct
    // starcomms:// URI when present (opens the desktop client immediately).
    var btn = document.getElementById('sc-external-launcher-copy');
    if (btn && !btn.dataset.bound) {
        btn.dataset.bound = '1';
        btn.addEventListener('click', function() {
            var direct = <?= json_encode($launcher['direct_uri'] ?? null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
            var web = <?= json_encode($launcher['launcher_url'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
            var text = direct || web;
            var done = function() {
                var original = btn.innerHTML;
                btn.innerHTML = '<i class="bi bi-check-lg"></i>';
                setTimeout(function() { btn.innerHTML = original; }, 1500);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(function() {
                    // Fallback: legacy execCommand path
                    var inp = document.querySelector(btn.getAttribute('data-sc-copy-target'));
                    if (inp) { inp.select(); document.execCommand('copy'); done(); }
                });
            } else {
                var inp = document.querySelector(btn.getAttribute('data-sc-copy-target'));
                if (inp) { inp.select(); document.execCommand('copy'); done(); }
            }
        });
    }
})();
</script>
<?php endif; ?>