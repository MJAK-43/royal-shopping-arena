<?php

namespace App\Models;

use App\Enums\CardInstanceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CardInstance extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => CardInstanceStatus::class, 'acquired_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(GameCardStock::class, 'game_card_stock_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'owner_team_id');
    }
}
