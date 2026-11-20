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
        ];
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
}
