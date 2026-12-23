<?php

namespace App\Services;

use App\Models\Bom\BomHeader;
use App\Models\MasterData\Material;
use App\Models\Production\MaterialShortage;
use App\Models\Production\MaterialShortageLine;
use App\Models\Production\ProductionOrder;
use App\Support\MaterialTypeRegistry;
use App\Support\NotificationRecipients;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 生产缺料检查
 *
 * 生产计划/工单下达时按 BOM（分表）展开需求，与全公司可用库存比对，
 * 缺料自动生成缺料清单并通知采购、仓库、生产三个岗位。
 */
class ShortageService
{
    public function __construct(
        protected BomStructureService $structure,
        protected StockAvailabilityService $stock,
        protected NotificationService $notifier
    ) {
    }

    /**
     * 检查某张生产工单的物料齐套情况
     *
     * @return MaterialShortage|null 无缺料时返回 null（历史未结清单自动关闭）
     */
    public function checkForOrder(ProductionOrder $order, ?int $userId = null): ?MaterialShortage
    {
        if (! $order->bom_id) {
            throw new \DomainException('生产计划未指定 BOM，无法进行缺料检查');
        }

        $bom = BomHeader::with('product')->findOrFail($order->bom_id);
        $requirements = $this->structure->requirements($bom->id);
        $materialIds = array_keys($requirements);
        $available = $this->stock->availableByMaterial($materialIds);
        $materials = Material::withoutGlobalScopes()->whereIn('id', $materialIds)->get()->keyBy('id');
        $planQty = (float) $order->plan_qty;

        $lines = [];
        foreach ($requirements as $materialId => $requirement) {
            $material = $materials->get($materialId);
            if (! $material) {
                continue;
            }

            $required = round((float) $requirement['qty_per'] * $planQty, 4);
            $onHand = round((float) ($available[$materialId] ?? 0), 4);
            if ($onHand + 0.0001 >= $required) {
                continue;
            }

            $lines[] = [
                'material_id' => $materialId,
                'material_type' => MaterialTypeRegistry::forMaterial($material),
                'qty_per' => (float) $requirement['qty_per'],
                'required_qty' => $required,
                'available_qty' => $onHand,
                'shortage_qty' => round($required - $onHand, 4),
                'handling' => $material->category_code === 'FG' ? 'produce' : 'purchase',
                'remark' => $onHand <= 0 ? '库存为零' : null,
            ];
        }

        return DB::transaction(function () use ($order, $bom, $planQty, $lines, $userId) {
            // 同一工单只保留一张未结清单
            MaterialShortage::where('source_type', 'production_order')
                ->where('source_id', $order->id)
                ->where('status', 'open')
                ->update(['status' => 'closed']);

            if ($lines === []) {
                return null;
            }

            $shortage = MaterialShortage::create([
                'shortage_no' => $this->nextNo(),
                'source_type' => 'production_order',
                'source_id' => $order->id,
                'source_no' => $order->order_no,
                'product_material_id' => $order->product_material_id,
                'bom_header_id' => $bom->id,
                'plan_qty' => $planQty,
                'status' => 'open',
                'total_items' => $this->totalItemCount($bom),
                'shortage_items' => count($lines),
                'created_by' => $userId ?? Auth::id(),
            ]);

            foreach ($lines as $line) {
                MaterialShortageLine::create(array_merge($line, ['shortage_id' => $shortage->id]));
            }

            $this->notify($shortage, $order, $lines, $bom);

            $shortage->update(['notified_at' => now()]);

            return $shortage->load('lines.material');
        });
    }

    protected function totalItemCount(BomHeader $bom): int
    {
        return $this->structure->counts($bom->id)['total'];
    }

    protected function notify(MaterialShortage $shortage, ProductionOrder $order, array $lines, BomHeader $bom): void
    {
        $buyers = NotificationRecipients::byPermission('purchase.order.create');
        $warehouse = NotificationRecipients::byPermission('warehouse.edit');
        $production = NotificationRecipients::byPermission('production.order.release');

        $materials = Material::withoutGlobalScopes()
            ->whereIn('id', array_column($lines, 'material_id'))
            ->get()
            ->keyBy('id');

        $detail = array_map(function ($row) use ($materials) {
            $material = $materials->get($row['material_id']);
            $label = trim(($material->material_code ?? ('#' . $row['material_id'])) . ' ' . ($material->name ?? ''));
            $typeLabel = $row['material_type'] ? '[' . MaterialTypeRegistry::label($row['material_type']) . '] ' : '';

            return $typeLabel . $label . "：需 {$row['required_qty']}，可用 {$row['available_qty']}，缺 {$row['shortage_qty']}";
        }, array_slice($lines, 0, 20));

        $title = "缺料报警：{$order->order_no}（" . count($lines) . ' 项）';
        $content = "生产计划 {$order->order_no}（BOM {$bom->bom_code}，计划数量 {$order->plan_qty}）缺料清单 {$shortage->shortage_no}：\n" . implode("\n", $detail);

        foreach (array_unique(array_merge($buyers, $warehouse, $production)) as $uid) {
            $this->notifier->send($uid, 'material_shortage', $title, $content, 'material_shortage', $shortage->id);
            $this->notifier->addTodo($uid, 'material_shortage', "处理缺料：{$order->order_no}", $order->start_date, 'material_shortage', $shortage->id);
        }
    }

    protected function nextNo(): string
    {
        $prefix = 'MS' . now()->format('Ymd');
        $seq = DB::table('material_shortages')->where('shortage_no', 'like', $prefix . '%')->count() + 1;

        return $prefix . '-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
