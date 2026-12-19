<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrganizationProfile extends Model
{
    protected $fillable = [
        'name',
        'tagline',
        'description',
        'vision',
        'mission',
        'logo_path',
        'email',
        'phone',
        'address',
        'draft_payload',
        'draft_logo_path',
        'is_published',
        'published_at',
        'published_by',
        'updated_by',
    ];

    protected $hidden = [
        'draft_payload',
    ];

    protected function casts(): array
    {
        return [
            'draft_payload' => 'array',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'published_by');
    }
}
