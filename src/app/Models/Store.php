<?php

namespace App\Models;

use App\Enums\StoreStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Store extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => StoreStatus::class, 'assigned_at' => 'datetime'];
    }

    public function gameSession(): BelongsTo
    {
        return $this->belongsTo(GameSession::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'owner_team_id');
    }

    public function ownershipHistory(): HasMany
    {
        return $this->hasMany(StoreOwnershipHistory::class);
    }
}
