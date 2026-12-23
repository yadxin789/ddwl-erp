<?php

namespace App\Services;

use App\Models\Bom\BomHeader;
use App\Models\Bom\BomStockCheck;
use App\Models\Bom\BomStockCheckLine;
use App\Models\MasterData\Material;
use App\Support\MaterialTypeRegistry;
use App\Support\NotificationRecipients;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * BOM 齐套检查
 *
 * 触发点：
 *  - BOM 审核通过（requirement 4）
 *  - BOM 详情页"重新检查"
 *
 * 动作：
 *  1. 按 BOM 分表汇总每种物料的单台用量；
 *  2. 查全公司可用库存；
 *  3. 仓库没有库存卡的材料 → 自动补建库存卡并记录，通知仓库主管审核；
 *  4. 物料处于待审核状态 → 通知有 material.approve 权限的岗位审批；
 *  5. 结果写 bom_stock_checks / bom_stock_check_lines，并回写 BOM 齐套状态。
 */
class BomReadinessService
{
    public function __construct(
        protected BomStructureService $structure,
        protected StockAvailabilityService $stock,
        protected NotificationService $notifier
    ) {
    }

    public function check(BomHeader $bom, string $trigger = 'manual', ?int $userId = null): BomStockCheck
    {
        $bom->loadMissing('product');

        $requirements = $this->structure->requirements($bom->id);
        $materialIds = array_keys($requirements);

        $materials = Material::withoutGlobalScopes()
            ->whereIn('id', $materialIds)
            ->get()
            ->keyBy('id');

        $available = $this->stock->availableByMaterial($materialIds);

        $createdStocks = [];
        $pendingMaterials = [];
        $shortages = [];
        $okCount = 0;

        return DB::transaction(function () use ($bom, $trigger, $userId, $requirements, $materials, $available, &$createdStocks, &$pendingMaterials, &$shortages, &$okCount) {
            $check = BomStockCheck::create([
                'check_no' => $this->nextCheckNo(),
                'bom_header_id' => $bom->id,
                'trigger' => $trigger,
                'status' => 'ok',
                'checked_by' => $userId ?? Auth::id(),
                'checked_at' => now(),
            ]);

            foreach ($requirements as $materialId => $requirement) {
                /** @var Material|null $material */
                $material = $materials->get($materialId);
                if (! $material) {
                    continue;
                }

                $type = MaterialTypeRegistry::forMaterial($material);
                $required = round((float) $requirement['qty_per'], 4);
                $onHand = round((float) ($available[$materialId] ?? 0), 4);

                // 仓库没有这张料 → 自动补建库存卡（数量 0），等仓库确认收货
                $stockCreated = $this->stock->ensureStockCard($material);
                if ($stockCreated) {
                    $createdStocks[] = $material;
                }

                $hasCard = ! $stockCreated && $this->stock->hasStockCard((int) $material->id);

                $status = match (true) {
                    ! $hasCard && $onHand <= 0 => 'no_stock',
                    $onHand + 0.0001 < $required => 'short',
                    default => 'ok',
                };

                $shortageQty = max(0.0, round($required - $onHand, 4));

                if ($status === 'ok') {
                    $okCount++;
                } else {
                    $shortages[] = [
                        'material_id' => (int) $material->id,
                        'material_code' => $material->material_code,
                        'name' => $material->name,
                        'type' => $type,
                        'required_qty' => $required,
                        'available_qty' => $onHand,
                        'shortage_qty' => $shortageQty,
                        'status' => $status,
                    ];
                }

                if (($material->approval_status ?? 'approved') === 'pending') {
                    $pendingMaterials[$material->id] = $material;
                }

                BomStockCheckLine::create([
                    'check_id' => $check->id,
                    'material_id' => $material->id,
                    'material_type' => $type,
                    'required_qty' => $required,
                    'available_qty' => $onHand,
                    'shortage_qty' => $shortageQty,
                    'stock_status' => $status,
                    'stock_created' => $stockCreated,
                    'remark' => $status === 'no_stock' ? '仓库无库存卡，已自动建档待审核' : null,
                ]);
            }

            $shortageCount = count($shortages);
            $check->update([
                'status' => $shortageCount > 0 ? 'shortage' : 'ok',
                'total_items' => count($requirements),
                'ok_items' => $okCount,
                'shortage_items' => $shortageCount,
                'missing_stock_items' => count($createdStocks),
                'summary_json' => [
                    'shortages' => $shortages,
                    'created_stocks' => array_map(fn (Material $m) => [
                        'material_id' => $m->id,
                        'material_code' => $m->material_code,
                        'name' => $m->name,
                    ], $createdStocks),
                    'pending_materials' => array_map(fn (Material $m) => [
                        'material_id' => $m->id,
                        'material_code' => $m->material_code,
                        'name' => $m->name,
                    ], array_values($pendingMaterials)),
                ],
            ]);

            $bom->update([
                'readiness' => $shortageCount > 0 ? 'shortage' : 'ok',
                'last_checked_at' => now(),
            ]);

            $this->notify($bom, $check, $shortages, $createdStocks, $pendingMaterials);

            return $check->refresh();
        });
    }

