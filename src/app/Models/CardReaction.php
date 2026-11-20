<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CardReaction extends Model
{
    protected $guarded = [];

    public function activation(): BelongsTo
    {
        return $this->belongsTo(CardActivation::class, 'card_activation_id');
    }

    public function instance(): BelongsTo
    {
        return $this->belongsTo(CardInstance::class, 'card_instance_id');
    }
}
