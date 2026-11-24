<?php

namespace App\Models;

use App\Enums\CartStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShoppingCart extends Model
{
    // user_id y status no son fillable: se asignan por la relación o de forma explícita
    protected $fillable = [];

    protected $attributes = [
        'status' => 'active',
    ];

    protected function casts(): array
    {
        return ['status' => CartStatus::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ShoppingCartItem::class);
    }
}