<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClosedDate extends Model
{
    // store_id nulo significa "todas las tiendas"
    protected $fillable = [
        'store_id', 'closed_on', 'reason',
    ];

    protected function casts(): array
    {
        return ['closed_on' => 'date'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}