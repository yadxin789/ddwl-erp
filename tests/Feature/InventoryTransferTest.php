<?php

namespace Tests\Feature;

use App\Models\Inventory\InventorySerial;
use App\Models\Inventory\InventoryStock;
use App\Models\Inventory\InventoryTransfer;
use App\Models\Inventory\InventoryTransaction;
use App\Models\Organization\User;
use App\Services\InventoryTransferService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 库存调拨过账（来源仓扣减 / 目标仓增加 / 双向流水）与序列号台账。
 */
class InventoryTransferTest extends TestCase
{
    use DatabaseTransactions;

    public function test_posting_transfer_moves_stock_and_writes_two_transactions(): void
    {
        $this->actingAs(User::where('username', '李四')->firstOrFail());

        $warehouses = DB::table('warehouses')->orderBy('id')->take(2)->pluck('id')->all();
        $this->assertCount(2, $warehouses, '需要至少两个仓库');
        $materialId = (int) DB::table('materials')->value('id');
        $locationId = (int) DB::table('warehouse_locations')->where('warehouse_id', $warehouses[0])->value('id')
            ?: (int) DB::table('warehouse_locations')->value('id');

        InventoryStock::create([
            'material_id' => $materialId,
            'lot_no' => 'LT-TEST',
            'warehouse_id' => $warehouses[0],
            'location_id' => $locationId,
            'status' => 'available',
            'qty' => 10,
            'reserved_qty' => 0,
            'receive_date' => now()->toDateString(),
        ]);

        $transfer = app(InventoryTransferService::class)->create([
            'from_warehouse_id' => $warehouses[0],
            'to_warehouse_id' => $warehouses[1],
            'transfer_date' => now()->toDateString(),
            'remark' => '测试调拨',
        ], [[
            'material_id' => $materialId,
            'lot_no' => 'LT-TEST',
            'qty' => 4,
        ]]);

        $this->assertSame('draft', $transfer->status);
        $this->assertEquals(10, (float) InventoryStock::where('warehouse_id', $warehouses[0])
            ->where('material_id', $materialId)->where('lot_no', 'LT-TEST')->sum('qty'));

        app(InventoryTransferService::class)->post($transfer);

        $this->assertSame('posted', $transfer->fresh()->status);
        $this->assertEquals(6, (float) InventoryStock::where('warehouse_id', $warehouses[0])
            ->where('material_id', $materialId)->where('lot_no', 'LT-TEST')->sum('qty'));
        $this->assertEquals(4, (float) InventoryStock::where('warehouse_id', $warehouses[1])
            ->where('material_id', $materialId)->where('lot_no', 'LT-TEST')->sum('qty'));

        $this->assertSame(2, InventoryTransaction::where('ref_type', 'inventory_transfer')
            ->where('ref_id', $transfer->id)->count());
    }

    public function test_transfer_rejects_insufficient_stock(): void
    {
        $this->actingAs(User::where('username', '李四')->firstOrFail());

        $warehouses = DB::table('warehouses')->orderBy('id')->take(2)->pluck('id')->all();
        $materialId = (int) DB::table('materials')->value('id');

        $transfer = app(InventoryTransferService::class)->create([
            'from_warehouse_id' => $warehouses[0],
            'to_warehouse_id' => $warehouses[1],
            'transfer_date' => now()->toDateString(),
        ], [[
            'material_id' => $materialId,
            'lot_no' => 'NO-SUCH-LOT',
            'qty' => 999999,
        ]]);

        $this->expectException(\RuntimeException::class);
        app(InventoryTransferService::class)->post($transfer);
    }

    public function test_serial_number_registration_and_status_update(): void
    {
        $this->actingAs(User::where('username', '李四')->firstOrFail());
        $materialId = (int) DB::table('materials')->value('id');

        $this->post(route('inventory.serials.store'), [
            'serial_no' => 'SN-TEST-'.substr((string) uniqid(), -6),
            'material_id' => $materialId,
            'lot_no' => 'LT-TEST',
        ])->assertRedirect();

        $serial = InventorySerial::orderByDesc('id')->first();
        $this->assertSame('in_stock', $serial->status);

        $this->post(route('inventory.serials.status', $serial), ['status' => 'issued'])->assertRedirect();
        $this->assertSame('issued', $serial->fresh()->status);
    }
}
