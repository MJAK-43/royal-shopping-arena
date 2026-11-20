<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuctionAdvantage extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['compatible_game_types' => 'array', 'active' => 'boolean'];
    }
}
