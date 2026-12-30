<?php

namespace App\Services;

use App\Models\Bom\BomHeader;
use App\Models\Bom\BomQuotation;
use App\Models\Bom\BomQuotationEvent;

/**
 * 报价单审批流：编号、金额重算、状态机、事件时间线。
 */
class BomQuotationService
{
    public function __construct(protected BomQuoteService $quotes)
    {
    }

    public function nextNo(): string
    {
        $prefix = 'Q-'.now()->format('Ym').'-';
        $n = BomQuotation::where('quote_no', 'like', $prefix.'%')->count() + 1;

        do {
            $no = $prefix.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
            $n++;
        } while (BomQuotation::where('quote_no', $no)->exists());

        return $no;
    }

    public function create(BomHeader $bom, array $data, ?int $userId = null): BomQuotation
    {
        $qty = (float) ($data['qty'] ?? 1);
        $price = (float) ($data['unit_price'] ?? 0);
        $tax = (float) ($data['tax_rate'] ?? 0.13);

        $quotation = BomQuotation::create([
            'quote_no' => $this->nextNo(),
            'bom_header_id' => $bom->id,
            'customer_name' => $data['customer_name'] ?? null,
            'qty' => $qty,
            'unit_price' => $price,
            'tax_rate' => $tax,
            'total_amount' => round($qty * $price * (1 + $tax), 2),
            'currency' => 'CNY',
            'valid_until' => $data['valid_until'] ?? now()->addDays(30)->toDateString(),
            'status' => 'draft',
            'note' => $data['note'] ?? null,
            'created_by' => $userId ?? auth()->id(),
        ]);

        $this->log($quotation, 'created', '创建报价单', $userId);

        return $quotation;
    }

    public function update(BomQuotation $quotation, array $data, ?int $userId = null): BomQuotation
    {
        $this->assertStatus($quotation, ['draft', 'rejected']);

        $qty = (float) ($data['qty'] ?? $quotation->qty);
        $price = (float) ($data['unit_price'] ?? $quotation->unit_price);
        $tax = (float) ($data['tax_rate'] ?? $quotation->tax_rate);

        $quotation->update([
            'customer_name' => $data['customer_name'] ?? $quotation->customer_name,
            'qty' => $qty,
            'unit_price' => $price,
            'tax_rate' => $tax,
            'total_amount' => round($qty * $price * (1 + $tax), 2),
            'valid_until' => $data['valid_until'] ?? $quotation->valid_until,
            'note' => $data['note'] ?? $quotation->note,
        ]);

        $this->log($quotation, 'updated', '修改报价要素', $userId);

        return $quotation;
    }

    public function submit(BomQuotation $quotation, ?int $userId = null): BomQuotation
    {
        $this->assertStatus($quotation, ['draft', 'rejected']);
        $quotation->update(['status' => 'submitted', 'submitted_at' => now()]);
        $this->log($quotation, 'submitted', '提交审批', $userId);

        return $quotation;
    }

    public function approve(BomQuotation $quotation, ?int $userId = null, ?string $comment = null): BomQuotation
    {
        $this->assertStatus($quotation, ['submitted']);
        $quotation->update([
            'status' => 'approved',
            'approved_by' => $userId ?? auth()->id(),
            'approved_at' => now(),
        ]);
        $this->log($quotation, 'approved', $comment, $userId);

        return $quotation;
    }

    public function reject(BomQuotation $quotation, ?int $userId = null, ?string $comment = null): BomQuotation
    {
        $this->assertStatus($quotation, ['submitted']);
        $quotation->update(['status' => 'rejected']);
        $this->log($quotation, 'rejected', $comment, $userId);

        return $quotation;
    }

    public function send(BomQuotation $quotation, ?int $userId = null): BomQuotation
    {
        $this->assertStatus($quotation, ['approved']);
        $quotation->update(['status' => 'sent']);
        $this->log($quotation, 'sent', '已发送客户', $userId);

        return $quotation;
    }

    public function accept(BomQuotation $quotation, ?int $userId = null): BomQuotation
    {
        $this->assertStatus($quotation, ['sent', 'approved']);
        $quotation->update(['status' => 'accepted']);
        $this->log($quotation, 'accepted', '客户接受报价', $userId);

        return $quotation;
    }

    public function void(BomQuotation $quotation, ?int $userId = null, ?string $comment = null): BomQuotation
    {
        $this->assertStatus($quotation, ['draft', 'submitted', 'approved', 'rejected', 'sent']);
        $quotation->update(['status' => 'void']);
        $this->log($quotation, 'void', $comment, $userId);

        return $quotation;
    }

    /** 命中阶梯价时给出建议单价（供编辑器预填） */
    public function suggestPrice(BomHeader $bom, float $qty, ?string $customer = null): ?float
    {
        $tier = $this->quotes->priceFor($bom, $qty, $customer);

        return $tier?->unit_price;
    }

    public function log(BomQuotation $quotation, string $action, ?string $comment = null, ?int $userId = null): BomQuotationEvent
    {
        return BomQuotationEvent::create([
            'bom_quotation_id' => $quotation->id,
            'action' => $action,
            'comment' => $comment,
            'actor_id' => $userId ?? auth()->id(),
            'created_at' => now(),
        ]);
    }

    private function assertStatus(BomQuotation $quotation, array $allowed): void
    {
        if (! in_array($quotation->status, $allowed, true)) {
            $labels = implode('/', array_map(fn ($s) => BomQuotation::STATUSES[$s] ?? $s, $allowed));
            throw new \DomainException("报价单当前状态为「{$quotation->statusLabel()}」，仅允许从 {$labels} 操作");
        }
    }
}
