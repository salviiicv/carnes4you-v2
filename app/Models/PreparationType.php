<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PreparationType extends Model
{
    protected $fillable = [
        'name', 'extra_price_net', 'sort_order', 'is_active',
    ];

    // Mismos valores por defecto que la base de datos
    protected $attributes = [
        'extra_price_net' => '0.0000',
        'sort_order' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'extra_price_net' => 'decimal:4',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    // Productos que admiten esta preparación
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'preparation_type_product');
    }
}