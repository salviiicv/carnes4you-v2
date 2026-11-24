<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    // order_id no es fillable: se asigna siempre a través de la relación $order->items()
    protected $fillable = [
        'product_id', 'product_name', 'sku', 'unit_type', 'preparation_type_id', 'preparation_name', 'preparation_price_net', 'notes', 'quantity', 'unit_price_net', 'vat_rate', 'cost_price', 'discount_net', 'total_net', 'total_vat', 'total_gross',
    ];

    protected $attributes = [
        'preparation_price_net' => '0.0000',
        'discount_net' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'preparation_price_net' => 'decimal:4',
            'quantity' => 'decimal:3',
            'unit_price_net' => 'decimal:4',
            'vat_rate' => 'decimal:2',
            'cost_price' => 'decimal:4',
            'discount_net' => 'decimal:2',
            'total_net' => 'decimal:2',
            'total_vat' => 'decimal:2',
            'total_gross' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function preparationType(): BelongsTo
    {
        return $this->belongsTo(PreparationType::class);
    }
}