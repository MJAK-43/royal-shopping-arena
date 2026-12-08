<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GameRound extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'completed_at' => 'datetime', 'is_final' => 'boolean', 'contender_team_ids' => 'array'];
    }

    public function gameSession(): BelongsTo
    {
        return $this->belongsTo(GameSession::class);
    }

    public function phases(): HasMany
    {
        return $this->hasMany(GamePhase::class);
    }

    public function auctionResult(): HasOne
    {
        return $this->hasOne(AuctionResult::class);
    }

    public function miniGameSession(): HasOne
    {
        return $this->hasOne(MiniGameSession::class);
    }
}
