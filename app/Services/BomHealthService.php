<?php

namespace App\Services;

use App\Models\Bom\BomHeader;
use App\Models\MasterData\Material;

/**
 * BOM 健康检查：重复行、零用量、缺标准成本、循环引用、物料失效。
 */
class BomHealthService
{
    public const CODES = [
        'duplicate' => '重复行',
        'zero_qty' => '零用量',
        'missing_cost' => '缺标准成本',
        'cycle' => '循环引用',
        'material_invalid' => '物料失效',
    ];

    public function __construct(
        protected BomStructureService $structure,
        protected BomCostService $cost
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function issues(BomHeader $bom): array
    {
        $rows = $this->structure->lines($bom->id);
        $materials = Material::withoutGlobalScopes()
            ->whereIn('id', array_values(array_unique(array_map(fn ($r) => (int) $r['material_id'], $rows))))
            ->get(['id', 'material_code', 'name', 'status', 'cost_price'])
            ->keyBy('id');

        $issues = [];
        $seen = [];

        foreach ($rows as $row) {
            $materialId = (int) $row['material_id'];
            $key = $row['type'].'#'.$materialId;
            $material = $materials->get($materialId);
            $code = $material->material_code ?? ('#'.$materialId);

            if (isset($seen[$key])) {
                $issues[] = $this->issue('error', 'duplicate', "物料 {$code} 在「".$row['type']."」中重复出现（第 {$row['id']} 行）", $row, $code);
            }
            $seen[$key] = true;

            if ((float) $row['qty'] <= 0) {
                $issues[] = $this->issue('error', 'zero_qty', "物料 {$code} 用量为 ".(float) $row['qty'], $row, $code);
            }

            if (! $material) {
                $issues[] = $this->issue('error', 'material_invalid', "明细引用的物料 #{$materialId} 已不存在", $row, '#'.$materialId);

                continue;
            }

            if ((int) $material->status !== 1) {
                $issues[] = $this->issue('warning', 'material_invalid', "物料 {$code} 已停用", $row, $code);
            }

            $standard = $this->cost->standardCost($materialId);
            if ($standard === null && (float) $material->cost_price <= 0) {
                $issues[] = $this->issue('warning', 'missing_cost', "物料 {$code} 未维护标准成本，成本卷积将按 0 计算", $row, $code);
            }
        }

        foreach ($this->cycles($bom) as $path) {
            $issues[] = [
                'level' => 'error',
                'code' => 'cycle',
                'code_label' => self::CODES['cycle'],
                'message' => '循环引用：'.$path,
                'type' => null,
                'line_id' => null,
                'material_code' => null,
            ];
        }

        return $issues;
    }

    /** @return array<string, int> */
    public function summary(array $issues): array
    {
        $summary = ['total' => count($issues), 'error' => 0, 'warning' => 0];
        foreach (self::CODES as $code => $label) {
            $summary[$code] = 0;
        }
        foreach ($issues as $issue) {
            $summary[$issue['level']] = ($summary[$issue['level']] ?? 0) + 1;
            $summary[$issue['code']] = ($summary[$issue['code']] ?? 0) + 1;
        }

        return $summary;
    }

    /**
     * 找到从该 BOM 触发的循环路径（A → B → A）。
     *
     * @return array<int, string>
     */
    public function cycles(BomHeader $bom, int $maxDepth = 8): array
    {
        $paths = [];
        $this->walk($bom, [$bom->id], [], $paths, $maxDepth);

        return $paths;
    }

    private function walk(BomHeader $bom, array $stack, array $labels, array &$paths, int $maxDepth): void
    {
        if (count($stack) > $maxDepth) {
            return;
        }

        foreach ($this->structure->lines($bom->id) as $row) {
            $child = $this->cost->childBom((int) $row['material_id']);
            if (! $child) {
                continue;
            }

            $label = (string) ($child->bom_code ?? ('BOM#'.$child->id));
            if (in_array($child->id, $stack, true)) {
                $path = implode(' → ', array_merge($labels, [$bom->bom_code, $label]));
                if (! in_array($path, $paths, true)) {
                    $paths[] = $path;
                }

                continue;
            }

            $this->walk($child, array_merge($stack, [$child->id]), array_merge($labels, [$bom->bom_code]), $paths, $maxDepth);
        }
    }

    private function issue(string $level, string $code, string $message, array $row, ?string $materialCode): array
    {
        return [
            'level' => $level,
            'code' => $code,
            'code_label' => self::CODES[$code] ?? $code,
            'message' => $message,
            'type' => $row['type'] ?? null,
            'line_id' => $row['id'] ?? null,
            'material_code' => $materialCode,
        ];
    }
}
