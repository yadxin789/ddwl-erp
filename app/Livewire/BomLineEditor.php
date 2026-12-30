<?php

namespace App\Livewire;

use App\Models\Bom\BomHeader;
use App\Models\MasterData\Material;
use App\Services\BomStructureService;
use App\Support\MaterialTypeRegistry;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * BOM 明细行内编辑（Livewire）：单元格改完即存，无需整页提交。
 */
#[Layout('layouts.admin')]
#[Title('BOM 行内编辑')]
class BomLineEditor extends Component
{
    public BomHeader $bom;

    /** @var array<string, array<int, array>> type => rows */
    public array $groups = [];

    public array $new = [
        'type' => 'electronic',
        'material_code' => '',
        'qty' => 1,
        'unit' => '',
        'loss_rate' => 0,
        'remark' => '',
    ];

    public ?string $flash = null;
    public ?string $error = null;

    public function mount(BomHeader $bom): void
    {
        $this->bom = $bom->load('product');
        $this->reload();
    }

    public function reload(): void
    {
        $materials = Material::withoutGlobalScopes()
            ->whereIn('id', array_map(fn ($r) => (int) $r['material_id'], app(BomStructureService::class)->lines($this->bom->id)))
            ->get(['id', 'material_code', 'name', 'spec', 'unit'])
            ->keyBy('id');

        $groups = [];
        foreach (app(BomStructureService::class)->lines($this->bom->id) as $row) {
            $material = $materials->get((int) $row['material_id']);
            $groups[$row['type']][] = [
                'id' => (int) $row['id'],
                'material_code' => $material->material_code ?? ('#'.$row['material_id']),
                'name' => $material->name ?? '(物料不存在)',
                'spec' => $material->spec ?? '',
                'qty' => (float) $row['qty'],
                'unit' => (string) ($row['unit'] ?? ''),
                'loss_rate' => (float) ($row['loss_rate'] ?? 0),
                'designator' => (string) ($row['designator'] ?? ''),
                'remark' => (string) ($row['remark'] ?? ''),
            ];
        }

        $this->groups = $groups;
    }

    public function saveCell(string $type, int $id, string $field, $value): void
    {
        $this->error = null;
        $this->flash = null;

        if (! $this->editable()) {
            $this->error = 'BOM 已审核，不能改明细；请先走 ECN 变更。';

            return;
        }
        if (! MaterialTypeRegistry::has($type)) {
            $this->error = '未知物料类型';

            return;
        }

        $table = MaterialTypeRegistry::bomTable($type);
        $allowed = ['qty', 'unit', 'loss_rate', 'designator', 'remark'];
        if (! in_array($field, $allowed, true)) {
            $this->error = '该字段不允许编辑';

            return;
        }

        if ($field === 'qty' && (! is_numeric($value) || (float) $value < 0)) {
            $this->error = '用量必须是非负数字';

            return;
        }
        if ($field === 'loss_rate' && (! is_numeric($value) || (float) $value < 0 || (float) $value > 100)) {
            $this->error = '损耗率需在 0~100 之间';

            return;
        }

        $payload = [$field => $field === 'qty' || $field === 'loss_rate' ? (float) $value : (string) $value];

        $updated = \DB::table($table)
            ->where('bom_header_id', $this->bom->id)
            ->where('id', $id)
            ->update($payload + ['updated_at' => now()]);

        if (! $updated) {
            $this->error = '行不存在或未变更';

            return;
        }

        app(BomStructureService::class)->syncLegacy($this->bom);
        $this->flash = '已保存：'.($field === 'qty' ? '用量' : ($field === 'loss_rate' ? '损耗率' : $field));
        $this->reload();
    }

    public function deleteRow(string $type, int $id): void
    {
        $this->error = null;
        if (! $this->editable()) {
            $this->error = 'BOM 已审核，不能删除明细。';

            return;
        }
        if (! MaterialTypeRegistry::has($type)) {
            return;
        }

        app(BomStructureService::class)->removeItem($this->bom, $type, $id);
        $this->flash = '行已删除';
        $this->reload();
    }

    public function addRow(): void
    {
        $this->error = null;
        $this->flash = null;

        if (! $this->editable()) {
            $this->error = 'BOM 已审核，不能新增明细。';

            return;
        }

        $material = Material::where('material_code', trim((string) $this->new['material_code']))->first();
        if (! $material) {
            $this->error = '物料编码不存在，请先在物料主数据建档';

            return;
        }
        if (! MaterialTypeRegistry::has((string) $this->new['type'])) {
            $this->error = '未知物料类型';

            return;
        }
        if (! is_numeric($this->new['qty']) || (float) $this->new['qty'] <= 0) {
            $this->error = '用量需大于 0';

            return;
        }

        try {
            app(BomStructureService::class)->addItem($this->bom, (string) $this->new['type'], [
                'material_id' => $material->id,
                'qty' => (float) $this->new['qty'],
                'unit' => $this->new['unit'] ?: $material->unit,
                'loss_rate' => (float) ($this->new['loss_rate'] ?? 0),
                'remark' => $this->new['remark'] ?: null,
            ]);
        } catch (\DomainException|\InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->flash = '已新增：'.$material->material_code;
        $this->new = ['type' => $this->new['type'], 'material_code' => '', 'qty' => 1, 'unit' => '', 'loss_rate' => 0, 'remark' => ''];
        $this->reload();
    }

    public function render()
    {
        return view('livewire.bom-line-editor', [
            'types' => MaterialTypeRegistry::ordered(),
            'total' => array_sum(array_map(fn ($rows) => count($rows), $this->groups)),
        ]);
    }

    private function editable(): bool
    {
        return $this->bom->status === 'draft';
    }
}
