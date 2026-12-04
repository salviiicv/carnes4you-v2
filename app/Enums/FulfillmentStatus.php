<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum FulfillmentStatus: string implements HasColor, HasLabel
{
    case PendingPayment = 'pending_payment';
    case Received = 'received';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NotPickedUp = 'not_picked_up';

    public function getLabel(): string
    {
        return match ($this) {
            self::PendingPayment => 'Pendiente de pago',
            self::Received => 'Recibido',
            self::Preparing => 'En preparación',
            self::Ready => 'Listo para recoger',
            self::Completed => 'Entregado',
            self::Cancelled => 'Cancelado',
            self::NotPickedUp => 'No recogido',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::PendingPayment => 'warning',
            self::Received => 'info',
            self::Preparing => 'primary',
            self::Ready => 'success',
            self::Completed => 'gray',
            self::Cancelled => 'danger',
            self::NotPickedUp => 'gray',
        };
    }
}