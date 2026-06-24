<?php
/**
 * @var App\Model\User|null $user
 * @var array $bankerAssets       Array of Asset objects (role_context = banker)
 * @var array $storekeeperAssets  Array of Asset objects (role_context = storekeeper)
 * @var array $prices             Array<string, AssetPrice> indexed by "{type}_{referenceId}"
 * @var bool $includeEmpty
 */
use App\Enum\AssetStatus;
use App\Enum\AssetType;
use App\Enum\SystemRole;
use App\Model\AssetPrice;

$includeEmpty = $includeEmpty ?? false;
$prices = $prices ?? [];
$_currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/assets/org';
$_fromParam   = urlencode($_currentPath);
?>
<div class="container-fluid p-0">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <a href="/assets" class="btn btn-outline-secondary me-2"><i class="bi bi-arrow-left"></i> <?= trans('general.back') ?></a>
            <h2 class="text-primary m-0 d-inline-block align-middle"><i class="bi bi-shop me-2"></i><?= trans('assets.org_warehouse') ?></h2>
        </div>
    </div>

    <!-- Bootstrap 5 Nav Tabs -->
    <ul class="nav nav-tabs mb-3" id="orgWarehouseTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="banker-tab" data-bs-toggle="tab" data-bs-target="#banker-pane" type="button" role="tab" aria-controls="banker-pane" aria-selected="true">
                <i class="bi bi-briefcase-fill me-1"></i><?= trans('assets.banker_warehouse') ?>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="storekeeper-tab" data-bs-toggle="tab" data-bs-target="#storekeeper-pane" type="button" role="tab" aria-controls="storekeeper-pane" aria-selected="false">
                <i class="bi bi-box2-fill me-1"></i><?= trans('assets.storekeeper_warehouse') ?>
            </button>
        </li>
    </ul>

    <div class="tab-content" id="orgWarehouseTabsContent">
        <!-- BANKER Tab -->
        <div class="tab-pane fade show active" id="banker-pane" role="tabpanel" aria-labelledby="banker-tab" tabindex="0">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header">
                    <h5 class="mb-0 text-primary fw-bold"><i class="bi bi-briefcase-fill me-2"></i><?= trans('assets.banker_warehouse') ?></h5>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($bankerAssets)): ?>
                        <p class="text-muted mb-0 p-3"><?= trans('assets.no_operations') ?></p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th><?= trans('assets.asset') ?></th>
                                        <th><?= trans('common.type') ?></th>
                                        <th><?= trans('assets.quality_label') ?></th>
                                        <th><?= trans('assets.quantity') ?></th>
                                        <th><?= trans('assets.status') ?></th>
                                        <th><?= trans('assets.owner') ?></th>
                                        <th><?= trans('assets.price') ?></th>
                                        <th class="text-end"><?= trans('common.actions') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($bankerAssets as $asset): ?>
                                        <?php
                                            $priceKey = $asset->asset_type->value . '_' . $asset->reference_id;
                                            $price = $prices[$priceKey] ?? null;
                                            $auec = $price ? (int)($price->auec ?? 0) : 0;
                                            $credits = $price ? (int)($price->credits ?? 0) : 0;
                                            $paymentMethod = $price ? ($price->payment_method ?? 'none') : null;

                                            $auecLabel = trans('assets.auec');
                                            $creditsLabel = trans('assets.credits');

                                            // Apply quality multiplier (same formula as purchaseAsset)
                                            $qMult = asset_quality_multiplier((int)($asset->quality ?? 0));
                                            $auecQ = (int)round($auec * $qMult);
                                            $creditsQ = round($credits * $qMult, 2);
                                            $hasQBonus = $qMult > 1.0;

                                            if ($price === null) {
                                                $priceDisplay = '<span class="text-muted fw-bold">' . trans('assets.ask_price') . '</span>';
                                            } elseif ($paymentMethod === 'auec') {
                                                $priceDisplay = number_format($auecQ, 0, ',', '.') . ' ' . $auecLabel;
                                            } elseif ($paymentMethod === 'credits') {
                                                $priceDisplay = number_format($creditsQ, 2, ',', '.') . ' ' . $creditsLabel;
                                            } elseif ($paymentMethod === 'both') {
                                                $priceDisplay = number_format($auecQ, 0, ',', '.') . ' ' . $auecLabel . ' + ' . number_format($creditsQ, 2, ',', '.') . ' ' . $creditsLabel;
                                            } else {
                                                // 'none' — user chooses at purchase time
                                                $priceDisplay = number_format($auecQ, 0, ',', '.') . ' ' . $auecLabel . ' ' . trans('assets.or') . ' ' . number_format($creditsQ, 2, ',', '.') . ' ' . $creditsLabel;
                                            }
                                            if ($hasQBonus && $price !== null) {
                                                $priceDisplay .= ' <span class="badge bg-primary ms-1" title="' . htmlspecialchars(trans('assets.quality_adjusted_price', ['multiplier' => number_format($qMult, 2)])) . '">' . number_format($qMult, 1) . 'x</span>';
                                            }
                                        ?>
                                        <tr class="<?= ($asset->status ?? '') === AssetStatus::EMPTY->value ? 'table-secondary opacity-75' : '' ?>">
                                            <td class="fw-bold">
                                                <?= htmlspecialchars($asset->name ?? trans('assets.unknown')) ?>
                                                <?php if (($asset->status ?? '') === AssetStatus::EMPTY->value): ?>
                                                    <span class="badge bg-secondary ms-1"><?= htmlspecialchars(AssetStatus::EMPTY->label()) ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="badge bg-primary text-white"><?= htmlspecialchars($asset->asset_type->value) ?></span></td>
                                            <td>
                                                <?php
                                                    $qVal = (int)($asset->quality ?? 0);
                                                    $qBadgeClass = $qVal > 600 ? 'bg-primary' : 'bg-secondary';
                                                ?>
                                                <span class="badge <?= $qBadgeClass ?>"><?= htmlspecialchars((string)$qVal) ?></span>
                                            </td>
                                            <td><?= htmlspecialchars((string)$asset->quantity) ?></td>
                                            <td><?= htmlspecialchars($asset->status ?? '—') ?></td>
                                            <td><?= htmlspecialchars($asset->owner_username ?? '—') ?></td>
                                            <td><?= $priceDisplay ?></td>
                                            <td class="text-end">
                                                <?php if (($asset->quantity > 0) && (($asset->status ?? '') !== AssetStatus::EMPTY->value)): ?>
                                                    <button type="button" class="btn btn-sm btn-primary"
                                                        hx-get="/assets/purchase?id=<?= (int)$asset->id ?>&from=<?= $_fromParam ?>"
                                                        hx-target="#modal-container">
                                                        <i class="bi bi-cart3 me-1"></i><?= trans('assets.purchase') ?>
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- STOREKEEPER Tab -->
        <div class="tab-pane fade" id="storekeeper-pane" role="tabpanel" aria-labelledby="storekeeper-tab" tabindex="0">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header">
                    <h5 class="mb-0 text-primary fw-bold"><i class="bi bi-box2-fill me-2"></i><?= trans('assets.storekeeper_warehouse') ?></h5>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($storekeeperAssets)): ?>
                        <p class="text-muted mb-0 p-3"><?= trans('assets.no_operations') ?></p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th><?= trans('assets.asset') ?></th>
                                        <th><?= trans('common.type') ?></th>
                                        <th><?= trans('assets.quality_label') ?></th>
                                        <th><?= trans('assets.quantity') ?></th>
                                        <th><?= trans('assets.status') ?></th>
                                        <th><?= trans('assets.owner') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($storekeeperAssets as $asset): ?>
                                        <tr class="<?= ($asset->status ?? '') === AssetStatus::EMPTY->value ? 'table-secondary opacity-75' : '' ?>">
                                            <td class="fw-bold">
                                                <?= htmlspecialchars($asset->name ?? trans('assets.unknown')) ?>
                                                <?php if (($asset->status ?? '') === AssetStatus::EMPTY->value): ?>
                                                    <span class="badge bg-secondary ms-1"><?= htmlspecialchars(AssetStatus::EMPTY->label()) ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="badge bg-primary text-white"><?= htmlspecialchars($asset->asset_type->value) ?></span></td>
                                            <td>
                                                <?php
                                                    $qVal = (int)($asset->quality ?? 0);
                                                    $qBadgeClass = $qVal > 600 ? 'bg-primary' : 'bg-secondary';
                                                ?>
                                                <span class="badge <?= $qBadgeClass ?>"><?= htmlspecialchars((string)$qVal) ?></span>
                                            </td>
                                            <td><?= htmlspecialchars((string)$asset->quantity) ?></td>
                                            <td><?= htmlspecialchars($asset->status ?? '—') ?></td>
                                            <td><?= htmlspecialchars($asset->owner_username ?? '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="modal-container"></div>