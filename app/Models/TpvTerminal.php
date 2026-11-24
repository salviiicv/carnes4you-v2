<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TpvTerminal extends Model
{
    // store_id se asigna por la relación con la tienda, no desde un formulario
    protected $fillable = [
        'name', 'device_token_hash', 'is_active',
    ];

    protected $hidden = [
        'device_token_hash',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TpvSession::class);
    }
}