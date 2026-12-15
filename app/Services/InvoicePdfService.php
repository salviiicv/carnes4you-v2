<?php

namespace App\Services;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfDocument;

class InvoicePdfService
{
    // Genera el documento a partir de los datos históricos de la factura.
    public function generate(int $invoiceId): PdfDocument
    {
        $invoice = Invoice::query()
            ->with([
                'order.items' => fn ($query) => $query->orderBy('id'),
                'taxLines' => fn ($query) => $query->orderBy('vat_rate'),
                'rectifiedInvoice',
                'replacedInvoice',
                'replacements',
            ])
            ->findOrFail($invoiceId);

        return Pdf::loadView('invoices.pdf', [
            'invoice' => $invoice,
        ])->setPaper('a4', 'portrait');
    }

    // Construye el nombre del archivo sin modificar la numeración.
    public function filename(Invoice $invoice): string
    {
        return sprintf(
            'factura-%s-%06d.pdf',
            $invoice->series,
            $invoice->number
        );
    }
}