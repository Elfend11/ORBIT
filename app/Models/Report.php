<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    protected $fillable = [
        'title',
        'report_type',
        'format',
        'file_path',
        'parameters',
        'generated_by',
    ];

    protected function casts(): array
    {
        return ['parameters' => 'array'];
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'generated_by');
    }
}
