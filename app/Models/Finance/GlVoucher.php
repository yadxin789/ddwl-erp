<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 记账凭证：借贷必须平衡才能过账；系统单据按 source_type+source_id 幂等补记。
 */
class GlVoucher extends Model
{
    protected $fillable = [
        'voucher_no', 'voucher_date', 'period_year', 'period_month',
        'source_type', 'source_id', 'memo', 'status',
        'total_debit', 'total_credit', 'created_by', 'posted_by', 'posted_at',
    ];

    protected $casts = [
        'voucher_date' => 'date',
        'posted_at' => 'datetime',
        'total_debit' => 'decimal:2',
        'total_credit' => 'decimal:2',
    ];

    public const SOURCES = [
        'manual' => '手工凭证',
        'opening' => '期初余额',
        'customer_invoice' => '销售发票',
        'supplier_bill' => '采购账单',
        'payment' => '收付款',
        'inventory_adjustment' => '库存调整',
        'transfer' => '库存调拨',
        'closing' => '期间损益结转',
        'year_end' => '年度结转',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(GlVoucherLine::class)->orderBy('line_no');
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source_type] ?? ($this->source_type ?: '手工凭证');
    }
}
