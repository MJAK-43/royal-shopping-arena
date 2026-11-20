<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreOwnershipHistory extends Model
{
    protected $table = 'store_ownership_history';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'transferred_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
