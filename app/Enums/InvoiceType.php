<?php

namespace App\Enums;

enum InvoiceType: string
{
    case Simplified = 'simplified';
    case Full = 'full';
    case Rectifying = 'rectifying';
}