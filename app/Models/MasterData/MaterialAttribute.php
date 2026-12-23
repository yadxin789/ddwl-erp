<?php

namespace App\Models\MasterData;

use App\Support\MaterialTypeRegistry;
use Illuminate\Database\Eloquent\Model;

/**
 * 物料类型属性（每个类型一张表，1:1 关联 materials）
 */
class MaterialAttribute extends Model
{
    protected $guarded = [];

    /** 取某类型的属性模型（动态表名） */
    public static function for(string $type): self
    {
        $model = new self();
        $model->setTable(MaterialTypeRegistry::materialTable($type));

        return $model;
    }
}
