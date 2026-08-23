<?php
/**
 * @var array $assetsData
 */
use App\Enum\SystemRole;
use App\Enum\AssetType;

$_hangarRoleCtx = $assetsData['role_context'] ?? null;
$_historyBase   = $_hangarRoleCtx
    ? '/assets/' . $_hangarRoleCtx . '/history'
    : '/assets/history';
$_currentPath   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/assets';
$_fromParam     = urlencode($_currentPath);
$_prices         = $prices ?? [];
$_merchantPrices = $merchantPrices ?? [];
$_isBankerView   = $_hangarRoleCtx === SystemRole::BANKER->value;
$_isMerchantView = $_hangarRoleCtx === SystemRole::MERCHANT->value;
$_auecLabel      = trans('assets.auec');
$_creditsLabel   = trans('assets.credits');
?>
<div class="card shadow-sm border-0 mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0 text-primary fw-bold"><?= htmlspecialchars($assetsData['title']) ?></h5>
        <div>
            <?php
                $isIncludeEmpty = $assetsData['include_empty'] ?? false;
                $toggleUrl = '?include_empty=' . ($isIncludeEmpty ? '0' : '1');
            ?>
            <a href="<?= $toggleUrl ?>" class="btn <?= $isIncludeEmpty ? 'btn-info' : 'btn-outline-info' ?> me-2">
                <i class="bi bi-eye<?= $isIncludeEmpty ? '' : '-slash' ?> me-1"></i> <?= trans('assets.empty_assets') ?>
            </a>
            <?php if (isset($asset_add_url)): ?>
                <button class="btn btn-primary" hx-get="<?= $asset_add_url ?>" hx-target="#modal-container">
                    <i class="bi bi-plus-lg me-1"></i> <?= trans('assets.add_asset') ?>
                </button>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if (empty($assetsData['assets'])): ?>
            <p class="text-muted mb-0"><?= trans('assets.no_assets_found') ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th><?= trans('assets.name') ?></th>
                            <th><?= trans('common.type') ?></th>
                            <th><?= trans('assets.quantity') ?></th>
                            <th><?= trans('assets.quality') ?></th>
                            <th><?= trans('assets.location') ?></th>
                            <?php if ($_isBankerView || $_isMerchantView): ?>
                            <th><?= trans('assets.price') ?></th>
                            <?php endif; ?>
                            <?php if (empty($isSquadView)): ?>
                            <th class="text-end"><?= trans('common.actions') ?></th>
                            <?php elseif (!empty($isSquadView)): ?>
                            <th class="text-end"><?= trans('assets.ask_transfer') ?></th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assetsData['assets'] as $asset): ?>
                            <tr class="<?= ($asset->status ?? '') === \App\Enum\AssetStatus::EMPTY->value ? 'table-secondary opacity-75' : '' ?>">
                                <td class="fw-bold">
                                    <?= htmlspecialchars($asset->name) ?>
                                    <?php if (($asset->status ?? '') === \App\Enum\AssetStatus::EMPTY->value): ?>
                                        <span class="badge bg-secondary ms-1"><?= trans('assets.empty_badge') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge bg-primary text-white"><?= htmlspecialchars($asset->asset_type->value ?? $asset->asset_type) ?></span></td>
                                <td><?= htmlspecialchars((string)$asset->quantity) ?></td>
                                <td><?= htmlspecialchars($asset->quality ?? trans('assets.unknown')) ?></td>
                                <td>
                                    <?= htmlspecialchars($asset->location_name ?? trans('assets.unknown')) ?>
                                </td>
                                <?php if ($_isBankerView): ?>
                                <?php
                                    $_priceKey = $asset->asset_type->value . '_' . $asset->reference_id;
                                    $_price = $_prices[$_priceKey] ?? null;
                                    $_auec = $_price ? (int)($_price->auec ?? 0) : 0;
                                    $_credits = $_price ? (int)($_price->credits ?? 0) : 0;
                                    $_pm = $_price ? ($_price->payment_method ?? 'none') : null;

                                    // Apply quality multiplier (same formula as purchaseAsset)
                                    $_qMult = asset_quality_multiplier((int)($asset->quality ?? 0));
                                    $_auecQ = (int)round($_auec * $_qMult);
                                    $_creditsQ = round($_credits * $_qMult, 2);
                                    $_hasQBonus = $_qMult > 1.0;

                                    if ($_price === null) {
                                        $_priceDisplay = '<span class="text-muted">' . trans('assets.no_price') . '</span>';
                                    } elseif ($_pm === 'auec') {
                                        $_priceDisplay = number_format($_auecQ, 0, ',', '.') . ' ' . $_auecLabel;
                                    } elseif ($_pm === 'credits') {
                                        $_priceDisplay = number_format($_creditsQ, 2, ',', '.') . ' ' . $_creditsLabel;
                                    } elseif ($_pm === 'both') {
                                        $_priceDisplay = number_format($_auecQ, 0, ',', '.') . ' ' . $_auecLabel . ' + ' . number_format($_creditsQ, 2, ',', '.') . ' ' . $_creditsLabel;
                                    } else {
                                        $_priceDisplay = number_format($_auecQ, 0, ',', '.') . ' ' . $_auecLabel . ' ' . trans('assets.or') . ' ' . number_format($_creditsQ, 2, ',', '.') . ' ' . $_creditsLabel;
                                    }
                                    if ($_hasQBonus && $_price !== null) {
                                        $_priceDisplay .= ' <span class="badge bg-primary ms-1" title="' . htmlspecialchars(trans('assets.quality_adjusted_price', ['multiplier' => number_format($_qMult, 2)])) . '">' . number_format($_qMult, 1) . 'x</span>';
                                    }
                                ?>
                                <td><?= $_priceDisplay ?></td>
                                <?php elseif ($_isMerchantView): ?>
                                <?php
                                    $_mPrice = $_merchantPrices[$asset->id] ?? null;
                                    $_auecM = $_mPrice ? (int)($_mPrice->auec ?? 0) : 0;

                                    // No quality multiplier for merchant — the configured price is final
                                    if ($_mPrice === null || $_auecM === 0) {
                                        $_priceDisplay = '<span class="text-muted">' . trans('assets.no_price') . '</span>';
                                    } else {
                                        $_priceDisplay = number_format($_auecM, 0, ',', '.') . ' ' . $_auecLabel;
                                    }
                                ?>
                                <td><?= $_priceDisplay ?></td>
                                <?php endif; ?>
                                <?php if (empty($isSquadView)): ?>
                                <td class="text-end">
                                    <a href="<?= $_historyBase ?>?id=<?= $asset->id ?>" class="btn btn-sm btn-outline-info text-dark" title="<?= trans('assets.details_manage') ?>">
                                        <i class="bi bi-gear-fill me-1"></i> <?= trans('assets.details') ?>
                                    </a>
                                    <?php if ($_hangarRoleCtx === SystemRole::BANKER->value): ?>
                                    <button class="btn btn-sm btn-outline-warning ms-1" hx-get="/assets/price?id=<?= $asset->id ?>&from=<?= $_fromParam ?>" hx-target="#modal-container" title="<?= trans('assets.configure_price') ?>">
                                        <i class="bi bi-tag-fill me-1"></i> <?= trans('assets.configure_price') ?>
                                    </button>
                                    <?php elseif ($_hangarRoleCtx === SystemRole::MERCHANT->value): ?>
                                    <button class="btn btn-sm btn-outline-warning ms-1" hx-get="/assets/merchant-price?id=<?= $asset->id ?>&from=<?= $_fromParam ?>" hx-target="#modal-container" title="<?= trans('assets.configure_price') ?>">
                                        <i class="bi bi-tag-fill me-1"></i> <?= trans('assets.configure_price') ?>
                                    </button>
                                    <?php endif; ?>
                                </td>
                                <?php elseif (!empty($isSquadView) && ($asset->status ?? '') !== 'EMPTY'): ?>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-outline-primary" hx-get="/assets/request?id=<?= $asset->id ?>&squad=1&from=<?= $_fromParam ?>" hx-target="#modal-container">
                                        <i class="bi bi-send me-1"></i> <?= trans('assets.ask_transfer') ?>
                                    </button>
                                </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<div id="modal-container"></div>
