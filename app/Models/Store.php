<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Store extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code', 'name', 'legal_name', 'tax_id', 'street', 'postal_code', 'city', 'province', 'phone', 'email', 'timezone', 'is_active',
    ];

    // Mismos valores por defecto que la base de datos
    protected $attributes = [
        'timezone' => 'Europe/Madrid',
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    // Empleados autorizados a trabajar en esta tienda
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'store_user')->withPivot('created_at');
    }

    // Franjas de apertura, ordenadas por día y hora
    public function openingHours(): HasMany
    {
        return $this->hasMany(StoreOpeningHour::class)->orderBy('weekday')->orderBy('opens_at');
    }

    // Días cerrados propios de esta tienda (los de todas las tiendas tienen store_id nulo)
    public function closedDates(): HasMany
    {
        return $this->hasMany(ClosedDate::class)->orderBy('closed_on');
    }

    public function deliveryZones(): HasMany
    {
        return $this->hasMany(DeliveryZone::class);
    }

    public function deliverySlots(): HasMany
    {
        return $this->hasMany(DeliverySlot::class);
    }

    // Terminales de TPV de la tienda
    public function tpvTerminals(): HasMany
    {
        return $this->hasMany(TpvTerminal::class);
    }
}