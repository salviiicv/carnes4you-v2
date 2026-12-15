<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\InvoicePdfService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class InvoiceController extends Controller
{
    // Descarga una factura únicamente si el usuario está autorizado.
    public function download(Invoice $invoice, InvoicePdfService $pdf): Response
    {
        Gate::authorize('download', $invoice);

        return $pdf->generate($invoice->id)
            ->download($pdf->filename($invoice))
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}