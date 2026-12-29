<?php

namespace Database\Seeders;

use App\Models\Inventory\InventorySerial;
use App\Models\Inventory\InventoryStock;
use App\Models\Inventory\InventoryTransfer;
use App\Models\Quality\CorrectiveAction;
use App\Services\InventoryTransferService;
use App\Services\LedgerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 门户一致性演示数据：一张已过账调拨单、三条序列号、一条 CAPA，并把现有业务单据补记进总账。
 * 幂等：已有数据则跳过。
 */
class PortalParityDemoSeeder extends Seeder
{
    public function run(): void
    {
        $materialId = (int) InventoryStock::where('qty', '>', 5)->value('material_id') ?: 0;
        $stock = $materialId ? InventoryStock::where('material_id', $materialId)->where('qty', '>', 5)->first() : null;

        if ($stock && ! InventoryTransfer::exists()) {
            $targetWarehouse = DB::table('warehouses')->where('id', '!=', $stock->warehouse_id)->value('id');
            if ($targetWarehouse) {
                $transfer = app(InventoryTransferService::class)->create([
                    'from_warehouse_id' => $stock->warehouse_id,
                    'to_warehouse_id' => $targetWarehouse,
                    'transfer_date' => now()->toDateString(),
                    'remark' => '演示：跨仓调拨',
                ], [[
                    'material_id' => $stock->material_id,
                    'lot_no' => $stock->lot_no,
                    'qty' => 2,
                ]]);

                try {
                    app(InventoryTransferService::class)->post($transfer);
                } catch (\Throwable) {
                    // 库存不足时保留草稿，页面仍有可操作对象
                }
            }
        }

        if ($stock && ! InventorySerial::exists()) {
            foreach (range(1, 3) as $i) {
                InventorySerial::create([
                    'serial_no' => sprintf('DEMO-%s-%03d', now()->format('ymd'), $i),
                    'material_id' => $stock->material_id,
                    'lot_no' => $stock->lot_no,
                    'warehouse_id' => $stock->warehouse_id,
                    'location_id' => $stock->location_id,
                    'status' => 'in_stock',
                    'remark' => '演示序列号',
                ]);
            }
        }

        if (! CorrectiveAction::exists()) {
            CorrectiveAction::create([
                'ca_no' => 'CA-'.now()->format('Ymd').'-001',
                'problem' => '演示：来料批次焊盘轻微氧化，影响上锡',
                'root_cause' => '供应商仓储湿度控制不足',
                'action' => '要求供应商增加干燥剂并在收货检验增加氧化抽检项',
                'status' => 'open',
                'due_date' => now()->addDays(14)->toDateString(),
            ]);
        }

        app(LedgerService::class)->syncBusinessDocuments();
    }
}
