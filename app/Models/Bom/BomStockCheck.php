<?php

namespace App\Models\Bom;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * BOM 齐套检查记录（BOM 批准时自动执行，也可手动重检）
 */
class BomStockCheck extends Model
{
    protected $fillable = [
        'check_no', 'bom_header_id', 'trigger', 'status', 'total_items', 'ok_items',
        'shortage_items', 'missing_stock_items', 'summary_json', 'checked_by', 'checked_at',
    ];

    protected $casts = [
        'summary_json' => 'array',
        'checked_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(BomStockCheckLine::class, 'check_id');
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }
}
