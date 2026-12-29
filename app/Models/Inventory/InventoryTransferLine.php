<?php

namespace App\Models\Inventory;

use App\Models\MasterData\Material;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryTransferLine extends Model
{
    protected $fillable = [
        'inventory_transfer_id', 'material_id', 'lot_no',
        'from_location_id', 'to_location_id', 'qty', 'unit_cost', 'amount', 'remark',
    ];

    protected $casts = ['qty' => 'decimal:2', 'unit_cost' => 'decimal:4', 'amount' => 'decimal:2'];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }
}
