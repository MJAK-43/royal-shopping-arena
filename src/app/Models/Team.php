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

    protected $fillable = ['game_session_id', 'name', 'name_customized', 'color', 'emblem', 'points', 'status', 'is_immune', 'withdrawn_at'];

    protected function casts(): array
    {
        return [
            'status' => TeamStatus::class,
            'is_immune' => 'boolean',
            'name_customized' => 'boolean',
            'withdrawn_at' => 'datetime',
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

    public function stores(): HasMany
    {
        return $this->hasMany(Store::class, 'owner_team_id');
    }

    public function pointTransactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(CardInstance::class, 'owner_team_id');
    }
}
