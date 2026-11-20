<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameContentUsage extends Model
{
    protected $table = 'game_content_usage';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['presented_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(MiniGameContent::class, 'mini_game_content_id');
    }
}
