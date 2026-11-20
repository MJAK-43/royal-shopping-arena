<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamCardEffect extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'consumed_at' => 'datetime'];
    }

    public function activation(): BelongsTo
    {
        return $this->belongsTo(CardActivation::class, 'card_activation_id');
    }
}
