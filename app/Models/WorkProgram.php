<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkProgram extends Model
{
    protected $fillable = [
        'title',
        'description',
        'objective',
        'target',
        'division_id',
        'period_year',
        'start_date',
        'end_date',
        'status',
        'auto_progress',
        'final_progress',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'auto_progress' => 'decimal:2',
            'final_progress' => 'decimal:2',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function progressAdjustments(): HasMany
    {
        return $this->hasMany(ProgressAdjustment::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }
}