    protected function notify(BomHeader $bom, BomStockCheck $check, array $shortages, array $createdStocks, array $pendingMaterials): void
    {
        $warehouseUsers = array_unique(array_merge(
            NotificationRecipients::byPermission('warehouse.edit'),
            NotificationRecipients::byPermission('inventory.adjust.approve')
        ));

        if ($shortages !== []) {
            $lines = array_map(
                fn ($row) => "{$row['material_code']} {$row['name']}：需 {$row['required_qty']}，可用 {$row['available_qty']}，缺 {$row['shortage_qty']}",
                array_slice($shortages, 0, 20)
            );
            foreach ($warehouseUsers as $uid) {
                $this->notifier->send(
                    $uid,
                    'bom_readiness',
                    "BOM {$bom->bom_code} 齐套不足（" . count($shortages) . ' 项）',
                    implode("\n", $lines),
                    'bom',
                    $bom->id
                );
            }
        }

        if ($createdStocks !== []) {
            $codes = implode('、', array_map(fn (Material $m) => $m->material_code, array_slice($createdStocks, 0, 20)));
            $message = "BOM {$bom->bom_code} 使用了仓库未建档物料，系统已在仓库自动建立库存卡（数量 0），请审核确认：{$codes}";

            foreach ($warehouseUsers as $uid) {
                $this->notifier->send($uid, 'material_stock_created', '仓库新增物料待确认', $message, 'bom', $bom->id);
                $this->notifier->addTodo($uid, 'material_stock_created', "确认新物料建档：{$bom->bom_code}", null, 'bom', $bom->id);
            }
        }

        if ($pendingMaterials !== []) {
            $approvers = NotificationRecipients::byPermission('material.approve');
            $codes = implode('、', array_map(fn (Material $m) => $m->material_code, array_slice($pendingMaterials, 0, 20)));
            foreach ($approvers as $uid) {
                $this->notifier->send(
                    $uid,
                    'material_approval',
                    '新物料待审核（' . count($pendingMaterials) . ' 个）',
                    "BOM {$bom->bom_code} 审核时发现待审核物料：{$codes}",
                    'bom',
                    $bom->id
                );
                $this->notifier->addTodo($uid, 'material_approval', '审核新物料：' . $codes, null, 'bom', $bom->id);
            }
        }

        Log::info('BOM 齐套检查完成', [
            'bom_id' => $bom->id,
            'check_id' => $check->id,
            'shortage_items' => count($shortages),
            'created_stocks' => count($createdStocks),
            'pending_materials' => count($pendingMaterials),
        ]);
    }

    protected function nextCheckNo(): string
    {
        $prefix = 'BSC' . now()->format('Ymd');
        $seq = DB::table('bom_stock_checks')->where('check_no', 'like', $prefix . '%')->count() + 1;

        return $prefix . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
