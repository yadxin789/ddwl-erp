<?php

namespace App\Models\Bom;

use App\Models\Organization\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ECN 工程变更单（BOM 变更中心）。
 */
class BomEcn extends Model
{
    protected $table = 'bom_ecns';

    public const STATUSES = [
        'draft' => '草稿',
        'submitted' => '待审批',
        'approved' => '已批准',
        'rejected' => '已驳回',
        'applied' => '已生效',
        'closed' => '已关闭',
    ];

    public const CHANGE_TYPES = [
        'design' => '设计变更',
        'material' => '物料替换',
        'process' => '工艺变更',
        'quantity' => '用量调整',
    ];

    public const ACTIONS = [
        'add' => '新增行',
        'update' => '修改用量',
        'remove' => '删除行',
    ];

    protected $fillable = [
        'ecn_no', 'bom_header_id', 'title', 'change_type', 'status', 'reason', 'impact',
        'effective_date', 'items', 'requested_by', 'approved_by', 'approved_at', 'applied_at',
    ];

    protected $casts = [
        'items' => 'array',
        'effective_date' => 'date',
        'approved_at' => 'datetime',
        'applied_at' => 'datetime',
    ];

    public function bom(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(BomEcnEvent::class, 'bom_ecn_id')->orderBy('id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function typeLabel(): string
    {
        return self::CHANGE_TYPES[$this->change_type] ?? $this->change_type;
    }
}
