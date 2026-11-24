<?php

namespace App\Enums;

enum HistoryStatusType: string
{
    case Payment = 'payment';
    case Fulfillment = 'fulfillment';
}