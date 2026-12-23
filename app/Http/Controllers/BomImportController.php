<?php

namespace App\Http\Controllers;

use App\Http\Requests\Bom\BomImportUploadRequest;
use App\Http\Requests\Bom\MaterialRequestRequest;
use App\Models\Bom\BomHeader;
use App\Models\Bom\BomImport;
use App\Models\Bom\BomImportRow;
use App\Models\MasterData\Material;
use App\Services\BomImportService;
use App\Support\BomImport\ProfileRegistry;
use App\Support\MaterialTypeRegistry;

class BomImportController extends Controller
{
    public function __construct(
        protected BomImportService $service
    ) {
    }

    /**
     * GET /bom/import 上传页
     */
    public function showUpload()
    {
        $products = Material::whereIn('category_code', ['FG', 'SM'])
            ->where('status', 1)
            ->orderBy('material_code')
            ->get();

        return view('bom.import', [
            'products' => $products,
            'profiles' => ProfileRegistry::options(),
            'types' => MaterialTypeRegistry::options(),
        ]);
    }

    /**
     * POST /bom/import 上传并解析
     */
    public function upload(BomImportUploadRequest $request)
    {
        $validated = $request->validated();

        $columnMap = array_filter([
            'mpn' => $validated['mpn_column'] ?? null,
            'qty' => $validated['qty_column'] ?? null,
            'name' => $validated['name_column'] ?? null,
            'spec' => $validated['spec_column'] ?? null,
            'designator' => $validated['refdes_column'] ?? null,
            'manufacturer' => $validated['manufacturer_column'] ?? null,
            'material_code' => $validated['material_code_column'] ?? null,
        ]);

        try {
            $import = $this->service->parseExcel(
                $request->file('file'),
                (int) $validated['product_material_id'],
                $columnMap,
                $validated['profile_key'] ?? null,
                $validated['type_hint'] ?? null,
            );

            $message = "解析完成（识别为 {$import->source_tool}）：共 {$import->total_rows} 行，"
                . "自动匹配 {$import->success_rows} 行，待自动建档 {$import->error_rows} 行。";

            return redirect()->route('bom.import.preview', $import->id)->with('success', $message);
        } catch (\DomainException|\InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()])->withInput();
        }
    }

    /**
     * GET /bom/import/{import}/preview 预览（按物料类型分组）
     */
    public function preview(BomImport $import)
    {
        $import->load(['rows.matchedMaterial', 'product']);

        $groups = [];
        foreach (MaterialTypeRegistry::order() as $type) {
            $groups[$type] = $import->rows->where('material_type', $type)->values();
        }
        // 未识别类型的行归到电子料，避免丢行
        $unclassified = $import->rows->whereNotIn('material_type', MaterialTypeRegistry::order());

        return view('bom.preview', [
            'import' => $import,
            'groups' => $groups,
            'unclassified' => $unclassified,
            'types' => MaterialTypeRegistry::ordered(),
        ]);
    }

    /**
     * POST /bom/import/{row}/request-material 单行建档
     */
    public function requestMaterial(MaterialRequestRequest $request, BomImportRow $row)
    {
        try {
            $this->service->createNewMaterialRequest($row->id, $request->validated()['category_code']);

            return back()->with('success', '新料号已建档（待审核），可继续确认导入。');
        } catch (\DomainException|\InvalidArgumentException $e) {
            return back()->withErrors(['row' => $e->getMessage()]);
        }
    }

    /**
     * POST /bom/import/{import}/confirm 确认导入 → 写分表 draft BOM
     */
    public function confirm(BomImport $import)
    {
        try {
            $bom = $this->service->confirm($import->id);

            return redirect()->route('bom.show', $bom)
                ->with('success', "BOM {$bom->bom_code} 已生成（draft），未匹配料号已自动建档待审核，请审核 BOM。");
        } catch (\DomainException|\InvalidArgumentException $e) {
            return back()->withErrors(['import' => $e->getMessage()]);
        }
    }

    /**
     * POST /bom/{bom}/approve BOM 审核（通过后自动齐套检查）
     */
    public function approve(BomHeader $bom)
    {
        try {
            $this->service->approve($bom->id);

            return back()->with('success', "BOM {$bom->bom_code} 已审核通过，并完成库存齐套检查（缺料/新物料已通知相关岗位）。");
        } catch (\DomainException|\InvalidArgumentException $e) {
            return back()->withErrors(['approve' => $e->getMessage()]);
        }
    }
}
