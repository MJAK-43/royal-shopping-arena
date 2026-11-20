<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bid extends Model
{
    protected $guarded = [];

    protected $hidden = ['amount'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'locked_at' => 'datetime'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
