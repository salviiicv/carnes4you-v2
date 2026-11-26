<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum Allergen: string implements HasLabel
{
    case Gluten = 'gluten';
    case Crustaceans = 'crustaceans';
    case Eggs = 'eggs';
    case Fish = 'fish';
    case Peanuts = 'peanuts';
    case Soy = 'soy';
    case Milk = 'milk';
    case Nuts = 'nuts';
    case Celery = 'celery';
    case Mustard = 'mustard';
    case Sesame = 'sesame';
    case Sulphites = 'sulphites';
    case Lupin = 'lupin';
    case Molluscs = 'molluscs';

    public function getLabel(): string
    {
        return match ($this) {
            self::Gluten => 'Cereales con gluten',
            self::Crustaceans => 'Crustáceos',
            self::Eggs => 'Huevos',
            self::Fish => 'Pescado',
            self::Peanuts => 'Cacahuetes',
            self::Soy => 'Soja',
            self::Milk => 'Leche y lácteos',
            self::Nuts => 'Frutos de cáscara',
            self::Celery => 'Apio',
            self::Mustard => 'Mostaza',
            self::Sesame => 'Granos de sésamo',
            self::Sulphites => 'Dióxido de azufre y sulfitos',
            self::Lupin => 'Altramuces',
            self::Molluscs => 'Moluscos',
        };
    }
}