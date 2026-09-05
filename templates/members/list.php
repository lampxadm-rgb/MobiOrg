<?php
// Partial view rendered by UserController::renderList() for HTMX lazy loading.
// Variables available: $registeredRows, $unregisteredRows, $botReachable
/** @var array $registeredRows */
/** @var array $unregisteredRows */
/** @var bool $botReachable */
/** @var array $creditBalances */
/** @var bool $isAdmin */
?>
<div id="members-container-inner">
    <?php if (!$botReachable): ?>
        <div class="alert alert-warning" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            <?= trans('members.bot_unreachable') ?>
        </div>
    <?php endif; ?>

    <?php if (empty($registeredRows) && empty($unregisteredRows)): ?>
        <div class="alert alert-info" role="alert">
            <?= trans('members.no_members') ?>
        </div>
    <?php else: ?>
        <?php if ($isAdmin): ?>
        <div class="d-flex justify-content-end mb-3">
            <form action="/members/sync-roster" method="POST">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?? '' ?>">
                <button type="submit" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-arrow-repeat"></i>
                    <?= trans('members.sync_roster') ?>
                </button>
            </form>
        </div>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th scope="col"><?= trans('members.username') ?></th>
                        <th scope="col"><?= trans('members.sc_handle') ?></th>
                        <th scope="col"><?= trans('members.discord_name') ?></th>
                        <th scope="col"><?= trans('members.display_name') ?></th>
                        <th scope="col"><?= trans('members.nick') ?></th>
                        <th scope="col"><?= trans('members.roles') ?></th>
                        <th scope="col"><?= trans('members.licences') ?></th>
                        <th scope="col"><?= trans('members.registered') ?></th>
                        <th scope="col"><?= trans('members.password_set') ?></th>
                        <th scope="col"><?= trans('members.status') ?></th>
                        <th scope="col"><?= trans('members.theme') ?></th>
                        <th scope="col"><?= trans('members.credits') ?></th>
                        <th scope="col"><?= trans('members.registered_on') ?></th>
                        <th scope="col"><?= trans('members.last_login') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($registeredRows as $row): ?>
                        <?php
                        $user = $row['user'];
                        $hasPassword = !empty($user->password);
                        $sortName = mb_strtolower($user->username);
                        ?>
                        <tr>
                            <td>
                                <?php if ($isAdmin): ?>
                                    <a href="/profile?user_id=<?= $user->id ?>" class="text-decoration-none fw-bold">
                                        <?= htmlspecialchars($user->username) ?>
                                    </a>
                                <?php else: ?>
                                    <strong><?= htmlspecialchars($user->username) ?></strong>
                                <?php endif; ?>
                                <?php if ($row['is_owner']): ?>
                                    <span class="badge text-bg-warning ms-1"><?= trans('members.is_owner') ?></span>
                                <?php endif; ?>
                                <?php if (!$row['in_discord']): ?>
                                    <span class="badge text-bg-secondary ms-1"><?= trans('members.not_in_discord') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($user->sc_handle)): ?>
                                    <?= htmlspecialchars($user->sc_handle) ?>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($row['discord_name'] ?? '') ?></td>
                            <td><?= htmlspecialchars($row['discord_display_name'] ?? '') ?></td>
                            <td><?= htmlspecialchars($row['discord_nick'] ?? '') ?></td>
                            <td>
                                <?php if (!empty($row['discord_roles'])): ?>
                                    <?php foreach ($row['discord_roles'] as $role): ?>
                                        <?php
                                        $roleName = is_array($role) ? ($role['name'] ?? '') : (string)$role;
                                        if ($roleName === '') continue;
                                        ?>
                                        <span class="badge text-bg-primary me-1 mb-1"><?= htmlspecialchars($roleName) ?></span>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php $rowLicences = $licencesByUser[(int)$user->id] ?? []; ?>
                                <?php if ($rowLicences !== []): ?>
                                    <?php foreach (array_slice($rowLicences, 0, 5) as $licence): ?>
                                        <i class="bi <?= htmlspecialchars($licence['icon']) ?> text-primary me-1"
                                           title="<?= htmlspecialchars($licence['code'] . ' — ' . $licence['name']) ?>"></i>
                                    <?php endforeach; ?>
                                    <?php if (count($rowLicences) > 5): ?>
                                        <span class="badge text-bg-secondary" title="<?= htmlspecialchars(implode(', ', array_column($rowLicences, 'code'))) ?>">+<?= count($rowLicences) - 5 ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge text-bg-success"><?= trans('members.registered') ?></span>
                            </td>
                            <td>
                                <?php if ($hasPassword): ?>
                                    <span class="badge text-bg-success"><?= trans('members.password_set') ?></span>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary"><?= trans('members.no_password') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($user->locked): ?>
                                    <span class="badge text-bg-danger"><?= trans('members.locked') ?></span>
                                <?php else: ?>
                                    <span class="badge text-bg-success"><?= trans('members.active') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge text-bg-info"><?= htmlspecialchars(ucfirst($user->theme_mode)) ?></span>
                            </td>
                            <td>
                                <?php $bal = $creditBalances[$user->id] ?? 0.0; ?>
                                <?php if ($isAdmin): ?>
                                    <a href="/profile/credits?user_id=<?= $user->id ?>"
                                       class="text-decoration-none fw-bold <?= $bal > 0 ? 'text-success' : 'text-muted' ?>">
                                        <?= number_format($bal, 2, ',', '.') ?>
                                    </a>
                                    <?php /* <a href="/admin/credits/adjust?user_id=<?= $user->id ?>"
                                       class="btn btn-sm btn-outline-warning ms-1"
                                       title="<?= trans('members.adjust_credits') ?>">
                                        <i class="bi bi-pencil"></i>
                                    </a> */ ?>
                                <?php else: ?>
                                    <span class="fw-bold <?= $bal > 0 ? 'text-success' : 'text-muted' ?>">
                                        <?= number_format($bal, 2, ',', '.') ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($user->init_date ?? '—') ?></td>
                            <td><?= htmlspecialchars($user->last_date ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>

                    <?php foreach ($unregisteredRows as $row): ?>
                        <tr>
                            <td>
                                <span class="text-muted">—</span>
                                <span class="badge text-bg-secondary ms-1"><?= trans('members.not_registered') ?></span>
                                <?php if ($row['is_owner']): ?>
                                    <span class="badge text-bg-warning ms-1"><?= trans('members.is_owner') ?></span>
                                <?php endif; ?>
                            </td>
                            <td><span class="text-muted">—</span></td>
                            <td><?= htmlspecialchars($row['discord_name'] ?? '') ?></td>
                            <td><?= htmlspecialchars($row['discord_display_name'] ?? '') ?></td>
                            <td><?= htmlspecialchars($row['discord_nick'] ?? '') ?></td>
                            <td>
                                <?php if (!empty($row['discord_roles'])): ?>
                                    <?php foreach ($row['discord_roles'] as $role): ?>
                                        <?php
                                        $roleName = is_array($role) ? ($role['name'] ?? '') : (string)$role;
                                        if ($roleName === '') continue;
                                        ?>
                                        <span class="badge text-bg-primary me-1 mb-1"><?= htmlspecialchars($roleName) ?></span>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge text-bg-secondary"><?= trans('members.not_registered') ?></span>
                            </td>
                            <td><span class="text-muted">—</span></td>
                            <td><span class="text-muted">—</span></td>
                            <td><span class="text-muted">—</span></td>
                            <td><span class="text-muted">—</span></td>
                            <td><span class="text-muted">—</span></td>
                            <td><span class="text-muted">—</span></td>
                            <td><span class="text-muted">—</span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>