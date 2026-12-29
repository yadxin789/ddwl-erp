<?php

namespace App\Http\Controllers;

use App\Models\Inventory\InventorySerial;
use App\Models\Inventory\Warehouse;
use App\Models\MasterData\Material;
use Illuminate\Http\Request;

/**
 * 序列号台账：登记单件序列号、按物料/状态检索、状态流转（在库/已出库/已调拨/已报废）。
 */
class InventorySerialController extends Controller
{
    public function index(Request $request)
    {
        $serials = InventorySerial::with(['material', 'warehouse'])
            ->when($request->filled('material_id'), fn ($q) => $q->where('material_id', $request->input('material_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('q'), fn ($q) => $q->where('serial_no', 'like', '%'.$request->input('q').'%'))
            ->orderByDesc('id')->paginate(20)->withQueryString();

        return view('inventory.serials', [
            'serials' => $serials,
            'materials' => Material::where('status', 1)->orderBy('material_code')->limit(500)->get(['id', 'material_code', 'name']),
            'warehouses' => Warehouse::where('status', 1)->orderBy('warehouse_code')->get(),
            'statuses' => InventorySerial::STATUSES,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'serial_no' => ['required', 'string', 'max:64', 'unique:inventory_serials,serial_no'],
            'material_id' => ['required', 'integer'],
            'lot_no' => ['nullable', 'string', 'max:64'],
            'warehouse_id' => ['nullable', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);
        $data['status'] = 'in_stock';
        $data['created_by'] = $request->user()->id;
        InventorySerial::create($data);

        return back()->with('success', "序列号 {$data['serial_no']} 已登记。");
    }

    public function updateStatus(Request $request, InventorySerial $serial)
    {
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', array_keys(InventorySerial::STATUSES))],
            'warehouse_id' => ['nullable', 'integer'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        $serial->update(array_filter($data, fn ($v) => $v !== null));

        return back()->with('success', "序列号 {$serial->serial_no} 状态已更新。");
    }
}
