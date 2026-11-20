<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurpriseVote extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(SurpriseEvent::class, 'surprise_event_id');
    }
}
