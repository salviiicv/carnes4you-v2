<?php

namespace App\Filament\Tienda\Resources\Invoices;

use App\Filament\Tienda\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Tienda\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Shared\Resources\BaseInvoiceResource;
use UnitEnum;

class InvoiceResource extends BaseInvoiceResource
{
    protected static string|UnitEnum|null $navigationGroup = 'Facturación';

    protected static ?int $navigationSort = 1;

    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
            'view' => ViewInvoice::route('/{record}'),
        ];
    }
}