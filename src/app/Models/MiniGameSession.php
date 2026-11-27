<?php

namespace App\Models;

use App\Enums\MiniGameStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MiniGameSession extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => MiniGameStatus::class,
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'winner_tie_break' => 'array',
            'runtime_state' => 'array',
        ];
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_team_id');
    }

    public function gameRound(): BelongsTo
    {
        return $this->belongsTo(GameRound::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(MiniGameType::class, 'mini_game_type_id');
    }

    public function usages(): HasMany
    {
        return $this->hasMany(GameContentUsage::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(MiniGameTeamScore::class);
    }

    public function readiness(): HasMany
    {
        return $this->hasMany(MiniGameReadiness::class);
    }

    public function memoryAttempts(): HasMany
    {
        return $this->hasMany(MemoryGameAttempt::class);
    }

    public function wordAttempts(): HasMany
    {
        return $this->hasMany(WordGameAttempt::class);
    }

    public function secretCodeAttempts(): HasMany
    {
        return $this->hasMany(SecretCodeAttempt::class);
    }
}
