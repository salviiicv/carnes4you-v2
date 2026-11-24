<?php

namespace App\Models;

use App\Enums\UnitType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id', 'supplier_id', 'name', 'slug', 'sku', 'barcode', 'short_description', 'description', 'unit_type', 'is_pack', 'pack_contents', 'allergens', 'price_net', 'vat_rate', 'cost_price', 'min_quantity', 'step_quantity', 'origin', 'storage_notes', 'is_featured', 'is_active',
    ];

    // MIsmos valores por defecto que la base de datos
    protected $attributes = [
        'is_pack' => false,
        'vat_rate' => '10.00',
        'min_quantity' => '1.000',
        'step_quantity' => '1.000',
        'is_featured' => false,
        'is_active' => true,
    ];

    // Los importes y cantidades se leen como texto con sus decimales exactos, nunca como float
    protected function casts(): array
    {
        return [
            'unit_type' => UnitType::class,
            'is_pack' => 'boolean',
            'allergens' => 'array',
            'price_net' => 'decimal:4',
            'vat_rate' => 'decimal:2',
            'cost_price' => 'decimal:4',
            'min_quantity' => 'decimal:3',
            'step_quantity' => 'decimal:3',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    // Preparaciones que admite este producto (filetes, picado...)
    public function preparationTypes(): BelongsToMany
    {
        return $this->belongsToMany(PreparationType::class, 'preparation_type_product');
    }
}