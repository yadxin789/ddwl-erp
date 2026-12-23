<?php

namespace App\Models\Production;

use App\Models\MasterData\Material;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialShortageLine extends Model
{
    protected $fillable = [
        'shortage_id', 'material_id', 'material_type', 'qty_per', 'required_qty',
        'available_qty', 'shortage_qty', 'handling', 'remark',
    ];

    protected $casts = [
        'qty_per' => 'decimal:4',
        'required_qty' => 'decimal:4',
        'available_qty' => 'decimal:4',
        'shortage_qty' => 'decimal:4',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }
}
