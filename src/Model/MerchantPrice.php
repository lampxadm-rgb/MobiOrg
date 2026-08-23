<?php

declare(strict_types=1);

namespace App\Model;

/**
 * Per-asset price for the MERCHANT role hangar.
 *
 * Unlike AssetPrice (keyed on type + reference_id → scw_items/scw_commodities),
 * MerchantPrice is keyed on assets.id — one price per individual asset row.
 */
class MerchantPrice
{
    public int $id;
    public int $asset_id;
    public ?int $auec;

    public function __construct(array $data)
    {
        $this->id = (int)($data['id'] ?? 0);
        $this->asset_id = (int)($data['asset_id'] ?? 0);
        $this->auec = isset($data['auec']) ? (int)$data['auec'] : null;
    }
}