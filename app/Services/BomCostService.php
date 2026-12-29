<?php

namespace App\Services;

use App\Models\Bom\BomHeader;
use App\Models\MasterData\Material;
use App\Models\MasterData\MaterialStandardCost;
use App\Support\MaterialTypeRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * BOM 多阶展开与成本卷积：
 * - 子阶 BOM 按 product_material_id 找已审核版本，递归展开（带环检测与层数上限）；
 * - 物料单价优先取 active 标准成本，没有标准成本且自身有 BOM 时按子件成本卷积；
 * - 同时提供反查（Where-used），给出某物料被哪些 BOM 使用。
 */
class BomCostService
{
    public function __construct(protected BomStructureService $structure)
    {
    }

    /** 标准成本（active + 生效日期），没有返回 null */
    public function standardCost(int $materialId): ?float
    {
        $cost = MaterialStandardCost::query()
            ->where('material_id', $materialId)
            ->active()
            ->effectiveAt()
            ->orderByDesc('version')
            ->value('standard_cost');

        return $cost === null ? null : (float) $cost;
    }

    /** 已审核/生效的子阶 BOM */
    public function childBom(int $materialId): ?BomHeader
    {
        return BomHeader::query()
            ->where('product_material_id', $materialId)
            ->where('status', 'approved')
            ->orderByDesc('effective_date')
            ->orderByDesc('version')
            ->first()
            ?? BomHeader::query()
                ->where('product_material_id', $materialId)
                ->orderByDesc('version')
                ->first();
    }

    /**
     * 多阶展开（每 1 单位顶层产品的用量与金额）
     * @return array{rows: array<int, array<string, mixed>>, total: float, max_level: int, has_child_bom: bool}
     */
    public function rollup(BomHeader $bom): array
    {
        $rows = [];
        $visited = [$bom->product_material_id => true];

        $walk = function (BomHeader $header, float $parentQty, int $level, string $path) use (&$walk, &$rows, &$visited) {
            if ($level > 8) {
                return;
            }
            foreach ($this->structure->requirements($header->id) as $req) {
                $material = Material::find($req['material_id']);
                if (! $material) {
                    continue;
                }
                $qty = round($parentQty * (float) $req['qty_per'], 6);
                $unitCost = $this->standardCost($material->id);
                $child = $this->childBom($material->id);
                $hasChild = $child !== null && ! isset($visited[$material->id]);

                if ($unitCost === null && $hasChild) {
                    // 无标准成本：按子件卷积出单位成本
                    $unitCost = $this->rollupUnitCost($child, $level + 1);
                }

                $rows[] = [
                    'level' => $level,
                    'material_id' => $material->id,
                    'code' => $material->material_code,
                    'name' => $material->name,
                    'spec' => $material->spec,
                    'unit' => $req['unit'] ?: $material->unit,
                    'qty' => $qty,
                    'loss_rate' => $req['loss_rate'],
                    'unit_cost' => $unitCost,
                    'amount' => $unitCost === null ? null : round($qty * $unitCost, 2),
                    'cost_source' => $this->standardCost($material->id) !== null ? '标准成本' : ($hasChild ? '子件卷积' : '未维护'),
                    'has_bom' => $child !== null,
                    'path' => $path,
                ];

                if ($hasChild) {
                    $visited[$material->id] = true;
                    $walk($child, $qty, $level + 1, $path.' / '.$material->material_code);
                }
            }
        };

        $walk($bom, 1.0, 1, $bom->bom_code);

        $total = 0.0;
        foreach ($rows as $row) {
            $total += (float) ($row['amount'] ?? 0);
        }

        return [
            'rows' => $rows,
            'total' => round($total, 2),
            'max_level' => $rows ? max(array_column($rows, 'level')) : 0,
            'has_child_bom' => collect($rows)->contains(fn ($r) => $r['has_bom'] && $r['level'] > 1),
        ];
    }

    /** 某子阶 BOM 的单位成本（递归，带层数保护） */
    public function rollupUnitCost(BomHeader $bom, int $level = 1): float
    {
        if ($level > 8) {
            return 0.0;
        }
        $total = 0.0;
        foreach ($this->structure->requirements($bom->id) as $req) {
            $qty = (float) $req['qty_per'];
            $unit = $this->standardCost($req['material_id']);
            if ($unit === null) {
                $child = $this->childBom($req['material_id']);
                $unit = $child ? $this->rollupUnitCost($child, $level + 1) : 0.0;
            }
            $total += $qty * $unit;
        }

        return round($total, 4);
    }

    /** 顶层产品标准成本（优先标准成本，其次按 BOM 卷积） */
    public function productCost(BomHeader $bom): array
    {
        $standard = $this->standardCost($bom->product_material_id);
        $rolled = $this->rollupUnitCost($bom);

        return [
            'standard' => $standard,
            'rolled' => $rolled,
            'variance' => $standard === null ? null : round($standard - $rolled, 4),
        ];
    }

    /**
     * 反查：某物料被哪些 BOM 使用
     * @return Collection<int, array<string, mixed>>
     */
    public function whereUsed(int $materialId): Collection
    {
        $result = collect();

        foreach (MaterialTypeRegistry::order() as $type) {
            $table = MaterialTypeRegistry::bomTable($type);
            $rows = DB::table($table.' as i')
                ->join('bom_headers as h', 'h.id', '=', 'i.bom_header_id')
                ->leftJoin('materials as p', 'p.id', '=', 'h.product_material_id')
                ->where('i.material_id', $materialId)
                ->select([
                    'h.id as bom_id', 'h.bom_code', 'h.version', 'h.status',
                    'p.material_code as product_code', 'p.name as product_name',
                    'i.qty', 'i.unit', 'i.loss_rate',
                ])
                ->get();

            foreach ($rows as $row) {
                $result->push([
                    'type' => MaterialTypeRegistry::label($type),
                    'bom_id' => (int) $row->bom_id,
                    'bom_code' => $row->bom_code,
                    'version' => $row->version,
                    'status' => $row->status,
                    'product' => trim(($row->product_code ?? '').' '.($row->product_name ?? '')),
                    'qty' => (float) $row->qty,
                    'unit' => $row->unit,
                    'loss_rate' => (float) $row->loss_rate,
                    'designator' => null,
                ]);
            }
        }

        return $result->sortBy('bom_code')->values();
    }

    /** 已维护的替代料（按主料分组） */
    public function alternates(BomHeader $bom): Collection
    {
        return DB::table('bom_alternates as a')
            ->leftJoin('materials as m', 'm.id', '=', 'a.material_id')
            ->leftJoin('materials as alt', 'alt.id', '=', 'a.alternate_material_id')
            ->where('a.bom_header_id', $bom->id)
            ->orderBy('a.material_id')->orderBy('a.priority')
            ->select([
                'a.id', 'a.material_id', 'a.alternate_material_id', 'a.priority', 'a.remark',
                'm.material_code as material_code', 'm.name as material_name',
                'alt.material_code as alt_code', 'alt.name as alt_name',
            ])
            ->get();
    }
}
