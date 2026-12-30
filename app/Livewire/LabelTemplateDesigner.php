<?php

namespace App\Livewire;

use App\Models\Bom\LabelTemplate;
use App\Models\MasterData\Material;
use App\Support\Barcode39;
use App\Support\QrCode;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 标签模板设计器（Livewire）：改参数实时预览，保存为可复用模板。
 */
#[Layout('layouts.admin')]
#[Title('标签模板设计器')]
class LabelTemplateDesigner extends Component
{
    public ?int $templateId = null;

    public string $name = '默认物料标签';
    public float $widthMm = 50;
    public float $heightMm = 30;
    public int $perRow = 3;
    public bool $showName = true;
    public bool $showSpec = true;
    public bool $showUnit = true;
    public bool $showDate = true;
    public bool $showLot = false;
    public string $codeType = 'code39';
    public string $qrContent = '{{code}}';
    public int $fontSize = 9;

    public ?string $flash = null;
    public ?string $error = null;

    public function mount(): void
    {
        $raw = request()->route('template');
        $template = $raw instanceof LabelTemplate ? $raw : ($raw ? LabelTemplate::find((int) $raw) : null);

        if ($template && $template->exists) {
            $this->templateId = $template->id;
            $this->name = $template->name;
            $this->widthMm = (float) $template->width_mm;
            $this->heightMm = (float) $template->height_mm;
            $this->perRow = (int) $template->per_row;
            $this->showName = (bool) $template->show_name;
            $this->showSpec = (bool) $template->show_spec;
            $this->showUnit = (bool) $template->show_unit;
            $this->showDate = (bool) $template->show_date;
            $this->showLot = (bool) $template->show_lot;
            $this->codeType = (string) $template->code_type;
            $this->qrContent = (string) $template->qr_content;
            $this->fontSize = (int) $template->font_size;
        }
    }

    public function save(): void
    {
        $this->error = null;
        $this->flash = null;

        $data = $this->validate([
            'name' => 'required|string|max:64',
            'widthMm' => 'numeric|min:20|max:120',
            'heightMm' => 'numeric|min:15|max:120',
            'perRow' => 'integer|min:1|max:6',
            'fontSize' => 'integer|min:7|max:16',
            'codeType' => 'required|in:code39,qr,both',
            'qrContent' => 'required|string|max:191',
        ]);

        $payload = [
            'name' => $data['name'],
            'width_mm' => $this->widthMm,
            'height_mm' => $this->heightMm,
            'per_row' => $this->perRow,
            'show_name' => $this->showName,
            'show_spec' => $this->showSpec,
            'show_unit' => $this->showUnit,
            'show_date' => $this->showDate,
            'show_lot' => $this->showLot,
            'code_type' => $this->codeType,
            'qr_content' => $this->qrContent,
            'font_size' => $this->fontSize,
        ];

        if ($this->templateId) {
            $template = LabelTemplate::find($this->templateId);
            if (! $template) {
                $this->error = '模板不存在';

                return;
            }
            $template->update($payload);
        } else {
            $template = LabelTemplate::create($payload + [
                'is_default' => LabelTemplate::count() === 0,
                'created_by' => auth()->id(),
            ]);
            $this->templateId = $template->id;
        }

        $this->flash = '模板已保存：'.$template->name;
    }

    public function setDefault(): void
    {
        if (! $this->templateId) {
            $this->error = '请先保存模板';

            return;
        }
        LabelTemplate::where('is_default', true)->update(['is_default' => false]);
        LabelTemplate::where('id', $this->templateId)->update(['is_default' => true]);
        $this->flash = '已设为默认模板';
    }

    public function destroy(): void
    {
        if (! $this->templateId) {
            return;
        }
        LabelTemplate::where('id', $this->templateId)->delete();
        $this->templateId = null;
        $this->flash = '模板已删除，可继续编辑并另存新模板';
    }

    public function resetNew(): void
    {
        $this->reset(['templateId', 'name', 'widthMm', 'heightMm', 'perRow', 'showName', 'showSpec',
            'showUnit', 'showDate', 'showLot', 'codeType', 'qrContent', 'fontSize', 'flash', 'error']);
        $this->name = '新标签模板';
        $this->widthMm = 50;
        $this->heightMm = 30;
        $this->perRow = 3;
        $this->showName = true;
        $this->showSpec = true;
        $this->showUnit = true;
        $this->showDate = true;
        $this->codeType = 'code39';
        $this->qrContent = '{{code}}';
        $this->fontSize = 9;
    }

    public function render()
    {
        $samples = Material::where('status', 1)->orderBy('id')->limit($this->perRow)->get(['id', 'material_code', 'name', 'spec', 'unit']);

        $previews = [];
        foreach ($samples as $material) {
            $vars = [
                'code' => $material->material_code,
                'name' => $material->name,
                'spec' => (string) $material->spec,
                'date' => now()->format('Y-m-d'),
                'lot' => 'LOT-DEMO',
            ];
            $previews[] = [
                'material' => $material,
                'code39' => in_array($this->codeType, ['code39', 'both'], true) ? Barcode39::svg($material->material_code, 40, 1.4) : null,
                'qr' => in_array($this->codeType, ['qr', 'both'], true) ? QrCode::svg($this->qrText($vars), 84) : null,
            ];
        }

        return view('livewire.label-template-designer', [
            'templates' => LabelTemplate::orderByDesc('is_default')->orderBy('id')->get(),
            'previews' => $previews,
        ]);
    }

    private function qrText(array $vars): string
    {
        $text = $this->qrContent ?: '{{code}}';
        foreach ($vars as $key => $value) {
            $text = str_replace('{{'.$key.'}}', (string) $value, $text);
        }

        return $text;
    }
}
