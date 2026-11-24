<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case CardPos = 'card_pos';
    case CardOnline = 'card_online';
}