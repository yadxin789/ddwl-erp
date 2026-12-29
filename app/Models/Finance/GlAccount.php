<?php

namespace App\Models\Finance;

use Illuminate\Database\Eloquent\Model;

/**
 * 会计科目（总账）。
 */
class GlAccount extends Model
{
    protected $fillable = ['code', 'name', 'category', 'direction', 'parent_code', 'is_active', 'remark'];

    protected $casts = ['is_active' => 'boolean'];

    public const CATEGORIES = [
        'asset' => '资产',
        'liability' => '负债',
        'equity' => '所有者权益',
        'income' => '收入',
        'expense' => '成本费用',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    /** 损益类科目（期末结转范围） */
    public function scopeProfitLoss($query)
    {
        return $query->whereIn('category', ['income', 'expense']);
    }
}
