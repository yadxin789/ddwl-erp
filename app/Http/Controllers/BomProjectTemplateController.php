<?php

namespace App\Http\Controllers;

use App\Models\Bom\BomHeader;
use App\Models\Bom\BomProjectTemplate;
use App\Models\MasterData\Material;
use App\Services\BomProjectTemplateService;
use Illuminate\Http\Request;

/**
 * BOM 项目模板：列表、从 BOM 抽取、按模板开新 BOM。
 */
class BomProjectTemplateController extends Controller
{
    public function __construct(protected BomProjectTemplateService $service)
    {
    }

    public function index()
    {
        $templates = BomProjectTemplate::with('creator')->orderByDesc('id')->paginate(20);

        return view('bom.templates.index', compact('templates'));
    }

    public function create()
    {
        $boms = BomHeader::with('product')->orderByDesc('id')->limit(200)->get();

        return view('bom.templates.create', compact('boms'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'bom_id' => 'required|integer|exists:bom_headers,id',
            'name' => 'required|string|max:128',
            'code' => 'nullable|string|max:32|unique:bom_project_templates,code',
            'product_category' => 'nullable|string|max:64',
            'description' => 'nullable|string|max:255',
        ]);

        $bom = BomHeader::findOrFail((int) $data['bom_id']);
        $template = $this->service->fromBom($bom, $data);

        return redirect()->route('bom.templates.show', $template)
            ->with('success', "已从 {$bom->bom_code} 生成模板 {$template->code}（{$template->item_count} 行）");
    }

    public function show(BomProjectTemplate $template)
    {
        $materials = Material::where('status', 1)->orderBy('material_code')->limit(200)
            ->get(['id', 'material_code', 'name', 'unit']);

        return view('bom.templates.show', compact('template', 'materials'));
    }

    public function apply(Request $request, BomProjectTemplate $template)
    {
        $data = $request->validate([
            'bom_code' => 'required|string|max:32|unique:bom_headers,bom_code',
            'product_material_code' => 'required|string|max:64',
            'version' => 'nullable|string|max:16',
            'effective_date' => 'nullable|date',
            'remark' => 'nullable|string|max:255',
        ]);

        $material = Material::where('material_code', trim($data['product_material_code']))->first();
        if (! $material) {
            return back()->withInput()->withErrors(['product_material_code' => '成品物料编码不存在']);
        }

        try {
            $result = $this->service->applyToNewBom($template, [
                'bom_code' => $data['bom_code'],
                'product_material_id' => $material->id,
                'version' => $data['version'] ?: 'V1',
                'effective_date' => $data['effective_date'] ?? now()->toDateString(),
                'remark' => $data['remark'] ?? null,
            ]);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['bom_code' => $e->getMessage()]);
        }

        $msg = "已创建 BOM {$result['bom']->bom_code}：{$result['applied']} 行写入";
        if ($result['skipped']) {
            $msg .= "，{$result['skipped']} 行物料失效被跳过";
        }

        return redirect()->route('bom.show', $result['bom'])->with('success', $msg);
    }

    public function destroy(BomProjectTemplate $template)
    {
        $template->delete();

        return redirect()->route('bom.templates.index')->with('success', '模板已删除');
    }
}
