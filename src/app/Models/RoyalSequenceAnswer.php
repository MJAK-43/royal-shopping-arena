<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoyalSequenceAnswer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'sequence' => 'array',
            'correct_positions' => 'array',
            'perfect' => 'boolean',
        ];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
