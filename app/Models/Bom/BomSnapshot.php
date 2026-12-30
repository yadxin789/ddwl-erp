<?php

namespace App\Models\Bom;

use App\Models\Organization\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * BOM 快照：某一时点的明细 + 成本，用于版本对比与回溯。
 */
class BomSnapshot extends Model
{
    protected $table = 'bom_snapshots';

    protected $fillable = [
        'bom_header_id', 'version', 'label', 'item_count', 'total_cost',
        'payload', 'note', 'created_by',
    ];

    protected $casts = [
        'payload' => 'array',
        'total_cost' => 'float',
        'item_count' => 'int',
    ];

    public function bom(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** 明细按 type + material_id 建索引，便于对比 */
    public function itemMap(): array
    {
        $map = [];
        foreach ((array) ($this->payload ?? []) as $row) {
            $map[$row['type'].'#'.$row['material_id']] = $row;
        }

        return $map;
    }
}
