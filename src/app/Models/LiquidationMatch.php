<?php

namespace App\Models;

use App\Enums\LiquidationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LiquidationMatch extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => LiquidationStatus::class,
            'tie_break' => 'array',
            'runtime_state' => 'array',
            'started_at' => 'datetime',
            'resolved_at' => 'datetime',
            'assets_transferred_at' => 'datetime',
        ];
    }

    public function questions(): HasMany
    {
        return $this->hasMany(LiquidationQuestion::class);
    }

    public function gameRound(): BelongsTo
    {
        return $this->belongsTo(GameRound::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(MiniGameType::class, 'mini_game_type_id');
    }

    public function selector(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'selector_team_id');
    }

    /** Players mode: the player designated first. */
    public function firstParticipant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'first_participant_id');
    }

    /** Players mode: the opponent that player chose. */
    public function secondParticipant(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'second_participant_id');
    }

    public function firstTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'first_team_id');
    }

    public function secondTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'second_team_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_team_id');
    }

    public function loser(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'loser_team_id');
    }
}
