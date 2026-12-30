<?php

namespace App\Services;

use App\Models\Bom\BomHeader;
use App\Models\Bom\BomSnapshot;
use App\Models\MasterData\Material;

/**
 * BOM 快照与版本对比。
 *
 * 快照 = 当前明细（6 类分表）+ 单位成本 + 金额，落到 bom_snapshots.payload；
 * 对比 = 两次快照（或快照 vs 当前 BOM）按 type#material_id 比对，
 *        输出新增行 / 删除行 / 用量或单价变化行。
 */
class BomSnapshotService
{
    public function __construct(
        protected BomStructureService $structure,
        protected BomCostService $cost
    ) {
    }

    /** 生成快照 */
    public function capture(BomHeader $bom, ?string $label = null, ?string $note = null, ?int $userId = null): BomSnapshot
    {
        $payload = $this->payload($bom);
        $total = 0.0;
        foreach ($payload as $row) {
            $total += $row['amount'];
        }

        return BomSnapshot::create([
            'bom_header_id' => $bom->id,
            'version' => (string) $bom->version,
            'label' => $label ?: ('快照 '.now()->format('Y-m-d H:i')),
            'item_count' => count($payload),
            'total_cost' => round($total, 4),
            'payload' => $payload,
            'note' => $note,
            'created_by' => $userId ?? auth()->id(),
        ]);
    }

    /**
     * 当前 BOM 的明细快照（不落库）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function payload(BomHeader $bom): array
    {
        $rows = $this->structure->lines($bom->id);
        $materialIds = array_values(array_unique(array_map(fn ($r) => (int) $r['material_id'], $rows)));
        $materials = Material::withoutGlobalScopes()
            ->whereIn('id', $materialIds)
            ->get(['id', 'material_code', 'name', 'spec', 'unit', 'cost_price'])
            ->keyBy('id');

        $payload = [];
        foreach ($rows as $row) {
            $material = $materials->get((int) $row['material_id']);
            $unitCost = $this->cost->standardCost((int) $row['material_id'])
                ?? (float) ($material->cost_price ?? 0);
            $qty = (float) $row['qty'];
            $loss = (float) ($row['loss_rate'] ?? 0);

            $payload[] = [
                'line_id' => (int) $row['id'],
                'type' => (string) $row['type'],
                'material_id' => (int) $row['material_id'],
                'material_code' => $material->material_code ?? ('#'.$row['material_id']),
                'material_name' => $material->name ?? '(物料不存在)',
                'spec' => $material->spec ?? null,
                'qty' => $qty,
                'unit' => $row['unit'] ?? ($material->unit ?? ''),
                'loss_rate' => $loss,
                'unit_cost' => round($unitCost, 4),
                'amount' => round($unitCost * $qty * (1 + $loss / 100), 4),
            ];
        }

        return $payload;
    }

    /**
     * 对比两份快照（$to 为空则对比当前 BOM）。
     *
     * @return array{added: array, removed: array, changed: array, summary: array<string, mixed>}
     */
    public function compare(BomSnapshot $from, ?BomSnapshot $to = null, ?BomHeader $bom = null): array
    {
        $fromMap = $from->itemMap();
        $toPayload = $to ? $to->payload : $this->payload($bom ?? $from->bom);

        $toMap = [];
        foreach ((array) $toPayload as $row) {
            $toMap[$row['type'].'#'.$row['material_id']] = $row;
        }

        $added = [];
        $changed = [];
        foreach ($toMap as $key => $row) {
            if (! isset($fromMap[$key])) {
                $added[] = $row;

                continue;
            }

            $old = $fromMap[$key];
            $qtyDiff = round($row['qty'] - $old['qty'], 4);
            $priceDiff = round($row['unit_cost'] - $old['unit_cost'], 4);
            if ($qtyDiff != 0.0 || $priceDiff != 0.0 || (string) $row['unit'] !== (string) $old['unit']) {
                $changed[] = [
                    'row' => $row,
                    'old' => $old,
                    'qty_diff' => $qtyDiff,
                    'price_diff' => $priceDiff,
                    'amount_diff' => round($row['amount'] - $old['amount'], 4),
                ];
            }
        }

        $removed = [];
        foreach ($fromMap as $key => $row) {
            if (! isset($toMap[$key])) {
                $removed[] = $row;
            }
        }

        $newTotal = 0.0;
        foreach ($toMap as $row) {
            $newTotal += $row['amount'];
        }

        return [
            'added' => $added,
            'removed' => $removed,
            'changed' => $changed,
            'summary' => [
                'from_total' => (float) $from->total_cost,
                'to_total' => round($newTotal, 4),
                'delta' => round($newTotal - (float) $from->total_cost, 4),
                'added' => count($added),
                'removed' => count($removed),
                'changed' => count($changed),
            ],
        ];
    }
}
