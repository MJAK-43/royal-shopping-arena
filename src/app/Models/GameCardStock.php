<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameCardStock extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(CardDefinition::class, 'card_definition_id');
    }

    public function instances(): HasMany
    {
        return $this->hasMany(CardInstance::class);
    }
}
