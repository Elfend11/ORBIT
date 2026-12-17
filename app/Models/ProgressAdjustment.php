<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgressAdjustment extends Model
{
    protected $fillable = [
        'work_program_id',
        'auto_progress_value',
        'adjusted_progress_value',
        'reason',
        'adjusted_by',
    ];

    protected function casts(): array
    {
        return [
            'auto_progress_value' => 'decimal:2',
            'adjusted_progress_value' => 'decimal:2',
        ];
    }

    public function workProgram(): BelongsTo
    {
        return $this->belongsTo(WorkProgram::class);
    }

    public function adjuster(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'adjusted_by');
    }
}
