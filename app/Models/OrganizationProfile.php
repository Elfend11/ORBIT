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
        'updated_by',
    ];

    public function updater(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }
}
