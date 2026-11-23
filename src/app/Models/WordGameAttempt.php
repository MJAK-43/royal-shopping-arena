<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WordGameAttempt extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_correct' => 'boolean'];
    }
}
