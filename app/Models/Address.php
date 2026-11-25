<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Address extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'label', 'recipient_name', 'tax_id', 'phone', 'street', 'street_number', 'floor', 'door', 'postal_code', 'city', 'province', 'country', 'delivery_notes', 'is_default_shipping', 'is_default_billing',
    ];

    // Mismos valores por defecto que la base de datos
    protected $attributes = [
        'country' => 'ES',
        'is_default_shipping' => false,
        'is_default_billing' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_default_shipping' => 'boolean',
            'is_default_billing' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}