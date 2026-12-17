<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublicContent extends Model
{
    protected $fillable = [
        'slug',
        'title',
        'content',
        'status',
        'updated_by',
    ];

    public function updater(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }
}
