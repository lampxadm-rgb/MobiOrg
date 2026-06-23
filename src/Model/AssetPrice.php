<?php

declare(strict_types=1);

namespace App\Model;

use App\Enum\AssetType;

class AssetPrice
{
    public int $id;
    public AssetType $type;
    public int $reference_id;
    public ?int $auec;
    public ?int $credits;
    public string $payment_method;

    public function __construct(array $data)
    {
        $this->id = (int)($data['id'] ?? 0);
        $this->type = AssetType::tryFrom($data['type'] ?? '') ?? AssetType::ITEM;
        $this->reference_id = (int)($data['reference_id'] ?? 0);
        $this->auec = isset($data['auec']) ? (int)$data['auec'] : null;
        $this->credits = isset($data['credits']) ? (int)$data['credits'] : null;
        $this->payment_method = (string)($data['payment_method'] ?? 'none');
    }
}
