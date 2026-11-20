<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CardDefinition extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['activation_windows' => 'array', 'hostile' => 'boolean', 'counter_card' => 'boolean', 'active' => 'boolean'];
    }
}
