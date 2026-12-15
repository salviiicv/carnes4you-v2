<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceType;
use App\Models\Invoice;
use App\Models\TpvTerminal;
use App\Services\InvoicePdfService;
use App\Services\TpvAuthService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class TpvInvoiceController extends Controller
{
    public function __construct(
        private InvoicePdfService $pdf,
        private TpvAuthService $auth,
    ) {
    }

    // Descarga directa de facturas simplificadas.
    public function download(Request $request, int $invoice): Response
    {
        $record = $this->findInvoice($request, $invoice);

        abort_unless($record->invoice_type === InvoiceType::Simplified, 403);

        return $this->pdfResponse($record);
    }

    // Descarga de facturas completas y rectificativas mediante código y PIN.
    public function downloadAuthenticated(Request $request, int $invoice): Response
    {
        $record = $this->findInvoice($request, $invoice);

        try {
            $data = $request->validate([
                'employee_code' => ['required', 'string', 'max:20'],
                'pin' => ['required', 'string', 'max:6'],
            ]);

            $this->auth->authenticate(
                $this->terminal($request),
                $data['employee_code'],
                $data['pin'],
            );
        } catch (ValidationException $e) {
            throw $e->errorBag('invoice_' . $record->id);
        }

        return $this->pdfResponse($record);
    }

    // Solo permite consultar facturas de ventas de mostrador de esta tienda.
    private function findInvoice(Request $request, int $invoice): Invoice
    {
        return Invoice::query()
            ->whereKey($invoice)
            ->where('store_id', $this->terminal($request)->store_id)
            ->whereHas('order', fn ($query) => $query->where('channel', 'tpv'))
            ->firstOrFail();
    }

    private function pdfResponse(Invoice $invoice): Response
    {
        return $this->pdf->generate($invoice->id)
            ->download($this->pdf->filename($invoice))
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    private function terminal(Request $request): TpvTerminal
    {
        return $request->attributes->get('tpv_terminal');
    }
}