<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use RuntimeException;

class LpjDocument extends Model
{
    protected $fillable = [
        'activity_id',
        'parent_document_id',
        'revision_number',
        'original_filename',
        'file_path',
        'file_type',
        'file_size',
        'verification_status',
        'rejection_reason',
        'rejected_at',
        'rejected_by',
        'reviewed_at',
        'reviewed_by',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'revision_number' => 'integer',
            'rejected_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (LpjDocument $document) {
            if ($document->getOriginal('verification_status') === 'verified') {
                throw new RuntimeException('Dokumen LPJ yang sudah terverifikasi bersifat immutable dan tidak dapat diubah.');
            }
        });

        static::deleting(function (LpjDocument $document) {
            if ($document->getOriginal('verification_status') === 'verified') {
                throw new RuntimeException('Dokumen LPJ yang sudah terverifikasi tidak dapat dihapus.');
            }

            if ($document->versions()->exists()) {
                throw new RuntimeException('Dokumen LPJ dan riwayat versinya tidak dapat dihapus melalui aplikasi.');
            }
        });
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'uploaded_by');
    }

    public function extraction(): HasOne
    {
        return $this->hasOne(LpjExtraction::class);
    }

    public function parentDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_document_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_document_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(LpjDocumentVersion::class)->orderBy('revision_number');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }

    public function rejector(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'rejected_by');
    }
}
