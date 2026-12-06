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
            'destiny_gift_interval' => 'integer',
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

    /**
     * The rules the organiser can change, for the settings panel of the lobby and of the game.
     *
     * @return array<string, mixed>
     */
    public function editable(): array
    {
        return [
            'team_count' => (int) $this->team_count,
            'max_participants' => (int) $this->max_participants,
            'store_count' => (int) $this->store_count,
            'stores_per_inauguration' => (int) $this->stores_per_inauguration,
            'phase_duration_seconds' => (int) $this->phase_duration_seconds,
            'question_duration_seconds' => (int) ($this->question_duration_seconds ?? 30),
            'destiny_gift_enabled' => (bool) $this->destiny_gift_enabled,
            'destiny_gift_interval' => (int) ($this->destiny_gift_interval ?? 3),
            'last_place_revenge_enabled' => (bool) $this->last_place_revenge_enabled,
            'mystery_box_price' => (int) $this->mystery_box_price,
            'card_inventory_limit' => (int) ($this->card_inventory_limit ?? 3),
            'liquidation_mode' => $this->liquidation_mode ?? 'elimination',
            'stores_to_win' => $this->stores_to_win,
        ];
    }

    public function gameSession(): BelongsTo
    {
        return $this->belongsTo(GameSession::class);
    }
}
