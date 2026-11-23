<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MiniGameReadiness extends Model
{
    protected $table = 'mini_game_readiness';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['ready_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(MiniGameSession::class, 'mini_game_session_id');
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }
}
