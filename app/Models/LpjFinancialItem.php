<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LpjFinancialItem extends Model
{
    protected $fillable = ['lpj_extraction_id', 'type', 'description', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function extraction(): BelongsTo
    {
        return $this->belongsTo(LpjExtraction::class, 'lpj_extraction_id');
    }
}
