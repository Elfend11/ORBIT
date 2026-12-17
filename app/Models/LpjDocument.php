<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LpjDocument extends Model
{
    protected $fillable = [
        'activity_id',
        'original_filename',
        'file_path',
        'file_type',
        'file_size',
        'verification_status',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return ['file_size' => 'integer'];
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
}
