<?php 
    $showAll = user_can(\App\Enum\SystemRole::ADMIN) || user_can(\App\Enum\SystemRole::BANKER);
?>
<?php if (!empty($roleFunds)): ?>
    <div class="row g-3 mb-4">
        <?php foreach ($roleFunds as $role => $funds): ?>
            <?php 
                $enumRole = \App\Enum\SystemRole::tryFrom($role);
                $showRole = $showAll || ($enumRole && user_can($enumRole));
                if (!$showRole) continue;
            ?>
            <div class="col-md-3">
                <div class="card bg-success text-white h-100">
                    <div class="card-body pb-2">
                        <h6 class="card-title text-uppercase"><?= ucfirst($role) ?> Funds</h6>
                        <h3 class="card-text mb-2"><?= number_format($funds, 0, ',', '.') ?> <small class="fs-6">aUEC</small></h3>
                        
                        <?php if (!empty($detailedFunds[$role])): ?>
                            <hr class="border-light opacity-50 my-2">
                            <div class="small opacity-75 list-unstyled mb-0" style="max-height: 80px; overflow-y: auto; scrollbar-width: thin;">
                                <?php foreach ($detailedFunds[$role] as $detail): ?>
                                    <div class="d-flex justify-content-between">
                                        <span><i class="bi bi-person-circle me-1"></i> <?= htmlspecialchars($detail['username']) ?></span>
                                        <span><?= number_format($detail['total'], 0, ',', '.') ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
