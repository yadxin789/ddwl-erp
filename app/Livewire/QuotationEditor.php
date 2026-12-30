<?php

namespace App\Livewire;

use App\Models\Bom\BomHeader;
use App\Models\Bom\BomQuotation;
use App\Services\BomQuoteService;
use App\Services\BomQuotationService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 报价单编辑器（Livewire）：选 BOM + 数量自动带阶梯价，成本/毛利/含税总额实时联动。
 */
#[Layout('layouts.admin')]
#[Title('报价单编辑')]
class QuotationEditor extends Component
{
    public ?int $quotationId = null;

    public ?int $bomId = null;
    public string $customerName = '';
    public float $qty = 1;
    public float $unitPrice = 0;
    public float $taxRate = 0.13;
    public string $validUntil = '';
    public string $note = '';

    public ?string $flash = null;
    public ?string $error = null;

    public function mount(): void
    {
        $raw = request()->route('quotation');
        $quotation = $raw instanceof BomQuotation ? $raw : ($raw ? BomQuotation::find((int) $raw) : null);

        if ($quotation && $quotation->exists) {
            $this->quotationId = $quotation->id;
            $this->bomId = $quotation->bom_header_id;
            $this->customerName = (string) $quotation->customer_name;
            $this->qty = (float) $quotation->qty;
            $this->unitPrice = (float) $quotation->unit_price;
            $this->taxRate = (float) $quotation->tax_rate;
            $this->validUntil = $quotation->valid_until?->toDateString() ?? '';
            $this->note = (string) $quotation->note;

            return;
        }

        $this->bomId = BomHeader::orderByDesc('id')->value('id');
        $this->validUntil = now()->addDays(30)->toDateString();
        $this->fillFromBom();
    }

    public function updatedBomId(): void
    {
        $this->fillFromBom();
    }

    /** 按所选 BOM 预填单价：优先命中阶梯价，否则用成本加成价 */
    public function fillFromBom(): void
    {
        $this->flash = null;
        if (! $this->bomId) {
            return;
        }
        $bom = BomHeader::find($this->bomId);
        if (! $bom) {
            return;
        }

        $tier = app(BomQuoteService::class)->priceFor($bom, (float) $this->qty, $this->customerName ?: null);
        if ($tier) {
            $this->unitPrice = (float) $tier->unit_price;
            $this->flash = '命中阶梯价：'.$tier->rangeLabel().' → '.number_format($tier->unit_price, 2);

            return;
        }

        $quote = app(BomQuoteService::class)->quote($bom, ['margin' => 0.25]);
        $this->unitPrice = (float) $quote['price'];
    }

    public function updatedQty(): void
    {
        $this->validate(['qty' => 'numeric|min:0.001']);
        $this->applyTierPrice();
    }

    public function applyTierPrice(): void
    {
        if (! $this->bomId) {
            return;
        }
        $bom = BomHeader::find($this->bomId);
        if (! $bom) {
            return;
        }

        $tier = app(BomQuoteService::class)->priceFor($bom, (float) $this->qty, $this->customerName ?: null);
        if ($tier) {
            $this->unitPrice = (float) $tier->unit_price;
            $this->flash = '命中阶梯价：'.$tier->rangeLabel().' → '.number_format($tier->unit_price, 2);
        } else {
            $quote = app(BomQuoteService::class)->quote($bom, ['margin' => 0.25]);
            if ($this->unitPrice <= 0) {
                $this->unitPrice = (float) $quote['price'];
            }
            $this->flash = null;
        }
    }

    public function saveDraft(): void
    {
        $this->error = null;
        $this->flash = null;

        $data = $this->validate([
            'bomId' => 'required|integer|exists:bom_headers,id',
            'qty' => 'required|numeric|min:0.001',
            'unitPrice' => 'required|numeric|min:0',
            'taxRate' => 'required|numeric|min:0|max:1',
            'customerName' => 'nullable|string|max:128',
            'validUntil' => 'nullable|date',
            'note' => 'nullable|string|max:255',
        ]);

        $payload = [
            'customer_name' => $this->customerName ?: null,
            'qty' => (float) $this->qty,
            'unit_price' => (float) $this->unitPrice,
            'tax_rate' => (float) $this->taxRate,
            'valid_until' => $this->validUntil ?: null,
            'note' => $this->note ?: null,
        ];

        $service = app(BomQuotationService::class);

        try {
            if ($this->quotationId) {
                $quotation = BomQuotation::findOrFail($this->quotationId);
                $service->update($quotation, $payload);
            } else {
                $bom = BomHeader::findOrFail((int) $this->bomId);
                $quotation = $service->create($bom, $payload);
                $this->quotationId = $quotation->id;
            }
        } catch (\DomainException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->flash = '已保存草稿：'.$quotation->quote_no;

        return;
    }

    public function submitForApproval()
    {
        $this->saveDraft();
        if ($this->error || ! $this->quotationId) {
            return null;
        }

        $quotation = BomQuotation::findOrFail($this->quotationId);
        try {
            app(BomQuotationService::class)->submit($quotation);
        } catch (\DomainException $e) {
            $this->error = $e->getMessage();

            return null;
        }

        return redirect()->route('quotations.show', $quotation)->with('success', '已提交审批：'.$quotation->quote_no);
    }

    public function render()
    {
        $boms = BomHeader::with('product')->orderByDesc('id')->limit(200)->get();
        $bom = $this->bomId ? $boms->firstWhere('id', $this->bomId) : null;
        $cost = 0.0;
        $tierHint = null;

        if ($bom) {
            $quote = app(BomQuoteService::class)->quote($bom, ['margin' => 0.25]);
            $cost = (float) $quote['cost'];
            $tier = app(BomQuoteService::class)->priceFor($bom, (float) $this->qty, $this->customerName ?: null);
            $tierHint = $tier ? $tier->rangeLabel().' → '.number_format($tier->unit_price, 2) : null;
        }

        $amount = round((float) $this->qty * (float) $this->unitPrice, 2);
        $tax = round($amount * (float) $this->taxRate, 2);
        $totalCost = $cost * (float) $this->qty;
        $margin = $amount > 0 ? round(1 - $totalCost / $amount, 4) : null;

        return view('livewire.quotation-editor', [
            'boms' => $boms,
            'bom' => $bom,
            'cost' => $cost,
            'tierHint' => $tierHint,
            'amount' => $amount,
            'tax' => $tax,
            'total' => round($amount + $tax, 2),
            'totalCost' => round($totalCost, 2),
            'margin' => $margin,
        ]);
    }
}
