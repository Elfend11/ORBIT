<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LpjCommitteeMember extends Model
{
    protected $fillable = ['lpj_extraction_id', 'member_name', 'role_name'];

    public function extraction(): BelongsTo
    {
        return $this->belongsTo(LpjExtraction::class, 'lpj_extraction_id');
    }
}
