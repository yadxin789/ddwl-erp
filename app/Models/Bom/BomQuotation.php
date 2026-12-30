<?php

namespace App\Models\Bom;

use App\Models\Organization\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * BOM 报价单（含成本快照、毛利与审批状态）。
 */
class BomQuotation extends Model
{
    protected $table = 'bom_quotations';

    public const STATUSES = [
        'draft' => '草稿',
        'submitted' => '待审批',
        'approved' => '已批准',
        'rejected' => '已驳回',
        'sent' => '已发送客户',
        'accepted' => '客户接受',
        'void' => '已作废',
    ];

    protected $fillable = [
        'quote_no', 'bom_header_id', 'customer_name', 'qty', 'unit_price', 'tax_rate',
        'total_amount', 'currency', 'valid_until', 'status', 'note',
        'created_by', 'submitted_at', 'approved_by', 'approved_at',
    ];

    protected $casts = [
        'qty' => 'float',
        'unit_price' => 'float',
        'tax_rate' => 'float',
        'total_amount' => 'float',
        'valid_until' => 'date',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    public function bom(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(BomQuotationEvent::class, 'bom_quotation_id')->orderBy('id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadge(): string
    {
        return [
            'draft' => 'bg-secondary-subtle text-secondary',
            'submitted' => 'bg-warning-subtle text-warning',
            'approved' => 'bg-success-subtle text-success',
            'rejected' => 'bg-danger-subtle text-danger',
            'sent' => 'bg-info-subtle text-info',
            'accepted' => 'bg-primary-subtle text-primary',
            'void' => 'bg-dark-subtle text-dark',
        ][$this->status] ?? 'bg-light text-dark';
    }

    public function amountBeforeTax(): float
    {
        return round($this->qty * $this->unit_price, 2);
    }

    public function taxAmount(): float
    {
        return round($this->amountBeforeTax() * $this->tax_rate, 2);
    }

    /** 毛利：总额（未税） - 成本*数量 */
    public function margin(?float $unitCost = null): ?float
    {
        if ($unitCost === null) {
            return null;
        }
        $amount = $this->amountBeforeTax();
        if ($amount <= 0) {
            return null;
        }

        return round(1 - ($unitCost * $this->qty) / $amount, 4);
    }
}
