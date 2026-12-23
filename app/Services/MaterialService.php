<?php

namespace App\Services;

use App\Models\MasterData\Material;
use App\Support\MaterialCodeGenerator;
use App\Support\MaterialTypeRegistry;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 物料建档 / 改档 / 审核
 *
 * 规则：
 *  - 料号编码仍由 MaterialCodeGenerator 统一发放，永不修改；
 *  - 物料类型决定挂在哪张属性表上，类型与物料大类必须匹配；
 *  - 来自 BOM 自动建档的物料默认 approval_status=pending（待审核），
 *    审核通过后才进入正常可用状态。
 */
class MaterialService
{
    public function __construct(
        protected MaterialProfileService $profiles,
        protected StockAvailabilityService $stock,
        protected NotificationService $notifier
    ) {
    }

    /**
     * 建档
     *
     * @param  array<string, mixed>  $data   含 category_code / name / spec / unit / material_type / attributes
     * @param  bool  $pending  是否进入待审核
     */
    public function create(array $data, bool $pending = false): Material
    {
        $type = $data['material_type'] ?? MaterialTypeRegistry::forCategory($data['category_code'] ?? null);
        if (! MaterialTypeRegistry::has($type)) {
            throw new \InvalidArgumentException("未知物料类型：{$type}");
        }

        $categoryCode = $data['category_code'] ?? (MaterialTypeRegistry::categoriesFor($type)[0] ?? 'EL');

        return DB::transaction(function () use ($data, $type, $categoryCode, $pending) {
            $material = Material::create([
                'material_code' => $data['material_code'] ?? MaterialCodeGenerator::generate($categoryCode, $data['subcategory_code'] ?? null),
                'category_code' => $categoryCode,
                'subcategory_code' => $data['subcategory_code'] ?? null,
                'material_type' => $type,
                'name' => $data['name'] ?? '待确认物料',
                'spec' => $data['spec'] ?? '',
                'package' => $data['package'] ?? null,
                'unit' => $data['unit'] ?? 'PCS',
                'rohs_status' => $data['rohs_status'] ?? 1,
                'cost_price' => $data['cost_price'] ?? null,
                'status' => 1,
                'approval_status' => $pending ? 'pending' : 'approved',
                'remark' => $data['remark'] ?? null,
            ]);

            $this->profiles->ensure($material);
            if (! empty($data['attributes']) && is_array($data['attributes'])) {
                $this->profiles->save($material, $type, $data['attributes']);
            }

            if (! $pending) {
                $this->stock->ensureStockCard($material);
            }

            return $material->refresh();
        });
    }

    /**
     * 修改（类型不允许变更，避免历史数据错位）
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Material $material, array $data): Material
    {
        return DB::transaction(function () use ($material, $data) {
            $material->update([
                'name' => $data['name'] ?? $material->name,
                'spec' => $data['spec'] ?? $material->spec,
                'package' => $data['package'] ?? $material->package,
                'unit' => $data['unit'] ?? $material->unit,
                'rohs_status' => $data['rohs_status'] ?? $material->rohs_status,
                'cost_price' => $data['cost_price'] ?? $material->cost_price,
                'subcategory_code' => $data['subcategory_code'] ?? $material->subcategory_code,
                'remark' => $data['remark'] ?? $material->remark,
            ]);

            $type = MaterialTypeRegistry::forMaterial($material);
            if (! empty($data['attributes']) && is_array($data['attributes'])) {
                $this->profiles->save($material->refresh(), $type, $data['attributes']);
            }

            return $material->refresh();
        });
    }

    /** 审核通过：启用 + 补库存卡 + 通知建档人 */
    public function approve(Material $material, ?int $userId = null): Material
    {
        return DB::transaction(function () use ($material, $userId) {
            $material->update([
                'status' => 1,
                'approval_status' => 'approved',
                'approved_by' => $userId ?? Auth::id(),
                'approved_at' => now(),
            ]);

            $this->profiles->ensure($material);
            $this->stock->ensureStockCard($material);

            return $material->refresh();
        });
    }

    /** 驳回：停用（保留料号，历史可查） */
    public function reject(Material $material, ?int $userId = null, ?string $reason = null): Material
    {
        $material->update([
            'status' => 0,
            'approval_status' => 'rejected',
            'approved_by' => $userId ?? Auth::id(),
            'approved_at' => now(),
            'remark' => trim(($material->remark ? $material->remark.' / ' : '').'驳回：'.($reason ?: '未填写原因')),
        ]);

        return $material->refresh();
    }
}
