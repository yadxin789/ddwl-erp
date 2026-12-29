<?php

namespace App\Http\Controllers;

use App\Models\Bom\BomAlternate;
use App\Models\Bom\BomHeader;
use App\Models\Bom\BomStockCheck;
use App\Models\MasterData\Material;
use App\Services\BomCostService;
use App\Services\BomReadinessService;
use App\Services\BomStructureService;
use App\Support\MaterialTypeRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BomController extends Controller
{
    public function __construct(
        protected BomStructureService $structure,
        protected BomReadinessService $readiness,
        protected BomCostService $cost
    ) {
    }

    public function index(Request $request)
    {
        $query = BomHeader::query()->with(['product']);

        if ($request->filled('keyword')) {
            $kw = $request->input('keyword');
            $query->where(function ($q) use ($kw) {
                $q->where('bom_code', 'like', "%{$kw}%")
                    ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$kw}%"));
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // 每种类型的行数用子查询一次带出，避免 N+1
        $countSelects = [];
        foreach (MaterialTypeRegistry::order() as $type) {
            $table = MaterialTypeRegistry::bomTable($type);
            $countSelects["cnt_{$type}"] = DB::table($table)
                ->selectRaw('count(*)')
                ->whereColumn('bom_header_id', 'bom_headers.id');
        }

        $boms = $query->select('bom_headers.*')
            ->addSelect($countSelects)
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('bom.index', [
            'boms' => $boms,
            'types' => MaterialTypeRegistry::ordered(),
        ]);
    }

    /**
     * BOM 待审批台
     */
    public function pending()
    {
        $boms = BomHeader::with('product')
            ->where('status', 'draft')
            ->orderByDesc('id')
            ->paginate(20);

        return view('bom.pending', compact('boms'));
    }

    /**
     * BOM 详情：多标签页物料清单（按物料类型分表）
     */
    public function show(BomHeader $bom)
    {
        $bom->load(['product']);

        $groups = $this->structure->grouped($bom);
        $totals = $this->structure->counts($bom->id);

        $checks = BomStockCheck::where('bom_header_id', $bom->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $latestCheck = $checks->first();
        if ($latestCheck) {
            $latestCheck->load('lines.material');
        }

        $types = MaterialTypeRegistry::ordered();

        return view('bom.show', compact('bom', 'groups', 'totals', 'checks', 'latestCheck', 'types'));
    }

    /**
     * 手工新增明细行（按类型）
     */
    public function storeLine(Request $request, BomHeader $bom)
    {
        $data = $request->validate([
            'type' => ['required', 'string'],
            'material_code' => ['required', 'string', 'max:64'],
            'qty' => ['required', 'numeric', 'min:0.0001'],
            'unit' => ['nullable', 'string', 'max:8'],
            'loss_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'designator' => ['nullable', 'string', 'max:512'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        if (! MaterialTypeRegistry::has($data['type'])) {
            return back()->withErrors(['type' => '未知物料类型']);
        }

        if ($bom->status !== 'draft') {
            return back()->withErrors(['type' => 'BOM 已审核，不能再改明细']);
        }

        $material = Material::where('material_code', trim($data['material_code']))->first();
        if (! $material) {
            return back()->withErrors(['material_code' => '物料编码不存在，请先在物料主数据建档']);
        }

        try {
            $this->structure->addItem($bom, $data['type'], [
                'material_id' => $material->id,
                'qty' => $data['qty'],
                'unit' => $data['unit'] ?: $material->unit,
                'loss_rate' => $data['loss_rate'] ?? 0,
                'designator' => $data['designator'] ?? null,
                'remark' => $data['remark'] ?? null,
            ]);
        } catch (\DomainException|\InvalidArgumentException $e) {
            return back()->withErrors(['material_code' => $e->getMessage()]);
        }

        return redirect()->to(route('bom.show', $bom) . '#tab-' . $data['type'])
            ->with('success', '明细已添加');
    }

    public function destroyLine(BomHeader $bom, string $type, int $line)
    {
        if ($bom->status !== 'draft') {
            return back()->withErrors(['line' => 'BOM 已审核，不能删除明细']);
        }
        if (! MaterialTypeRegistry::has($type)) {
            abort(404);
        }

        $this->structure->removeItem($bom, $type, $line);

        return redirect()->to(route('bom.show', $bom) . '#tab-' . $type)->with('success', '明细已删除');
    }

    /**
     * 多阶 BOM 结构 + 成本卷积 + 替代料
     */
    public function tree(BomHeader $bom)
    {
        $bom->load('product');
        $rollup = $this->cost->rollup($bom);
        $productCost = $this->cost->productCost($bom);
        $alternates = $this->cost->alternates($bom);
        $materials = Material::where('status', 1)->orderBy('material_code')->limit(500)->get(['id', 'material_code', 'name']);

        return view('bom.tree', compact('bom', 'rollup', 'productCost', 'alternates', 'materials'));
    }

    public function alternateStore(Request $request, BomHeader $bom)
    {
        $data = $request->validate([
            'material_id' => ['required', 'integer'],
            'alternate_material_id' => ['required', 'integer', 'different:material_id'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:99'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        BomAlternate::firstOrCreate(
            [
                'bom_header_id' => $bom->id,
                'material_id' => $data['material_id'],
                'alternate_material_id' => $data['alternate_material_id'],
            ],
            ['priority' => $data['priority'] ?? 1, 'remark' => $data['remark'] ?? null]
        );

        return redirect()->to(route('bom.tree', $bom).'#alternates')->with('success', '替代料已添加。');
    }

    public function alternateDestroy(BomHeader $bom, BomAlternate $alternate)
    {
        abort_unless((int) $alternate->bom_header_id === (int) $bom->id, 404);
        $alternate->delete();

        return redirect()->to(route('bom.tree', $bom).'#alternates')->with('success', '替代料已删除。');
    }

    /**
     * 反查：某物料被哪些 BOM 使用
     */
    public function whereUsed(Material $material)
    {
        $usages = $this->cost->whereUsed($material->id);

        return view('bom.where-used', compact('material', 'usages'));
    }

    /**
     * 手动重跑齐套检查
     */
    public function stockCheck(BomHeader $bom)
    {
        $check = $this->readiness->check($bom, 'manual');

        $message = $check->status === 'ok'
            ? "齐套检查完成：{$check->total_items} 项物料库存齐套"
            : "齐套检查完成：{$check->total_items} 项物料中 {$check->shortage_items} 项缺料/无库存";

        return redirect()->to(route('bom.show', $bom) . '#tab-check')->with('success', $message);
    }
}
