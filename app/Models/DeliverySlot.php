<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliverySlot extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'weekday', 'start_time', 'end_time', 'max_orders', 'cutoff_hours', 'is_active',
    ];

    protected $attributes = [
        'cutoff_hours' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'max_orders' => 'integer',
            'cutoff_hours' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}