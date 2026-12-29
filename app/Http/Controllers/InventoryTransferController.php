<?php

namespace App\Http\Controllers;

use App\Models\Inventory\InventoryTransfer;
use App\Models\Inventory\Warehouse;
use App\Models\MasterData\Material;
use App\Services\InventoryTransferService;
use Illuminate\Http\Request;

/**
 * 库存调拨：建单 → 过账（来源仓扣减 / 目标仓增加 / 双向流水）。
 */
class InventoryTransferController extends Controller
{
    public function __construct(protected InventoryTransferService $service)
    {
    }

    public function index(Request $request)
    {
        $transfers = InventoryTransfer::with(['fromWarehouse', 'toWarehouse', 'lines.material'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->orderByDesc('id')->paginate(15)->withQueryString();

        return view('inventory.transfers', [
            'transfers' => $transfers,
            'warehouses' => Warehouse::where('status', 1)->orderBy('warehouse_code')->get(),
            'materials' => Material::where('status', 1)->orderBy('material_code')->limit(500)->get(['id', 'material_code', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'from_warehouse_id' => ['required', 'integer'],
            'to_warehouse_id' => ['required', 'integer'],
            'transfer_date' => ['required', 'date'],
            'remark' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.material_id' => ['required', 'integer'],
            'lines.*.lot_no' => ['nullable', 'string', 'max:64'],
            'lines.*.qty' => ['required', 'numeric', 'min:0.01'],
        ]);

        try {
            $transfer = $this->service->create($data, $data['lines']);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['transfer' => $e->getMessage()]);
        }

        return back()->with('success', "调拨单 {$transfer->transfer_no} 已创建，过账后才会变动库存。");
    }

    public function post(InventoryTransfer $transfer)
    {
        try {
            $this->service->post($transfer);
        } catch (\Throwable $e) {
            return back()->withErrors(['transfer' => $e->getMessage()]);
        }

        return back()->with('success', "调拨单 {$transfer->transfer_no} 已过账，两侧库存与流水已同步。");
    }
}
