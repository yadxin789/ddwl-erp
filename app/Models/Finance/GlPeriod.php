<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Model;

/**
 * 会计期间：open 可记账，closed 已结账（损益已结转）。
 */
class GlPeriod extends Model
{
    protected $fillable = ['year', 'month', 'status', 'closed_at', 'closed_by'];

    protected $casts = ['closed_at' => 'datetime'];

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function label(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
    }
}
