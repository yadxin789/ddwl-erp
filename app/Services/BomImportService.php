<?php

namespace App\Services;

use App\Enums\BomImportStatus;
use App\Enums\BomMatchStatus;
use App\Enums\BomStatus;
use App\Models\Bom\BomHeader;
use App\Models\Bom\BomImport;
use App\Models\Bom\BomImportRow;
use App\Models\MasterData\Material;
use App\Models\MasterData\MaterialMpn;
use App\Support\BomImport\ImportProfile;
use App\Support\BomImport\ProfileRegistry;
use App\Support\MaterialTypeRegistry;
use App\Support\NumberGenerator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;

/**
 * BOM 导入（设计软件原生 BOM 直导）
 *
 * 流程：上传 → 识别设计软件（Altium/KiCad/OrCAD/PADS/立创EDA/SolidWorks/通用）
 *      → 列映射 → 匹配料号 → 按物料类型分组（落分表）→ 确认生成 draft BOM
 *      → 审核通过时自动做齐套检查。
 *
 * 未匹配的料号在确认导入时自动建档（approval_status=pending），
 * 由研发/仓库负责人在"物料待审核"中审批。
 */
class BomImportService
{
    public function __construct(
        protected BomClassifier $classifier,
        protected BomStructureService $structure,
        protected MaterialService $materials,
        protected BomReadinessService $readiness
    ) {
    }

