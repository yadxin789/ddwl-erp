<?php

namespace App\Models\Bom;

use Illuminate\Database\Eloquent\Model;

/**
 * BOM 替代料（主料 → 替代料，带优先级）。
 */
class BomAlternate extends Model
{
    protected $table = 'bom_alternates';

    protected $fillable = ['bom_header_id', 'material_id', 'alternate_material_id', 'priority', 'remark'];
}
