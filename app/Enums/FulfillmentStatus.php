<?php

namespace App\Enums;

enum FulfillmentStatus: string
{
    case PendingPayment = 'pending_payment';
    case Received = 'received';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NotPickedUp = 'not_picked_up';
}