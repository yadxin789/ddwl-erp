<?php

namespace App\Models\Bom;

use App\Models\Organization\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 报价单审批事件（时间线）。
 */
class BomQuotationEvent extends Model
{
    protected $table = 'bom_quotation_events';

    public $timestamps = false;

    protected $fillable = ['bom_quotation_id', 'action', 'comment', 'actor_id', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public const LABELS = [
        'created' => '创建',
        'updated' => '修改',
        'submitted' => '提交审批',
        'approved' => '批准',
        'rejected' => '驳回',
        'sent' => '发送客户',
        'accepted' => '客户接受',
        'void' => '作废',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function actionLabel(): string
    {
        return self::LABELS[$this->action] ?? $this->action;
    }
}
