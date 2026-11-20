<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreDistributionAllocation extends Model
{
    protected $guarded = [];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StoreDistributionBatch::class, 'store_distribution_batch_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'recipient_team_id');
    }
}
