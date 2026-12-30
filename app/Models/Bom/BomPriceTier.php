<?php

namespace App\Models\Bom;

use App\Models\MasterData\Material;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 报价阶梯：数量区间价 / 客户专属价。
 */
class BomPriceTier extends Model
{
    protected $table = 'bom_price_tiers';

    protected $fillable = [
        'bom_header_id', 'material_id', 'tier_type', 'customer_name',
        'min_qty', 'max_qty', 'unit_price', 'currency',
        'valid_from', 'valid_to', 'remark',
    ];

    protected $casts = [
        'min_qty' => 'float',
        'max_qty' => 'float',
        'unit_price' => 'float',
        'valid_from' => 'date',
        'valid_to' => 'date',
    ];

    public function bom(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }

    public function rangeLabel(): string
    {
        $min = rtrim(rtrim(number_format($this->min_qty, 3, '.', ''), '0'), '.');

        if ($this->max_qty === null) {
            return $min.' 以上';
        }

        $max = rtrim(rtrim(number_format($this->max_qty, 3, '.', ''), '0'), '.');

        return $min.' ~ '.$max;
    }

    /** 数量是否落在区间 */
    public function covers(float $qty): bool
    {
        if ($qty < $this->min_qty) {
            return false;
        }

        return $this->max_qty === null || $qty <= $this->max_qty;
    }
}
