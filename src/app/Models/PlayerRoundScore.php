<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one player brought to their team in a round of the Players mode. */
class PlayerRoundScore extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['cancelled' => 'boolean', 'points' => 'integer', 'transferred' => 'integer', 'position' => 'integer'];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function gameRound(): BelongsTo
    {
        return $this->belongsTo(GameRound::class);
    }
}
