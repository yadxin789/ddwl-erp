<?php

namespace App\Services;

use App\Models\MasterData\Material;
use App\Support\MaterialTypeRegistry;
use Illuminate\Support\Facades\DB;

/**
 * 物料类型属性读写
 *
 * 每个类型一张属性表（material_electronics / _structural / _pcb / ...），
 * 统一从这里读写，业务代码不直接碰表名。
 */
class MaterialProfileService
{
    /** 确保属性行存在（1:1） */
    public function ensure(Material $material): void
    {
        $type = MaterialTypeRegistry::forMaterial($material);
        DB::table(MaterialTypeRegistry::materialTable($type))->insertOrIgnore([
            'material_id' => $material->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** 读取某物料的类型属性（不存在则返回空数组） */
    public function get(Material $material): array
    {
        $type = MaterialTypeRegistry::forMaterial($material);
        $row = DB::table(MaterialTypeRegistry::materialTable($type))
            ->where('material_id', $material->id)
            ->first();

        return $row ? (array) $row : [];
    }

    /**
     * 批量读取某类型的属性：material_id => attributes
     *
     * @param  array<int, int>  $materialIds
     * @return array<int, array>
     */
    public function mapFor(string $type, array $materialIds): array
    {
        if ($materialIds === []) {
            return [];
        }

        return DB::table(MaterialTypeRegistry::materialTable($type))
            ->whereIn('material_id', $materialIds)
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->material_id => (array) $row])
            ->all();
    }

    /**
     * 保存类型属性（只写该类型定义的字段，其余忽略）
     *
     * @param  array<string, mixed>  $data
     */
    public function save(Material $material, string $type, array $data): void
    {
        $allowed = MaterialTypeRegistry::materialFieldKeys($type);
        $payload = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $data)) {
                $payload[$key] = $data[$key] === '' ? null : $data[$key];
            }
        }

        $this->ensure($material);

        if ($payload !== []) {
            $payload['updated_at'] = now();
            DB::table(MaterialTypeRegistry::materialTable($type))
                ->where('material_id', $material->id)
                ->update($payload);
        }
    }

    /** 物料主数据 + 类型属性的合并数组（表单回填用） */
    public function combined(Material $material): array
    {
        return array_merge($material->toArray(), $this->get($material));
    }
}
