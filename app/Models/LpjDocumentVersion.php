<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class LpjDocumentVersion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'lpj_document_id',
        'revision_number',
        'original_filename',
        'file_path',
        'file_type',
        'file_size',
        'uploaded_by',
        'revision_reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'revision_number' => 'integer',
            'file_size' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new RuntimeException('Versi file LPJ bersifat immutable dan tidak dapat diubah.');
        });

        static::deleting(function () {
            throw new RuntimeException('Versi file LPJ bersifat immutable dan tidak dapat dihapus.');
        });
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(LpjDocument::class, 'lpj_document_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'uploaded_by');
    }
}
