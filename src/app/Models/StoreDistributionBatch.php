<?php

namespace App\Models;

use App\Enums\DistributionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoreDistributionBatch extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => DistributionStatus::class, 'completed_at' => 'datetime'];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(StoreDistributionAllocation::class);
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_team_id');
    }

    public function immuneStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'immune_store_id');
    }
}
