<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemoryGameAttempt extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'deck' => 'array',
            'matched_indices' => 'array',
            'pending_hide_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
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

    public function session(): BelongsTo
    {
        return $this->belongsTo(MiniGameSession::class, 'mini_game_session_id');
    }
}
