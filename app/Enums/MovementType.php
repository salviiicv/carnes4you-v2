<?php

namespace App\Enums;

enum MovementType: string
{
    case Purchase = 'purchase';
    case Sale = 'sale';
    case CustomerReturn = 'return';
    case Waste = 'waste';       // merma
    case Adjustment = 'adjustment';
}