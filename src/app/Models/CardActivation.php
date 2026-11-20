<?php

namespace App\Models;

use App\Enums\CardActivationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CardActivation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => CardActivationStatus::class, 'target_team_ids' => 'array', 'target_store_ids' => 'array', 'effect_payload' => 'array', 'reaction_deadline_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function instance(): BelongsTo
    {
        return $this->belongsTo(CardInstance::class, 'card_instance_id');
    }

    public function sourceTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'source_team_id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(CardReaction::class);
    }

    public function gameRound(): BelongsTo
    {
        return $this->belongsTo(GameRound::class);
    }
}
