<?php

namespace App\Models\Production;

use App\Models\MasterData\Material;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 缺料清单（生产计划/工单下达后按 BOM 自动生成）
 */
class MaterialShortage extends Model
{
    protected $fillable = [
        'shortage_no', 'source_type', 'source_id', 'source_no', 'product_material_id',
        'bom_header_id', 'plan_qty', 'status', 'total_items', 'shortage_items',
        'notified_at', 'created_by',
    ];

    protected $casts = [
        'plan_qty' => 'decimal:4',
        'notified_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(MaterialShortageLine::class, 'shortage_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'product_material_id');
    }
}
