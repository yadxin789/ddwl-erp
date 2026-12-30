<?php

namespace App\Livewire;

use App\Models\Bom\BomHeader;
use App\Models\Bom\BomPriceTier;
use App\Services\BomQuoteService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 报价测算 + 阶梯价行内编辑（Livewire）：改参数即时重算，改单价即时落库。
 */
#[Layout('layouts.admin')]
#[Title('BOM 报价阶梯')]
class PriceTierEditor extends Component
{
    public BomHeader $bom;

    public float $laborMinutes = 0;
    public float $laborRate = 0;
    public float $overheadRate = 0.08;
    public float $scrapRate = 0.02;
    public float $margin = 0.25;

    public array $tiers = [];
    public array $newTier = [
        'tier_type' => 'qty',
        'customer_name' => '',
        'min_qty' => 1,
        'max_qty' => '',
        'unit_price' => '',
        'valid_from' => '',
        'valid_to' => '',
        'remark' => '',
    ];

    public ?string $flash = null;
    public ?string $error = null;

    public function mount(BomHeader $bom): void
    {
        $this->bom = $bom->load('product');
        $this->reloadTiers();
    }

    public function reloadTiers(): void
    {
        $this->tiers = app(BomQuoteService::class)->tiers($this->bom)
            ->map(fn (BomPriceTier $tier) => [
                'id' => $tier->id,
                'tier_type' => $tier->tier_type,
                'customer_name' => (string) $tier->customer_name,
                'min_qty' => $tier->min_qty,
                'max_qty' => $tier->max_qty,
                'unit_price' => $tier->unit_price,
                'valid_from' => $tier->valid_from?->toDateString() ?? '',
                'valid_to' => $tier->valid_to?->toDateString() ?? '',
            ])->all();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['laborMinutes', 'laborRate', 'overheadRate', 'scrapRate', 'margin'], true)) {
            $this->validate([
                'laborMinutes' => 'numeric|min:0',
                'laborRate' => 'numeric|min:0',
                'overheadRate' => 'numeric|min:0|max:1',
                'scrapRate' => 'numeric|min:0|max:1',
                'margin' => 'numeric|min:0|max:0.95',
            ]);
            $this->flash = null;
        }
    }

    public function updateTier(int $index, string $field, $value): void
    {
        $this->error = null;
        $this->flash = null;

        $tier = BomPriceTier::where('bom_header_id', $this->bom->id)->find($this->tiers[$index]['id'] ?? 0);
        if (! $tier) {
            $this->error = '阶梯价不存在';

            return;
        }

        $allowed = ['min_qty', 'max_qty', 'unit_price', 'customer_name'];
        if (! in_array($field, $allowed, true)) {
            return;
        }

        if (in_array($field, ['min_qty', 'max_qty', 'unit_price'], true)) {
            if ($value !== '' && (! is_numeric($value) || (float) $value < 0)) {
                $this->error = '请输入非负数字';

                return;
            }
            $tier->{$field} = $value === '' ? null : (float) $value;
        } else {
            $tier->{$field} = (string) $value;
        }

        if ($tier->max_qty !== null && $tier->max_qty < $tier->min_qty) {
            $this->error = '止量不能小于起订量';

            return;
        }

        $tier->save();
        $this->flash = '阶梯价已保存';
        $this->reloadTiers();
    }

    public function addTier(): void
    {
        $this->error = null;
        $this->flash = null;

        $data = $this->validate([
            'newTier.tier_type' => 'required|in:qty,customer',
            'newTier.min_qty' => 'required|numeric|min:0',
            'newTier.max_qty' => 'nullable|numeric|gte:newTier.min_qty',
            'newTier.unit_price' => 'required|numeric|min:0',
            'newTier.customer_name' => 'nullable|string|max:128',
            'newTier.valid_from' => 'nullable|date',
            'newTier.valid_to' => 'nullable|date|after_or_equal:newTier.valid_from',
        ]);

        BomPriceTier::create([
            'bom_header_id' => $this->bom->id,
            'tier_type' => $data['newTier']['tier_type'],
            'customer_name' => $data['newTier']['customer_name'] ?: null,
            'min_qty' => (float) $data['newTier']['min_qty'],
            'max_qty' => $data['newTier']['max_qty'] === '' ? null : (float) $data['newTier']['max_qty'],
            'unit_price' => (float) $data['newTier']['unit_price'],
            'currency' => 'CNY',
            'valid_from' => $data['newTier']['valid_from'] ?: null,
            'valid_to' => $data['newTier']['valid_to'] ?: null,
            'remark' => $this->newTier['remark'] ?: null,
        ]);

        $this->newTier = ['tier_type' => 'qty', 'customer_name' => '', 'min_qty' => 1, 'max_qty' => '', 'unit_price' => '', 'valid_from' => '', 'valid_to' => '', 'remark' => ''];
        $this->flash = '已新增阶梯价';
        $this->reloadTiers();
    }

    public function removeTier(int $index): void
    {
        $tier = BomPriceTier::where('bom_header_id', $this->bom->id)->find($this->tiers[$index]['id'] ?? 0);
        if ($tier) {
            $tier->delete();
            $this->flash = '阶梯价已删除';
        }
        $this->reloadTiers();
    }

    public function autoGenerate(): void
    {
        $quote = $this->quote();
        $count = 0;
        foreach (app(BomQuoteService::class)->suggestTiers($quote) as $tier) {
            BomPriceTier::create([
                'bom_header_id' => $this->bom->id,
                'tier_type' => 'qty',
                'min_qty' => $tier['min_qty'],
                'max_qty' => $tier['max_qty'],
                'unit_price' => $tier['unit_price'],
                'currency' => 'CNY',
                'remark' => '按成本自动生成（加成 '.$tier['markup'].'）',
            ]);
            $count++;
        }
        $this->flash = "已生成 {$count} 档建议阶梯价";
        $this->reloadTiers();
    }

    public function quote(): array
    {
        return app(BomQuoteService::class)->quote($this->bom, [
            'labor_minutes' => $this->laborMinutes,
            'labor_rate' => $this->laborRate,
            'overhead_rate' => $this->overheadRate,
            'scrap_rate' => $this->scrapRate,
            'margin' => $this->margin,
        ]);
    }

    public function render()
    {
        $quote = $this->quote();

        return view('livewire.price-tier-editor', [
            'quote' => $quote,
            'suggestions' => app(BomQuoteService::class)->suggestTiers($quote),
        ]);
    }
}
