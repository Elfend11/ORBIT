<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LpjExtraction extends Model
{
    protected $fillable = [
        'lpj_document_id',
        'activity_title',
        'activity_date',
        'location',
        'responsible_person',
        'implementation_results',
        'obstacles',
        'solutions',
        'evaluation_recommendations',
        'raw_payload',
        'verified_by',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'raw_payload' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function lpjDocument(): BelongsTo
    {
        return $this->belongsTo(LpjDocument::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'verified_by');
    }

    public function committeeMembers(): HasMany
    {
        return $this->hasMany(LpjCommitteeMember::class);
    }

    public function financialItems(): HasMany
    {
        return $this->hasMany(LpjFinancialItem::class);
    }
}
