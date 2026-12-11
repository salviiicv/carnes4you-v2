<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductStock extends Model
{
    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'low_stock_threshold' => 'decimal:3',
            'updated_at' => 'datetime',
        ];
    }

    public function getKey(): ?string
    {
        if ($this->store_id === null || $this->product_id === null) {
            return null;
        }

        return $this->store_id.':'.$this->product_id;
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
