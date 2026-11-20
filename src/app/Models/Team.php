<?php

namespace App\Models;

use App\Enums\TeamStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    use HasFactory;

    protected $fillable = ['game_session_id', 'name', 'color', 'emblem', 'status'];

    protected function casts(): array
    {
        return [
            'status' => TeamStatus::class,
            'is_immune' => 'boolean',
        ];
    }

    public function gameSession(): BelongsTo
    {
        return $this->belongsTo(GameSession::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }
}
