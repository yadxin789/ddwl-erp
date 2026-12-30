<?php

namespace App\Services;

use App\Models\Bom\BomHeader;
use App\Models\Bom\BomProjectTemplate;
use App\Models\MasterData\Material;
use App\Support\MaterialTypeRegistry;
use Illuminate\Support\Facades\DB;

/**
 * BOM 项目模板：把成熟 BOM 沉淀成可复用模板，并按模板快速开新 BOM。
 */
class BomProjectTemplateService
{
    public function __construct(
        protected BomSnapshotService $snapshots,
        protected BomStructureService $structure
    ) {
    }

    public function nextCode(string $prefix = 'BT'): string
    {
        $n = BomProjectTemplate::count() + 1;
        do {
            $code = $prefix.'-'.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
            $n++;
        } while (BomProjectTemplate::where('code', $code)->exists());

        return $code;
    }

    /** 从现有 BOM 抽取模板 */
    public function fromBom(BomHeader $bom, array $data, ?int $userId = null): BomProjectTemplate
    {
        $items = [];
        foreach ($this->snapshots->payload($bom) as $row) {
            $items[] = [
                'type' => $row['type'],
                'material_id' => $row['material_id'],
                'material_code' => $row['material_code'],
                'material_name' => $row['material_name'],
                'qty' => $row['qty'],
                'unit' => $row['unit'],
                'loss_rate' => $row['loss_rate'],
            ];
        }

        return BomProjectTemplate::create([
            'code' => $data['code'] ?? $this->nextCode(),
            'name' => $data['name'],
            'product_category' => $data['product_category'] ?? null,
            'description' => $data['description'] ?? null,
            'items' => $items,
            'item_count' => count($items),
            'is_active' => true,
            'created_by' => $userId ?? auth()->id(),
        ]);
    }

    /**
     * 按模板创建一条新 BOM（草稿），逐行写入对应分表。
     *
     * @return array{bom: BomHeader, applied: int, skipped: int}
     */
    public function applyToNewBom(BomProjectTemplate $template, array $data, ?int $userId = null): array
    {
        $product = Material::withoutGlobalScopes()->find((int) $data['product_material_id']);
        if (! $product) {
            throw new \DomainException('成品物料不存在');
        }

        $bom = BomHeader::create([
            'bom_code' => $data['bom_code'],
            'product_material_id' => $product->id,
            'version' => $data['version'] ?? 'V1',
            'status' => 'draft',
            'effective_date' => $data['effective_date'] ?? now()->toDateString(),
            'remark' => trim('模板 '.$template->code.' 生成　'.($data['remark'] ?? '')),
            'created_by' => $userId ?? auth()->id(),
        ]);

        $applied = 0;
        $skipped = 0;

        DB::transaction(function () use ($bom, $template, &$applied, &$skipped) {
            foreach ((array) $template->items as $item) {
                $type = (string) ($item['type'] ?? '');
                if (! MaterialTypeRegistry::has($type) || empty($item['material_id'])) {
                    $skipped++;

                    continue;
                }
                $material = Material::withoutGlobalScopes()->find((int) $item['material_id']);
                if (! $material) {
                    $skipped++;

                    continue;
                }
                $this->structure->addItem($bom, $type, [
                    'material_id' => $material->id,
                    'qty' => (float) ($item['qty'] ?? 1),
                    'unit' => $item['unit'] ?? $material->unit,
                    'loss_rate' => (float) ($item['loss_rate'] ?? 0),
                    'remark' => '模板带入',
                ]);
                $applied++;
            }
            $this->structure->syncLegacy($bom);
        });

        return ['bom' => $bom, 'applied' => $applied, 'skipped' => $skipped];
    }
}
