<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum UnitType: string implements HasLabel
{
    case Kg = 'kg';
    case Unit = 'unit';

    public function getLabel(): string
    {
        return match ($this) {
            self::Kg => 'Por kilo',
            self::Unit => 'Por unidad',
        };
    }
}