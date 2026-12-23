<?php

namespace App\Models\MasterData;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Material extends Model
{
    protected $fillable = [
        'material_code', 'category_code', 'subcategory_code', 'material_type', 'name', 'spec',
        'package', 'unit', 'rohs_status', 'cost_price', 'status', 'approval_status',
        'approved_by', 'approved_at', 'remark',
    ];

    protected $casts = [
        'rohs_status' => 'integer',
        'status' => 'integer',
        'cost_price' => 'decimal:4',
        'approved_at' => 'datetime',
    ];

    /** 仅启用物料 */
    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    /** 待审核物料（BOM 批准时自动建档的料号） */
    public function scopePendingApproval($query)
    {
        return $query->where('approval_status', 'pending');
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('material_type', $type);
    }

    public function getTypeLabelAttribute(): string
    {
        return \App\Support\MaterialTypeRegistry::label(
            $this->material_type ?: \App\Support\MaterialTypeRegistry::forCategory($this->category_code)
        );
    }

    public function mpns(): HasMany
    {
        return $this->hasMany(MaterialMpn::class, 'material_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(MaterialCategory::class, 'category_code', 'category_code');
    }
}
