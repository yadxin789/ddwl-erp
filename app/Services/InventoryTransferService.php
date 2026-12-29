<?php

namespace App\Services;

use App\Enums\StockStatus;
use App\Enums\TransactionType;
use App\Models\Inventory\InventoryStock;
use App\Models\Inventory\InventoryTransaction;
use App\Models\Inventory\InventoryTransfer;
use App\Models\Inventory\InventoryTransferLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 库存调拨：草稿不影响库存；过账时按批次 FIFO 从来源仓扣减，目标仓同批次入库，两侧各写流水。
 */
class InventoryTransferService
{
    public function __construct(protected DomainEventLogger $events)
    {
    }

    public function create(array $header, array $lines): InventoryTransfer
    {
        if ((int) $header['from_warehouse_id'] === (int) $header['to_warehouse_id']) {
            throw new \InvalidArgumentException('调出仓与调入仓不能相同。');
        }
        $lines = array_values(array_filter($lines, fn ($line) => (float) ($line['qty'] ?? 0) > 0));
        if (empty($lines)) {
            throw new \InvalidArgumentException('至少需要一条数量大于 0 的调拨明细。');
        }

        return DB::transaction(function () use ($header, $lines) {
            $transfer = InventoryTransfer::create([
                'transfer_no' => $this->nextNo(),
                'from_warehouse_id' => $header['from_warehouse_id'],
                'to_warehouse_id' => $header['to_warehouse_id'],
                'transfer_date' => $header['transfer_date'] ?? now()->toDateString(),
                'status' => 'draft',
                'remark' => $header['remark'] ?? null,
                'created_by' => Auth::id(),
            ]);

            foreach ($lines as $line) {
                $transfer->lines()->create([
                    'material_id' => $line['material_id'],
                    'lot_no' => $line['lot_no'] ?? null,
                    'from_location_id' => $line['from_location_id'] ?? null,
                    'to_location_id' => $line['to_location_id'] ?? null,
                    'qty' => $line['qty'],
                    'unit_cost' => $line['unit_cost'] ?? null,
                ]);
            }

            return $transfer->load('lines');
        });
    }

    public function post(InventoryTransfer $transfer): InventoryTransfer
    {
        if ($transfer->isPosted()) {
            throw new \RuntimeException("调拨单 {$transfer->transfer_no} 已过账。");
        }

        return DB::transaction(function () use ($transfer) {
            $transfer->load('lines');
            $at = Carbon::parse($transfer->transfer_date);

            foreach ($transfer->lines as $line) {
                $remaining = (float) $line->qty;
                $stocks = InventoryStock::where('material_id', $line->material_id)
                    ->where('warehouse_id', $transfer->from_warehouse_id)
                    ->where('status', StockStatus::Available->value)
                    ->when($line->lot_no, fn ($q) => $q->where('lot_no', $line->lot_no))
                    ->where('qty', '>', 0)
                    ->orderBy('receive_date')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($stocks->sum(fn ($s) => (float) $s->qty) + 0.0001 < $remaining) {
                    throw new \RuntimeException(sprintf(
                        '物料 #%d 在调出仓可用库存不足（需要 %s）。',
                        $line->material_id,
                        rtrim(rtrim(number_format($remaining, 2, '.', ''), '0'), '.')
                    ));
                }

                foreach ($stocks as $stock) {
                    if ($remaining <= 0.0001) {
                        break;
                    }
                    $take = min($remaining, (float) $stock->qty);
                    $before = (float) $stock->qty;
                    $after = round($before - $take, 2);
                    $stock->update(['qty' => $after]);

                    InventoryTransaction::create([
                        'material_id' => $line->material_id,
                        'lot_no' => $stock->lot_no,
                        'warehouse_id' => $transfer->from_warehouse_id,
                        'location_id' => $stock->location_id,
                        'txn_type' => TransactionType::Transfer->value,
                        'qty_change' => -$take,
                        'qty_before' => $before,
                        'qty_after' => $after,
                        'from_status' => StockStatus::Available->value,
                        'to_status' => StockStatus::Available->value,
                        'ref_type' => 'inventory_transfer',
                        'ref_id' => $transfer->id,
                        'operator_id' => Auth::id(),
                        'remark' => "调拨出库 {$transfer->transfer_no}",
                        'created_at' => $at,
                    ]);

                    $targetLocationId = $line->to_location_id
                        ?: ($stock->location_id
                            ?: DB::table('warehouse_locations')->where('warehouse_id', $transfer->to_warehouse_id)->value('id'));

                    $target = InventoryStock::firstOrNew([
                        'material_id' => $line->material_id,
                        'lot_no' => $stock->lot_no,
                        'warehouse_id' => $transfer->to_warehouse_id,
                        'location_id' => $targetLocationId,
                        'status' => StockStatus::Available->value,
                    ]);
                    $targetBefore = (float) ($target->qty ?? 0);
                    $targetAfter = round($targetBefore + $take, 2);
                    $target->qty = $targetAfter;
                    $target->reserved_qty = (float) ($target->reserved_qty ?? 0);
                    $target->receive_date = $target->receive_date ?? $stock->receive_date ?? $at->toDateString();
                    $target->save();

                    InventoryTransaction::create([
                        'material_id' => $line->material_id,
                        'lot_no' => $stock->lot_no,
                        'warehouse_id' => $transfer->to_warehouse_id,
                        'location_id' => $target->location_id,
                        'txn_type' => TransactionType::Transfer->value,
                        'qty_change' => $take,
                        'qty_before' => $targetBefore,
                        'qty_after' => $targetAfter,
                        'from_status' => StockStatus::Available->value,
                        'to_status' => StockStatus::Available->value,
                        'ref_type' => 'inventory_transfer',
                        'ref_id' => $transfer->id,
                        'operator_id' => Auth::id(),
                        'remark' => "调拨入库 {$transfer->transfer_no}",
                        'created_at' => $at,
                    ]);

                    $remaining = round($remaining - $take, 2);
                }
            }

            $transfer->update([
                'status' => 'posted',
                'posted_by' => Auth::id(),
                'posted_at' => now(),
            ]);

            $this->events->emit('inventory.transfer.posted', 'inventory_transfer', $transfer->id, [
                'transfer_no' => $transfer->transfer_no,
                'lines' => $transfer->lines->count(),
            ]);

            return $transfer->refresh();
        });
    }

    protected function nextNo(): string
    {
        $prefix = 'TR-'.now()->format('Ymd').'-';
        $seq = InventoryTransfer::where('transfer_no', 'like', $prefix.'%')->count() + 1;
        do {
            $no = $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            $seq++;
        } while (InventoryTransfer::where('transfer_no', $no)->exists());

        return $no;
    }
}
