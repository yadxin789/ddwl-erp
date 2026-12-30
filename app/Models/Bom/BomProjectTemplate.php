<?php

namespace App\Models\Bom;

use App\Models\Organization\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * BOM 项目模板：可复用的标准 BOM 结构（按产品类别沉淀）。
 */
class BomProjectTemplate extends Model
{
    protected $table = 'bom_project_templates';

    protected $fillable = [
        'code', 'name', 'product_category', 'description', 'items',
        'item_count', 'is_active', 'created_by',
    ];

    protected $casts = [
        'items' => 'array',
        'item_count' => 'int',
        'is_active' => 'bool',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
