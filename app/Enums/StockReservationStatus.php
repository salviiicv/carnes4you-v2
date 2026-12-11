<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum StockReservationStatus: string implements HasLabel
{
    case Active = 'active';
    case Consumed = 'consumed';
    case Released = 'released';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Activa',
            self::Consumed => 'Consumida',
            self::Released => 'Liberada',
        };
    }
}