<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LiquidationQuestion extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['override_options' => 'array', 'opened_at' => 'datetime', 'deadline_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(LiquidationMatch::class, 'liquidation_match_id');
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(MiniGameContent::class, 'mini_game_content_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(LiquidationAnswer::class);
    }
}
