<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiquidationAnswer extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['answer' => 'array', 'submitted_at' => 'datetime'];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(LiquidationQuestion::class, 'liquidation_question_id');
    }
}
