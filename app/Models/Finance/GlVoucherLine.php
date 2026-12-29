<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GlVoucherLine extends Model
{
    protected $fillable = [
        'gl_voucher_id', 'line_no', 'account_code', 'account_name',
        'debit', 'credit', 'memo', 'partner_type', 'partner_id',
    ];

    protected $casts = ['debit' => 'decimal:2', 'credit' => 'decimal:2'];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(GlVoucher::class, 'gl_voucher_id');
    }
}
