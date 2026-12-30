<?php

namespace App\Models\Bom;

use App\Models\Organization\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * BOM 附件 / 图档（图纸、规格书、认证、其他）。
 */
class BomAttachment extends Model
{
    protected $table = 'bom_attachments';

    public const CATEGORIES = [
        'drawing' => '图纸',
        'spec' => '规格书',
        'cert' => '认证资料',
        'other' => '其他',
    ];

    protected $fillable = [
        'bom_header_id', 'bom_ecn_id', 'category', 'title', 'path',
        'original_name', 'mime', 'size', 'uploaded_by',
    ];

    public function bom(): BelongsTo
    {
        return $this->belongsTo(BomHeader::class, 'bom_header_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function humanSize(): string
    {
        $size = (int) $this->size;
        if ($size >= 1048576) {
            return round($size / 1048576, 1).' MB';
        }
        if ($size >= 1024) {
            return round($size / 1024, 1).' KB';
        }

        return $size.' B';
    }
}
