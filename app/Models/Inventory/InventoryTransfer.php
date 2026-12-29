<?php

namespace App\Models\Inventory;

use App\Models\MasterData\Material;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 库存调拨单：草稿不影响库存，过账时来源仓扣减、目标仓增加并各写一条流水。
 */
class InventoryTransfer extends Model
{
    protected $fillable = [
        'transfer_no', 'from_warehouse_id', 'to_warehouse_id', 'transfer_date',
        'status', 'remark', 'created_by', 'posted_by', 'posted_at',
    ];

    protected $casts = ['transfer_date' => 'date', 'posted_at' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(InventoryTransferLine::class);
    }

    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }
}
