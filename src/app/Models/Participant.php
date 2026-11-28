<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Participant extends Model
{
    use HasFactory;

    protected $fillable = [
        'game_session_id',
        'team_id',
        'nickname',
        'avatar',
        'previous_avatar',
        'session_token_hash',
        'is_captain',
        'is_ready',
        'is_bot',
        'bot_level',
        'last_seen_at',
    ];

    protected $hidden = ['session_token_hash'];

    protected function casts(): array
    {
        return [
            'is_captain' => 'boolean',
            'is_ready' => 'boolean',
            'is_bot' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    public function gameSession(): BelongsTo
    {
        return $this->belongsTo(GameSession::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
