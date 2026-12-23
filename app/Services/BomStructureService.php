<?php

namespace App\Services;

use App\Models\Bom\BomHeader;
use App\Models\Bom\BomItem;
use App\Models\MasterData\Material;
use App\Support\MaterialTypeRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BOM 结构服务：按物料类型分表读写
 *
 * 读写规则：
 *  - 唯一写入口。新增/删除/导入/ECR 复制都必须走这里；
 *  - 每次写入后同步 bom_lines（兼容投影），保证 MRP、标准成本、
 *    ECR 影响分析等历史查询仍能取到数据；
 *  - 读取按类型聚合，供 BOM 详情多标签页、仓库台账共用。
 */
class BomStructureService
{
    /** 所有类型的明细行（含类型标记） */
    public function lines(int $bomHeaderId): array
    {
        $this->ensureSplitRows($bomHeaderId);

        return $this->rawLines($bomHeaderId);
    }

    /**
     * 读取分表原始行（不做 legacy 回填，避免 syncLegacy 递归）
     *
     * @return array<int, array>
     */
    private function rawLines(int $bomHeaderId): array
    {
        $lines = [];
        foreach (MaterialTypeRegistry::order() as $type) {
            $rows = DB::table(MaterialTypeRegistry::bomTable($type))
                ->where('bom_header_id', $bomHeaderId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            foreach ($rows as $row) {
                $line = (array) $row;
                $line['type'] = $type;
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * 分表为空但 bom_lines 有数据 → 视为"旧路径创建的 BOM"，按物料类型回填分表
     *
     * 覆盖 UI 旧入口、外部脚本、历史测试等直接写 bom_lines 的场景，
     * 保证研发 / 仓储 / 生产读到的是同一份结构。
     */
    public function ensureSplitRows(int|BomHeader $bom): void
    {
        $bom = is_int($bom) ? BomHeader::find($bom) : $bom;
        if (! $bom || ! Schema::hasTable('bom_lines')) {
            return;
        }

        if ($this->splitCount($bom->id) > 0) {
            return;
        }

        $legacy = DB::table('bom_lines')->where('bom_header_id', $bom->id)->orderBy('sort_order')->get();
        if ($legacy->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($bom, $legacy) {
            $sort = 0;
            foreach ($legacy as $line) {
                $material = Material::withoutGlobalScopes()->find($line->material_id);
                if (! $material) {
                    continue;
                }

                $type = MaterialTypeRegistry::forMaterial($material);
                $payload = [
                    'bom_header_id' => $bom->id,
                    'bom_code' => $bom->bom_code,
                    'product_code' => $bom->product->material_code ?? '',
                    'material_id' => $material->id,
                    'qty' => (float) $line->qty_per,
                    'unit' => $line->unit ?: 'PCS',
                    'loss_rate' => (float) ($line->loss_rate ?? 0),
                    'sort_order' => $sort++,
                    'remark' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                if (! empty($line->ref_des) && in_array('designator', MaterialTypeRegistry::lineFieldKeys($type), true)) {
                    $payload['designator'] = $line->ref_des;
                }

                DB::table(MaterialTypeRegistry::bomTable($type))->insert($payload);
            }
        });
    }

    /** 分表行数合计（不含回填逻辑） */
    private function splitCount(int $bomHeaderId): int
    {
        $total = 0;
        foreach (MaterialTypeRegistry::order() as $type) {
            $total += DB::table(MaterialTypeRegistry::bomTable($type))->where('bom_header_id', $bomHeaderId)->count();
        }

        return $total;
    }

    /**
     * 单位用量（单台机）按物料汇总，含损耗
     *
     * @return array<int, array{material_id:int, qty_per:float, loss_rate:float, unit:string, type:string}>
     */
    public function requirements(int $bomHeaderId): array
    {
        $result = [];
        foreach ($this->lines($bomHeaderId) as $line) {
            $id = (int) $line['material_id'];
            $effective = (float) $line['qty'] * (1 + (float) $line['loss_rate'] / 100);

            if (! isset($result[$id])) {
                $result[$id] = [
                    'material_id' => $id,
                    'qty_per' => 0.0,
                    'loss_rate' => (float) $line['loss_rate'],
                    'unit' => $line['unit'] ?: 'PCS',
                    'type' => $line['type'],
                ];
            }

            $result[$id]['qty_per'] += $effective;
            $result[$id]['loss_rate'] = max($result[$id]['loss_rate'], (float) $line['loss_rate']);
        }

        foreach ($result as &$row) {
            $row['qty_per'] = round($row['qty_per'], 6);
        }

        return $result;
    }

    /** 各类型行数 + 合计 */
    public function counts(int $bomHeaderId): array
    {
        $this->ensureSplitRows($bomHeaderId);

        $counts = [];
        $total = 0;
        foreach (MaterialTypeRegistry::order() as $type) {
            $count = DB::table(MaterialTypeRegistry::bomTable($type))
                ->where('bom_header_id', $bomHeaderId)
                ->count();
            $counts[$type] = $count;
            $total += $count;
        }

        return ['types' => $counts, 'total' => $total];
    }

    /**
     * BOM 详情页数据：每类型一组行（已联物料主数据与类型属性）
     *
     * @return array<string, array{label:string, rows:array<int, array>, count:int, columns:array}>
     */
    public function grouped(BomHeader $bom): array
    {
        $this->ensureSplitRows($bom);

        $groups = [];

        foreach (MaterialTypeRegistry::ordered() as $type => $definition) {
            $attributeFields = MaterialTypeRegistry::materialFieldKeys($type);

            $query = DB::table(MaterialTypeRegistry::bomTable($type).' as i')
                ->join('materials as m', 'm.id', '=', 'i.material_id')
                ->leftJoin(MaterialTypeRegistry::materialTable($type).' as a', 'a.material_id', '=', 'm.id')
                ->where('i.bom_header_id', $bom->id)
                ->orderBy('i.sort_order')
                ->orderBy('i.id')
                ->select(array_merge([
                    'i.*',
                    'm.material_code',
                    'm.name as material_name',
                    'm.spec as material_spec',
                    'm.unit as material_unit',
                    'm.category_code',
                    'm.approval_status',
                    'm.status as material_status',
                ], array_map(fn ($key) => "a.{$key} as attr_{$key}", $attributeFields)));

            $rows = $query->get()->map(function ($row) use ($type) {
                $data = (array) $row;
                $data['type'] = $type;

                return $data;
            })->all();

            $groups[$type] = [
                'label' => $definition['label'],
                'short' => $definition['short'] ?? $definition['label'],
                'icon' => $definition['icon'] ?? 'fa-box',
                'rows' => $rows,
                'count' => count($rows),
                'columns' => MaterialTypeRegistry::columns($type),
            ];
        }

        return $groups;
    }

    /** 新增一条明细（类型必须与物料类型一致） */
    public function addItem(BomHeader $bom, string $type, array $data): BomItem
    {
        $material = Material::findOrFail((int) $data['material_id']);
        $materialType = MaterialTypeRegistry::forMaterial($material);
        if ($materialType !== $type) {
            throw new \DomainException(sprintf(
                '物料 %s 属于「%s」，不能加到「%s」明细表',
                $material->material_code,
                MaterialTypeRegistry::label($materialType),
                MaterialTypeRegistry::label($type)
            ));
        }

        $model = BomItem::for($type);
        $maxSort = (int) DB::table($model->getTable())->where('bom_header_id', $bom->id)->max('sort_order');

        $payload = [
            'bom_header_id' => $bom->id,
            'bom_code' => $bom->bom_code,
            'product_code' => $bom->product->material_code ?? '',
            'material_id' => $material->id,
            'qty' => (float) ($data['qty'] ?? 1),
            'unit' => $data['unit'] ?? ($material->unit ?: 'PCS'),
            'loss_rate' => (float) ($data['loss_rate'] ?? 0),
            'sort_order' => $maxSort + 10,
            'remark' => $data['remark'] ?? null,
        ];

        foreach (MaterialTypeRegistry::lineFieldKeys($type) as $key) {
            if (array_key_exists($key, $data)) {
                $payload[$key] = $data[$key] === '' ? null : $data[$key];
            }
        }

        $item = $model->create($payload);

        $this->syncLegacy($bom);

        return $item;
    }

    public function removeItem(BomHeader $bom, string $type, int $itemId): void
    {
        DB::table(MaterialTypeRegistry::bomTable($type))
            ->where('bom_header_id', $bom->id)
            ->where('id', $itemId)
            ->delete();

        $this->syncLegacy($bom);
    }

    /**
     * 用一组行整体替换 BOM（导入确认时使用）
     *
     * @param  array<string, array<int, array>>  $rowsByType
     */
    public function replaceAll(BomHeader $bom, array $rowsByType): void
    {
        DB::transaction(function () use ($bom, $rowsByType) {
            foreach (MaterialTypeRegistry::order() as $type) {
                DB::table(MaterialTypeRegistry::bomTable($type))->where('bom_header_id', $bom->id)->delete();
            }

            $sort = 0;
            foreach ($rowsByType as $type => $rows) {
                if (! MaterialTypeRegistry::has($type)) {
                    continue;
                }
                foreach ($rows as $row) {
                    $payload = [
                        'bom_header_id' => $bom->id,
                        'bom_code' => $bom->bom_code,
                        'product_code' => $bom->product->material_code ?? '',
                        'material_id' => (int) $row['material_id'],
                        'qty' => (float) ($row['qty'] ?? 1),
                        'unit' => $row['unit'] ?? 'PCS',
                        'loss_rate' => (float) ($row['loss_rate'] ?? 0),
                        'sort_order' => $sort++,
                        'remark' => $row['remark'] ?? null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    foreach (MaterialTypeRegistry::lineFieldKeys($type) as $key) {
                        if (array_key_exists($key, $row)) {
                            $payload[$key] = $row[$key];
                        }
                    }
                    DB::table(MaterialTypeRegistry::bomTable($type))->insert($payload);
                }
            }

            $this->syncLegacy($bom->refresh());
        });
    }

    /** 复制一份 BOM（ECR 升版用） */
    public function copy(BomHeader $from, BomHeader $to, array $replaceMap = [], ?string $remark = null): void
    {
        $this->ensureSplitRows($from);

        foreach (MaterialTypeRegistry::order() as $type) {
            $rows = DB::table(MaterialTypeRegistry::bomTable($type))
                ->where('bom_header_id', $from->id)
                ->orderBy('sort_order')
                ->get();

            foreach ($rows as $row) {
                $data = (array) $row;
                unset($data['id'], $data['created_at'], $data['updated_at']);

                $data['bom_header_id'] = $to->id;
                $data['bom_code'] = $to->bom_code;
                $data['product_code'] = $to->product->material_code ?? '';
                $data['material_id'] = $replaceMap[(int) $row->material_id] ?? $row->material_id;
                if ($remark) {
                    $data['remark'] = $remark;
                }
                $data['created_at'] = now();
                $data['updated_at'] = now();

                DB::table(MaterialTypeRegistry::bomTable($type))->insert($data);
            }
        }

        $this->syncLegacy($to->refresh());
    }

    /**
     * 兼容投影：把分表数据同步回 bom_lines
     *
     * MRP、标准成本量差、ECR 影响分析仍读 bom_lines；分表是唯一事实来源，
     * 这里单向写入，避免两套数据各写各的。
     */
    public function syncLegacy(BomHeader $bom): void
    {
        if (! Schema::hasTable('bom_lines')) {
            return;
        }

        $rows = [];
        $sort = 0;
        foreach ($this->rawLines($bom->id) as $line) {
            $rows[] = [
                'bom_header_id' => $bom->id,
                'parent_material_id' => $bom->product_material_id,
                'material_id' => $line['material_id'],
                'qty_per' => $line['qty'],
                'unit' => $line['unit'],
                'ref_des' => $line['designator'] ?? null,
                'loss_rate' => $line['loss_rate'],
                'is_alternative' => 0,
                'sort_order' => $sort++,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('bom_lines')->where('bom_header_id', $bom->id)->delete();
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('bom_lines')->insert($chunk);
        }
    }
}
