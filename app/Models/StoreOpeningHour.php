<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreOpeningHour extends Model
{
    // Días de la semana: 1 = lunes ... 7 = domingo
    public const WEEKDAYS = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    // store_id no es fillable, se asigna siempre a través de $store->openingHours()
    protected $fillable = [
        'weekday', 'opens_at', 'closes_at',
    ];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}