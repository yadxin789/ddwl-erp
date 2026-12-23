<?php

namespace App\Models\Bom;

use App\Models\MasterData\Material;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BomStockCheckLine extends Model
{
    protected $fillable = [
        'check_id', 'material_id', 'material_type', 'required_qty', 'available_qty',
        'shortage_qty', 'stock_status', 'stock_created', 'remark',
    ];

    protected $casts = [
        'required_qty' => 'decimal:4',
        'available_qty' => 'decimal:4',
        'shortage_qty' => 'decimal:4',
        'stock_created' => 'boolean',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }
}
