<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SurpriseEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'reward_payload' => 'array',
            'tie_break' => 'array',
            'opened_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function gameSession(): BelongsTo
    {
        return $this->belongsTo(GameSession::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'recipient_team_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(SurpriseVote::class);
    }
}
