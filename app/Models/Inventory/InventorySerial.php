<?php

namespace App\Models\Inventory;

use App\Models\MasterData\Material;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 序列号台账：单件/单机追溯，记录当前所在仓库、库位与状态。
 */
class InventorySerial extends Model
{
    protected $fillable = [
        'serial_no', 'material_id', 'lot_no', 'warehouse_id', 'location_id',
        'status', 'source_type', 'source_id', 'remark', 'created_by',
    ];

    public const STATUSES = [
        'in_stock' => '在库',
        'issued' => '已出库',
        'transferred' => '已调拨',
        'scrapped' => '已报废',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
