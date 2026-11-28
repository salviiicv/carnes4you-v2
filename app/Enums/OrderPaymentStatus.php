<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum OrderPaymentStatus: string implements HasLabel
{
    case Unpaid = 'unpaid';
    case Paid = 'paid';
    case Refunded = 'refunded';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unpaid => 'Sin pagar',
            self::Paid => 'Pagado',
            self::Refunded => 'Reembolsado',
        };
    }
}