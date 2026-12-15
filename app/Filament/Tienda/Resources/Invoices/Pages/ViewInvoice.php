<?php

namespace App\Filament\Tienda\Resources\Invoices\Pages;

use App\Filament\Tienda\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            InvoiceResource::replaceInvoiceAction(),

            Action::make('downloadPdf')
                ->label('Descargar PDF')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(
                    fn (Invoice $record): bool => Gate::allows('download', $record)
                )
                ->url(
                    fn (Invoice $record): string => route('invoices.download', $record)
                ),
        ];
    }
}