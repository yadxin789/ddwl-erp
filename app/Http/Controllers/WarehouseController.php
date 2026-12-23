<?php

namespace App\Http\Controllers;

use App\Models\Inventory\InventoryStock;
use App\Models\Inventory\Warehouse;
use App\Models\Inventory\WarehouseLocation;
use App\Models\MasterData\Material;
use App\Services\MaterialProfileService;
use App\Support\MaterialTypeRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 仓库与库位（G3）：仓管查看本仓库位、维护库位启停（v1.3 §4.21）
 */
class WarehouseController extends Controller
{
    public function __construct(
        protected MaterialProfileService $profiles
    ) {
    }

    public function index()
    {
        $warehouses = Warehouse::query()
            ->with(['locations' => fn ($q) => $q->orderBy('location_code')])
            ->orderBy('warehouse_code')
            ->get();

        return view('warehouse.index', compact('warehouses'));
    }

    /**
     * 仓库物料台账：与 BOM 明细完全相同的类型字段结构 + 库存数量
     */
    public function materials(Request $request)
    {
        $types = MaterialTypeRegistry::ordered();
        $type = (string) $request->input('type', array_key_first($types));
        if (! MaterialTypeRegistry::has($type)) {
            $type = array_key_first($types);
        }

        $query = Material::query()
            ->where('material_type', $type);

        if ($request->filled('keyword')) {
            $kw = $request->input('keyword');
            $query->where(function ($q) use ($kw) {
                $q->where('material_code', 'like', "%{$kw}%")
                    ->orWhere('name', 'like', "%{$kw}%")
                    ->orWhere('spec', 'like', "%{$kw}%");
            });
        }

        $materials = $query->orderBy('material_code')->paginate(20)->withQueryString();

        $ids = $materials->pluck('id')->all();

        // 类型属性（与 BOM 明细同源）
        $attributes = $this->profiles->mapFor($type, $ids);

        // 库存汇总（全仓视角，不受数据范围限制）
        $stocks = InventoryStock::withoutGlobalScopes()
            ->whereIn('material_id', $ids)
            ->where('status', 'available')
            ->selectRaw('material_id, SUM(qty) as qty, SUM(reserved_qty) as reserved_qty, COUNT(DISTINCT warehouse_id) as warehouse_count')
            ->groupBy('material_id')
            ->get()
            ->keyBy('material_id');

        // 每个类型的物料数（标签页角标）
        $typeCounts = Material::query()
            ->selectRaw('material_type, count(*) as total')
            ->groupBy('material_type')
            ->pluck('total', 'material_type')
            ->all();

        return view('warehouse.materials', [
            'types' => $types,
            'type' => $type,
            'definition' => MaterialTypeRegistry::get($type),
            'materials' => $materials,
            'attributes' => $attributes,
            'stocks' => $stocks,
            'typeCounts' => $typeCounts,
        ]);
    }

    public function locationStore(Request $request)
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'location_code' => ['required', 'string', 'max:32', 'unique:warehouse_locations,location_code'],
            'zone' => ['nullable', 'string', 'max:32'],
        ]);

        WarehouseLocation::create([
            'warehouse_id' => (int) $data['warehouse_id'],
            'location_code' => strtoupper(trim($data['location_code'])),
            'zone' => $data['zone'] ?? null,
            'status' => 1,
        ]);

        return back()->with('success', '库位已创建：' . $data['location_code']);
    }

    public function locationToggle(WarehouseLocation $location)
    {
        $location->update(['status' => $location->status ? 0 : 1]);

        return back()->with('success', sprintf('库位 %s 已%s', $location->location_code, $location->status ? '启用' : '停用'));
    }
}
