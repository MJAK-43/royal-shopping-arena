<?php

namespace App\Models;

use App\Enums\ShopVisitStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShopVisit extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => ShopVisitStatus::class, 'visible_card_instance_ids' => 'array', 'mystery_purchase' => 'boolean', 'completed_at' => 'datetime'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
