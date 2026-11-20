<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuctionResult extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['tie_break' => 'array', 'resolved_at' => 'datetime'];
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_team_id');
    }

    public function advantage(): BelongsTo
    {
        return $this->belongsTo(AuctionAdvantage::class, 'auction_advantage_id');
    }

    public function miniGameType(): BelongsTo
    {
        return $this->belongsTo(MiniGameType::class);
    }
}
