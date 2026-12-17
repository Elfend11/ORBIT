<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Position extends Model
{
    protected $fillable = ['name', 'level', 'description'];

    protected function casts(): array
    {
        return ['level' => 'integer'];
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }
}
