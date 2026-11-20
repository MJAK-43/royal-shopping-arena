<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
}
