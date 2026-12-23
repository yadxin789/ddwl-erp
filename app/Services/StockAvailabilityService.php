<?php

namespace App\Services;

use App\Models\Inventory\InventoryStock;
use App\Models\Inventory\Warehouse;
use App\Models\MasterData\Material;

/**
 * 库存可用量查询 + 库存卡补建
 *
 * 所有查询都绕过数据范围（withoutGlobalScopes），因为齐套检查、缺料计算
 * 是"全公司库存视角"，不能只看当前用户所属部门的仓库。
 */
class StockAvailabilityService
{
    /**
     * 可用量：available 状态库存的 (qty - reserved_qty)
     *
     * @param  array<int, int>|null  $materialIds  null = 全部
     * @return array<int, float>
     */
    public function availableByMaterial(?array $materialIds = null): array
    {
        $query = InventoryStock::withoutGlobalScopes()
            ->where('status', 'available')
            ->selectRaw('material_id, SUM(qty - reserved_qty) as available_qty')
            ->groupBy('material_id');

        if ($materialIds !== null) {
            if ($materialIds === []) {
                return [];
            }
            $query->whereIn('material_id', $materialIds);
        }

        return $query->pluck('available_qty', 'material_id')
            ->map(fn ($qty) => max(0.0, round((float) $qty, 4)))
            ->all();
    }

    public function availableFor(int $materialId): float
    {
        return $this->availableByMaterial([$materialId])[$materialId] ?? 0.0;
    }

    /** 是否已有库存卡（任意批次/仓/状态） */
    public function hasStockCard(int $materialId): bool
    {
        return InventoryStock::withoutGlobalScopes()->where('material_id', $materialId)->exists();
    }

    /**
     * 仓库自动补建库存卡（数量 0），供收货/齐套检查使用
     *
     * @return bool 是否新建
     */
    public function ensureStockCard(Material $material, ?int $warehouseId = null): bool
    {
        if ($this->hasStockCard($material->id)) {
            return false;
        }

        $warehouse = $warehouseId
            ? Warehouse::find($warehouseId)
            : Warehouse::where('status', 1)->orderBy('id')->first();

        if (! $warehouse) {
            return false;
        }

        InventoryStock::create([
            'material_id' => $material->id,
            'lot_no' => '',
            'warehouse_id' => $warehouse->id,
            'location_id' => 0,
            'status' => 'available',
            'qty' => 0,
            'reserved_qty' => 0,
            'receive_date' => null,
            'supplier_batch' => null,
        ]);

        return true;
    }
}