    /**
     * 解析 BOM 文件
     *
     * @param  array<string, string>  $columnMap  手动列映射（规范字段 => 表头文字），可为空走自动识别
     */
    public function parseExcel(
        UploadedFile $file,
        int $productMaterialId,
        array $columnMap = [],
        ?string $profileKey = null,
        ?string $typeHint = null
    ): BomImport {
        Log::info('BOM 导入解析', [
            'user_id' => Auth::id(),
            'product_material_id' => $productMaterialId,
            'file' => $file->getClientOriginalName(),
            'profile' => $profileKey,
            'type_hint' => $typeHint,
        ]);

        $product = Material::findOrFail($productMaterialId);

        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['xls', 'xlsx', 'csv'], true)) {
            throw new \InvalidArgumentException('仅支持 xls/xlsx/csv 格式的 BOM 文件');
        }
        if ($file->getSize() > 20 * 1024 * 1024) {
            throw new \InvalidArgumentException('文件不能超过 20MB');
        }

        $rows = Excel::toArray(new \stdClass(), $file)[0] ?? [];
        if (count($rows) < 2) {
            throw new \InvalidArgumentException('文件没有数据行');
        }

        $headers = array_map(fn ($v) => trim((string) $v), $rows[0]);
        $profile = $profileKey ? ProfileRegistry::get($profileKey) : ProfileRegistry::detect($headers);
        $map = $profile->mapHeaders($headers)['map'];

        // 手动映射优先（表头文字精确匹配）
        foreach ($columnMap as $field => $headerName) {
            if (! $headerName) {
                continue;
            }
            $field = $field === 'ref_des' ? 'designator' : $field;
            $index = array_search(trim((string) $headerName), $headers, true);
            if ($index === false) {
                throw new \InvalidArgumentException("列映射失败：找不到列 {$headerName}");
            }
            $map[$field] = $headers[$index];
        }

        if (! isset($map['name']) && ! isset($map['mpn']) && ! isset($map['material_code'])) {
            throw new \InvalidArgumentException('未识别到名称/料号列，请手动指定列映射或检查表头');
        }

        $colIndex = [];
        foreach ($map as $field => $header) {
            $index = array_search($header, $headers, true);
            if ($index !== false) {
                $colIndex[$field] = $index;
            }
        }

        return DB::transaction(function () use ($file, $product, $rows, $colIndex, $profile, $typeHint) {
            $import = BomImport::create([
                'import_no' => NumberGenerator::generate('bom_import'),
                'file_name' => $file->getClientOriginalName(),
                'file_path' => 'uploads/bom/' . now()->format('YmdHis') . '_' . $file->getClientOriginalName(),
                'product_material_id' => $product->id,
                'source_tool' => $profile->tool,
                'profile_key' => $profile->key,
                'total_rows' => count($rows) - 1,
                'status' => BomImportStatus::Uploaded->value,
                'created_by' => Auth::id() ?? 0,
            ]);

            $success = 0;
            $error = 0;

            foreach ($rows as $idx => $row) {
                if ($idx === 0) {
                    continue;
                }

                $row = array_values($row);
                $payload = [];
                foreach ($colIndex as $field => $col) {
                    $payload[$field] = $this->clean($row[$col] ?? null);
                }
                $payload = array_filter($payload, fn ($v) => $v !== null && $v !== '');
                if ($payload === []) {
                    continue;
                }
                if (! isset($payload['name']) && ! isset($payload['mpn']) && ! isset($payload['material_code'])) {
                    continue;
                }

                $qty = $this->toNumber($payload['qty'] ?? 1);
                if ($qty <= 0) {
                    $qty = 1;
                }

                $classified = $this->classifier->classify($payload, $profile, $typeHint, $payload['name'] ?? null);
                [$matchStatus, $matchedMaterialId, $message] = $this->matchMaterial($payload, $classified['category']);

                if ($matchStatus === BomMatchStatus::Matched->value) {
                    $success++;
                } else {
                    $error++;
                }

                BomImportRow::create([
                    'import_id' => $import->id,
                    'row_no' => $idx + 1,
                    'raw_mpn' => $payload['mpn'] ?? null,
                    'raw_name' => $payload['name'] ?? null,
                    'raw_spec' => $payload['spec'] ?? null,
                    'raw_qty' => $qty,
                    'raw_ref_des' => $payload['designator'] ?? null,
                    'raw_manufacturer' => $payload['manufacturer'] ?? null,
                    'material_type' => $classified['type'],
                    'raw_payload' => $payload,
                    'matched_material_id' => $matchedMaterialId,
                    'match_status' => $matchStatus,
                    'action' => $matchStatus === BomMatchStatus::Matched->value ? 'import' : 'new_material',
                    'error_message' => $message,
                ]);
            }

            $import->update([
                'success_rows' => $success,
                'error_rows' => $error,
                'status' => BomImportStatus::Parsed->value,
            ]);

            return $import;
        });
    }

    /**
     * 确认导入：按物料类型分组写入分表，未匹配料号自动建档（待审核）
     */
    public function confirm(int $importId): BomHeader
    {
        Log::info('确认 BOM 导入', ['user_id' => Auth::id(), 'import_id' => $importId]);

        return DB::transaction(function () use ($importId) {
            $import = BomImport::with(['rows', 'product'])->findOrFail($importId);

            if (! in_array($import->status, [BomImportStatus::Parsed->value, BomImportStatus::Imported->value], true)) {
                throw new \DomainException("当前导入状态 {$import->status} 不允许确认");
            }

            $product = $import->product ?: Material::findOrFail($import->product_material_id);

            $bomCode = 'BOM-' . $product->material_code . '-V1.0';
            if (BomHeader::where('bom_code', $bomCode)->exists()) {
                throw new \DomainException("该产品的 BOM 已存在：{$bomCode}，请走版本升级流程");
            }

            $bom = BomHeader::create([
                'bom_code' => $bomCode,
                'product_material_id' => $product->id,
                'version' => 'V1.0',
                'status' => BomStatus::Draft->value,
                'readiness' => 'unknown',
                'created_by' => Auth::id() ?? 0,
            ]);

            $rowsByType = [];
            $imported = 0;

            foreach ($import->rows as $row) {
                $type = $row->material_type ?: 'electronic';
                if (! MaterialTypeRegistry::has($type)) {
                    $type = 'electronic';
                }

                $materialId = $row->matched_material_id;
                if (! $materialId) {
                    $material = $this->createMaterialFromRow($row, $type);
                    $materialId = $material->id;
                    $row->update([
                        'matched_material_id' => $material->id,
                        'action' => 'import',
                        'match_status' => BomMatchStatus::Manual->value,
                        'new_material_request_id' => $material->id,
                        'error_message' => "已自动建档：{$material->material_code}（待审核）",
                    ]);
                }

                $payload = (array) ($row->raw_payload ?? []);
                $rowsByType[$type][] = array_merge(
                    $this->lineData($type, $payload, $import->source_tool),
                    [
                        'material_id' => $materialId,
                        'qty' => (float) ($row->raw_qty ?: 1),
                        'unit' => $payload['unit'] ?? 'PCS',
                        'remark' => $payload['remark'] ?? null,
                    ]
                );
                $imported++;
            }

            $this->structure->replaceAll($bom, $rowsByType);

            $import->update([
                'status' => BomImportStatus::Imported->value,
                'success_rows' => $imported,
                'error_rows' => 0,
            ]);

            return $bom->refresh();
        });
    }

    /**
     * BOM 审核：draft → approved，并自动做一次齐套检查（需求 4）
     */
    public function approve(int $bomId): BomHeader
    {
        Log::info('BOM 审核通过', ['user_id' => Auth::id(), 'bom_id' => $bomId]);

        $bom = DB::transaction(function () use ($bomId) {
            $bom = BomHeader::findOrFail($bomId);

            if ($bom->status !== BomStatus::Draft->value) {
                throw new \DomainException("BOM 状态为 {$bom->status}，只有 draft 状态可以审核");
            }

            $bom->update([
                'status' => BomStatus::Approved->value,
                'approved_by' => Auth::id() ?? 0,
                'approved_at' => now(),
            ]);

            return $bom;
        });

        // 齐套检查不阻断审批：查库存、仓库自动补建库存卡、通知相关岗位
        try {
            $this->readiness->check($bom->refresh(), 'approve');
        } catch (\Throwable $e) {
            Log::warning('BOM 审核后齐套检查失败', ['bom_id' => $bom->id, 'error' => $e->getMessage()]);
        }

        return $bom->refresh();
    }

    /**
     * 单行为未匹配料号手工建档（保留旧入口）
     */
    public function createNewMaterialRequest(int $rowId, ?string $categoryCode = null): BomImportRow
    {
        Log::info('新料号建档', ['user_id' => Auth::id(), 'row_id' => $rowId, 'category_code' => $categoryCode]);

        return DB::transaction(function () use ($rowId, $categoryCode) {
            $row = BomImportRow::findOrFail($rowId);

            if ($row->new_material_request_id && $row->matched_material_id) {
                return $row;
            }

            $type = $row->material_type ?: MaterialTypeRegistry::forCategory($categoryCode);
            if ($categoryCode && MaterialTypeRegistry::forCategory($categoryCode) !== $type) {
                $type = MaterialTypeRegistry::forCategory($categoryCode);
            }

            $material = $this->createMaterialFromRow($row, $type, $categoryCode);

            $row->update([
                'matched_material_id' => $material->id,
                'action' => 'import',
                'match_status' => BomMatchStatus::Manual->value,
                'new_material_request_id' => $material->id,
                'error_message' => "新料号已建档：{$material->material_code}（待审核）",
            ]);

            return $row;
        });
    }

    /* --------------------------- 内部方法 --------------------------- */

    private function createMaterialFromRow(BomImportRow $row, string $type, ?string $categoryCode = null): Material
    {
        $payload = (array) ($row->raw_payload ?? []);
        $category = $categoryCode
            ?: ($this->classifier->categoryFromText((string) ($payload['category'] ?? '')) ?? null)
            ?: (MaterialTypeRegistry::categoriesFor($type)[0] ?? 'EL');

        // 类型与大类必须一致
        if (MaterialTypeRegistry::forCategory($category) !== $type) {
            $category = MaterialTypeRegistry::categoriesFor($type)[0] ?? 'EL';
        }

        $material = $this->materials->create([
            'category_code' => $category,
            'material_type' => $type,
            'name' => $row->raw_name ?: ($row->raw_mpn ?: '待确认物料'),
            'spec' => $row->raw_spec ?: ($row->raw_mpn ?: ''),
            'unit' => $payload['unit'] ?? 'PCS',
            'attributes' => $this->attributesFor($type, $payload),
            'remark' => 'BOM 导入自动建档',
        ], true);

        if (! empty($row->raw_mpn)) {
            MaterialMpn::create([
                'material_id' => $material->id,
                'mpn' => $row->raw_mpn,
                'manufacturer' => $row->raw_manufacturer,
                'is_primary' => 1,
                'is_alternative' => 0,
                'approved_by' => 'pending',
            ]);
        }

        return $material;
    }

    /** 导入字段 → 类型属性字段 */
    private function attributesFor(string $type, array $payload): array
    {
        $map = match ($type) {
            'electronic' => [
                'mpn' => 'mpn', 'manufacturer' => 'manufacturer', 'footprint' => 'footprint',
                'value' => 'name', 'mount_type' => 'mount_type', 'datasheet' => 'datasheet',
                'tolerance' => 'tolerance', 'supplier_part_no' => 'supplier',
            ],
            'structural' => [
                'drawing_no' => 'drawing_no', 'revision' => 'revision', 'material' => 'material',
                'surface' => 'surface', 'process' => 'process', 'weight_g' => 'weight',
                'dimensions' => 'dimensions', 'tolerance' => 'tolerance',
            ],
            'pcb' => [
                'board_size' => 'dimensions', 'layers' => 'layers', 'surface_finish' => 'surface',
            ],
            'packaging' => [
                'material' => 'material', 'dimensions' => 'dimensions', 'print_content' => 'print_content',
            ],
            'consumable' => [
                'brand' => 'manufacturer', 'model' => 'name',
            ],
            'assembly' => [
                'model' => 'name',
            ],
            default => [],
        };

        $attributes = [];
        foreach ($map as $attributeKey => $payloadKey) {
            if (! empty($payload[$payloadKey])) {
                $value = $payload[$payloadKey];
                if (in_array($attributeKey, ['layers'], true) && is_numeric($value)) {
                    $value = (int) $value;
                }
                if (in_array($attributeKey, ['weight_g'], true) && is_numeric($value)) {
                    $value = (float) $value;
                }
                $attributes[$attributeKey] = $value;
            }
        }

        return $attributes;
    }

    /** 导入字段 → BOM 明细行字段 */
    private function lineData(string $type, array $payload, ?string $tool = null): array
    {
        return match ($type) {
            'electronic' => array_filter([
                'designator' => $payload['designator'] ?? null,
                'side' => $payload['side'] ?? null,
                'mount_type' => $payload['mount_type'] ?? null,
                'source_tool' => $tool,
            ], fn ($v) => $v !== null && $v !== ''),
            'structural' => array_filter([
                'assemble_position' => $payload['assemble_position'] ?? null,
                'drawing_rev' => $payload['revision'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'pcb' => array_filter([
                'panel_position' => $payload['panel_position'] ?? null,
                'panel_qty' => isset($payload['panel_qty']) && is_numeric($payload['panel_qty']) ? (int) $payload['panel_qty'] : null,
            ], fn ($v) => $v !== null && $v !== ''),
            'packaging' => array_filter([
                'pack_level' => $payload['pack_level'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'consumable' => array_filter([
                'process_step' => $payload['process_step'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'assembly' => array_filter([
                'sub_bom_code' => $payload['sub_bom_code'] ?? null,
                'assemble_step' => $payload['assemble_step'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            default => [],
        };
    }

    /** 料号匹配：内部编码 → MPN → 图号 → 名称+规格 */
    private function matchMaterial(array $payload, string $categoryCode): array
    {
        if (! empty($payload['material_code'])) {
            $material = Material::withoutGlobalScopes()
                ->where('material_code', trim($payload['material_code']))
                ->first();
            if ($material) {
                return [BomMatchStatus::Matched->value, $material->id, '按物料编码匹配'];
            }
        }

        if (! empty($payload['mpn'])) {
            $query = MaterialMpn::withoutGlobalScopes()
                ->whereRaw('LOWER(mpn) = ?', [mb_strtolower(trim($payload['mpn']))]);

            if (! empty($payload['manufacturer'])) {
                $query->whereRaw('LOWER(manufacturer) = ?', [mb_strtolower(trim($payload['manufacturer']))]);
            }

            $matches = $query->get();
            if ($matches->count() === 1) {
                return [BomMatchStatus::Matched->value, $matches->first()->material_id, '按 MPN 匹配'];
            }
            if ($matches->count() > 1) {
                return [BomMatchStatus::Multiple->value, null, '匹配到多个物料，请人工选择'];
            }
        }

        if (! empty($payload['drawing_no'])) {
            $rows = DB::table('material_structural as s')
                ->join('materials as m', 'm.id', '=', 's.material_id')
                ->where('s.drawing_no', trim($payload['drawing_no']))
                ->pluck('s.material_id');

            if ($rows->count() === 1) {
                return [BomMatchStatus::Matched->value, (int) $rows->first(), '按图号匹配'];
            }
            if ($rows->count() > 1) {
                return [BomMatchStatus::Multiple->value, null, '图号匹配到多个物料，请人工选择'];
            }
        }

        if (! empty($payload['name'])) {
            $query = Material::withoutGlobalScopes()->where('name', trim($payload['name']));
            if (! empty($payload['spec'])) {
                $query->where('spec', trim($payload['spec']));
            }
            $matches = $query->limit(3)->get();
            if ($matches->count() === 1) {
                return [BomMatchStatus::Matched->value, $matches->first()->id, '按名称/规格匹配'];
            }
        }

        return [BomMatchStatus::Unmatched->value, null, '无匹配物料，确认导入时自动建档（待审核）'];
    }

    private function clean(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function toNumber(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 1.0;
        }

        return (float) preg_replace('/[^0-9.\-]/', '', (string) $value);
    }
}
