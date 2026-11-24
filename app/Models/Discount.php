<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Discount extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'code', 'amount', 'is_percentage', 'min_order_amount', 'max_uses', 'valid_from', 'valid_until', 'is_active',
    ];

    // uses_count no es fillable a propósito: solo lo incrementa el sistema al usar el código
    protected $attributes = [
        'is_percentage' => false,
        'uses_count' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'is_percentage' => 'boolean',
            'min_order_amount' => 'decimal:2',
            'max_uses' => 'integer',
            'uses_count' => 'integer',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'is_active' => 'boolean',
        ];

    }

    // El código se guarda siempre en mayúsculas y sin espacios
    protected function code(): Attribute
    {
        return Attribute::set(fn (string $value) => mb_strtoupper(trim($value)));
    }
}