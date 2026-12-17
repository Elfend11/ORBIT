<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Member extends Model
{
    protected $fillable = [
        'nim',
        'full_name',
        'email',
        'phone',
        'photo_path',
        'generation',
        'division_id',
        'position_id',
        'full_bio',
        'status',
    ];

    protected function casts(): array
    {
        return ['generation' => 'integer'];
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function publication(): HasOne
    {
        return $this->hasOne(MemberPublication::class);
    }

    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_members')->withTimestamps();
    }

    public function activities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class, 'activity_responsibles')
            ->withPivot('role_in_activity')
            ->withTimestamps();
    }
}
