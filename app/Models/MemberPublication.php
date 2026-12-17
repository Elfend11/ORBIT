<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberPublication extends Model
{
    protected $fillable = [
        'member_id',
        'is_published',
        'public_bio',
        'consented_at',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'consented_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
