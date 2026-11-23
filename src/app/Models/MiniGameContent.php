<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MiniGameContent extends Model
{
    protected $guarded = [];

    protected $hidden = ['correct_answer'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'correct_answer' => 'array',
            'metadata' => 'array',
            'active' => 'boolean',
        ];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(MiniGameType::class, 'mini_game_type_id');
    }

    public function usages(): HasMany
    {
        return $this->hasMany(GameContentUsage::class);
    }

    public function liquidationQuestions(): HasMany
    {
        return $this->hasMany(LiquidationQuestion::class);
    }
}
