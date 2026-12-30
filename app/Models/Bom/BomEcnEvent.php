<?php

namespace App\Models\Bom;

use App\Models\Organization\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ECN 变更时间线事件。
 */
class BomEcnEvent extends Model
{
    protected $table = 'bom_ecn_events';

    public $timestamps = false;

    protected $fillable = ['bom_ecn_id', 'action', 'comment', 'actor_id', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public const LABELS = [
        'created' => '创建',
        'submitted' => '提交审批',
        'approved' => '批准',
        'rejected' => '驳回',
        'applied' => '应用到 BOM',
        'closed' => '关闭',
        'commented' => '备注',
    ];

    public function ecn(): BelongsTo
    {
        return $this->belongsTo(BomEcn::class, 'bom_ecn_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function actionLabel(): string
    {
        return self::LABELS[$this->action] ?? $this->action;
    }
}
