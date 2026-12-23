<?php

namespace App\Http\Controllers;

use App\Http\Requests\Material\MaterialStoreRequest;
use App\Http\Requests\Material\MaterialUpdateRequest;
use App\Models\MasterData\Material;
use App\Models\MasterData\MaterialCategory;
use App\Services\MaterialProfileService;
use App\Services\MaterialService;
use App\Support\MaterialTypeRegistry;
use Illuminate\Http\Request;

class MaterialController extends Controller
{
    public function __construct(
        protected MaterialService $materials,
        protected MaterialProfileService $profiles
    ) {
    }

    public function index(Request $request)
    {
        $query = Material::query()->with(['mpns', 'category']);

        if ($request->filled('keyword')) {
            $kw = $request->input('keyword');
            $query->where(function ($q) use ($kw) {
                $q->where('material_code', 'like', "%{$kw}%")
                    ->orWhere('name', 'like', "%{$kw}%")
                    ->orWhere('spec', 'like', "%{$kw}%");
            });
        }
        if ($request->filled('category_code')) {
            $query->where('category_code', $request->input('category_code'));
        }
        if ($request->filled('material_type')) {
            $query->where('material_type', $request->input('material_type'));
        }

        $materials = $query->orderBy('material_code')->paginate(20)->withQueryString();
        $categories = MaterialCategory::where('status', 1)->orderBy('sort_order')->get();

        return view('materials.index', [
            'materials' => $materials,
            'categories' => $categories,
            'types' => MaterialTypeRegistry::options(),
        ]);
    }

    public function create()
    {
        $categories = MaterialCategory::where('status', 1)->orderBy('sort_order')->get();

        return view('materials.create', [
            'categories' => $categories,
            'types' => MaterialTypeRegistry::ordered(),
        ]);
    }

    public function store(MaterialStoreRequest $request)
    {
        $validated = $request->validated();

        // 自动生成物料编码（永不修改）
        $material = $this->materials->create([
            'category_code' => $validated['category_code'],
            'subcategory_code' => $validated['subcategory_code'] ?? null,
            'name' => $validated['name'],
            'spec' => $validated['spec'],
            'package' => $validated['package'] ?? null,
            'unit' => $validated['unit'],
            'rohs_status' => $validated['rohs_status'] ?? 1,
            'cost_price' => $validated['cost_price'] ?? null,
            'remark' => $validated['remark'] ?? null,
            'attributes' => $this->attributesFrom($request, MaterialTypeRegistry::forCategory($validated['category_code'])),
        ]);

        return redirect()->route('materials.index')
            ->with('success', "物料 {$material->material_code} 创建成功（" . MaterialTypeRegistry::label($material->material_type) . '）。');
    }

    public function edit(Material $material)
    {
        $categories = MaterialCategory::where('status', 1)->orderBy('sort_order')->get();
        $profile = $this->profiles->get($material);

        return view('materials.edit', [
            'material' => $material,
            'categories' => $categories,
            'types' => MaterialTypeRegistry::ordered(),
            'profile' => $profile,
        ]);
    }

    public function update(MaterialUpdateRequest $request, Material $material)
    {
        $validated = $request->validated();

        $this->materials->update($material, array_merge($validated, [
            'attributes' => $this->attributesFrom($request, MaterialTypeRegistry::forMaterial($material)),
        ]));

        return redirect()->route('materials.index')->with('success', "物料 {$material->material_code} 更新成功。");
    }

    /**
     * 物料待审核（BOM 导入/齐套检查自动建档的料号）
     */
    public function pending(Request $request)
    {
        $query = Material::query()
            ->with(['category'])
            ->where('approval_status', 'pending')
            ->orderByDesc('id');

        if ($request->filled('keyword')) {
            $kw = $request->input('keyword');
            $query->where(function ($q) use ($kw) {
                $q->where('material_code', 'like', "%{$kw}%")
                    ->orWhere('name', 'like', "%{$kw}%")
                    ->orWhere('spec', 'like', "%{$kw}%");
            });
        }

        $materials = $query->paginate(20)->withQueryString();
        $profiles = $this->profiles;
        $attributes = [];
        foreach ($materials as $material) {
            $attributes[$material->id] = $profiles->get($material);
        }

        return view('materials.pending', compact('materials', 'attributes'));
    }

    public function approve(Material $material)
    {
        $this->materials->approve($material);

        return back()->with('success', "物料 {$material->material_code} 已审核通过（已补建库存卡）。");
    }

    public function reject(Request $request, Material $material)
    {
        $reason = (string) $request->input('reason', '');
        $this->materials->reject($material, null, $reason);

        return back()->with('success', "物料 {$material->material_code} 已驳回。");
    }

    /**
     * 只收集该物料类型定义过的属性字段
     *
     * 表单按 attributes[类型][字段] 提交，避免不同类型同名字段（如 material / dimensions）串值。
     */
    private function attributesFrom(Request $request, string $type): array
    {
        $all = (array) $request->input('attributes', []);
        $attributes = (array) ($all[$type] ?? []);

        return array_filter($attributes, fn ($value) => $value !== null && $value !== '');
    }
}
