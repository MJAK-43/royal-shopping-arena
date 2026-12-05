<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameSetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'destiny_gift_enabled' => 'boolean',
            'last_place_revenge_enabled' => 'boolean',
            'last_place_revenge_round' => 'integer',
            'phase_duration_seconds' => 'integer',
            'question_duration_seconds' => 'integer',
            'mini_game_type_ids' => 'array',
            'landscapes' => 'array',
            'stores_to_win' => 'integer',
        ];
    }

    /** In bankruptcy mode, the team that loses a liquidation stays in the game with nothing, instead of being eliminated. */
    public function isBankruptcyMode(): bool
    {
        return $this->liquidation_mode === 'bankruptcy';
    }

    public function gameSession(): BelongsTo
    {
        return $this->belongsTo(GameSession::class);
    }
}
