<?php

namespace App\Models\Bom;

use App\Models\MasterData\Material;
use App\Support\MaterialTypeRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * BOM 明细（按类型分表）
 *
 * 每个物料类型一张表（bom_items_electronic / _structural / _pcb / ...），
 * 表结构不同；同一份 BOM 的各类型行通过 bom_code + product_code 关联。
 */
class BomItem extends Model
{
    protected $guarded = [];

    protected $casts = [
        'qty' => 'decimal:4',
        'loss_rate' => 'decimal:2',
    ];

    /** 取某类型的明细模型（动态表名） */
    public static function for(string $type): self
    {
        $model = new self();
        $model->setTable(MaterialTypeRegistry::bomTable($type));

        return $model;
    }

    public function bomHeader(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }
}
