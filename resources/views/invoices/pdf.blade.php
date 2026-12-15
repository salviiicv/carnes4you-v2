<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="UTF-8">

        <title>Factura {{ $invoice->series }}-{{ sprintf('%06d', $invoice->number) }}</title>

        <style>
            @page {
                margin: 30px 35px;
            }

            body {
                font-family: 'DejaVu Sans', sans-serif;
                font-size: 10px;
                color: #222222;
                line-height: 1.5;
            }

            h1, h2, h3, p {
                margin: 0;
            }

            table {
                width: 100%;
                border-collapse: collapse;
            }

            .text-right {
                text-align: right;
            }

            .text-center {
                text-align: center;
            }

            .muted {
                color: #666666;
            }

            .section {
                margin-bottom: 20px;
            }

            .header {
                border-bottom: 2px solid #991b1b;
                padding-bottom: 15px;
                margin-bottom: 20px;
            }

            .brand {
                font-size: 24px;
                font-weight: bold;
                color: #991b1b;
            }

            .invoice-title {
                font-size: 17px;
                font-weight: bold;
                margin-bottom: 5px;
            }

            .fiscal-data td {
                width: 50%;
                vertical-align: top;
            }

            .fiscal-box {
                border: 1px solid #dddddd;
                padding: 12px;
            }

            .fiscal-title {
                font-size: 11px;
                font-weight: bold;
                color: #991b1b;
                margin-bottom: 8px;
            }

            .fiscal-name {
                font-weight: bold;
                margin-bottom: 4px;
            }

            .invoice-reference {
                background-color: #f5f5f5;
                border-left: 3px solid #991b1b;
                padding: 10px 12px;
                margin-bottom: 15px;
            }

            .invoice-status {
                border: 1px solid #991b1b;
                color: #991b1b;
                padding: 10px;
                font-weight: bold;
                text-align: center;
                margin-bottom: 15px;
            }

            .items-table th {
                background-color: #991b1b;
                color: #ffffff;
                padding: 8px 6px;
                font-size: 9px;
            }

            .items-table td {
                padding: 8px 6px;
                border-bottom: 1px solid #dddddd;
                vertical-align: top;
            }

            .items-table tr {
                page-break-inside: avoid;
            }

            .items-table thead {
                display: table-header-group;
            }

            .product-name {
                font-weight: bold;
            }

            .product-detail {
                font-size: 9px;
                color: #666666;
            }

            .tax-table th {
                background-color: #f5f5f5;
                padding: 7px;
                border-bottom: 1px solid #dddddd;
            }

            .tax-table td {
                padding: 7px;
                border-bottom: 1px solid #dddddd;
            }

            .summary-table td {
                vertical-align: top;
            }

            .totals-table td {
                padding: 7px;
            }

            .grand-total {
                background-color: #991b1b;
                color: #ffffff;
                font-size: 13px;
                font-weight: bold;
            }

            .section-title {
                font-size: 12px;
                font-weight: bold;
                margin-bottom: 8px;
            }

            .invoice-summary {
                page-break-inside: avoid;
            }

            .footer {
                border-top: 1px solid #dddddd;
                padding-top: 12px;
                margin-top: 25px;
                font-size: 9px;
                color: #666666;
                text-align: center;
                page-break-inside: avoid;
            }

            .footer-brand {
                font-weight: bold;
                color: #991b1b;
                margin-bottom: 4px;
            }

            .demo-notice {
                font-size: 8px;
                margin-top: 10px;
            }
        </style>
    </head>
    <body>

        {{-- Cabecera de la factura --}}
        <table class="header">
            <tr>
                <td style="width: 45%;">
                    <div class="brand">Carnes4You</div>
                    <div class="muted">Carnicería</div>
                </td>

                <td class="text-right" style="width: 55%">
                    <div class="invoice-title">
                        {{ match ($invoice->invoice_type) {
                            \App\Enums\InvoiceType::Simplified => 'Factura simplificada',
                            \App\Enums\InvoiceType::Full => 'Factura completa',
                            \App\Enums\InvoiceType::Rectifying => 'Factura rectificativa',
                        } }}
                    </div>

                    <div class="invoice-number">
                        {{ $invoice->series }}-{{ sprintf('%06d', $invoice->number) }}
                    </div>

                    <div>
                        Fecha de emisión:
                        {{ $invoice->issued_at->copy()->timezone('Europe/Madrid')->format('d/m/Y') }}
                    </div>

                    @if ($invoice->operation_at)
                        <div>
                            Fecha de operación:
                            {{ $invoice->operation_at->copy()->timezone('Europe/Madrid')->format('d/m/Y') }}
                        </div>
                    @endif
                </td>
            </tr>
        </table>

        {{-- Datos del emisor y destinatario --}}
        <table class="fiscal-data section">
            <tr>
                <td style="padding-right: 6px;">
                    <div class="fiscal-box">
                        <div class="fiscal-title">Emisor</div>

                        <div class="fiscal-name">
                            {{ $invoice->issuer['legal_name'] }}
                        </div>

                        <div>NIF: {{ $invoice->issuer['tax_id'] }}</div>
                        <div>{{ $invoice->issuer['street'] }}</div>

                        <div>
                            {{ $invoice->issuer['postal_code'] }}
                            {{ $invoice->issuer['city'] }}
                        </div>

                        <div>{{ $invoice->issuer['province'] }}</div>
                        <div>España</div>
                    </div>
                </td>

                <td style="padding-left: 6px;">
                    <div class="fiscal-box">
                        <div class="fiscal-title">Destinatario</div>

                        @if ($invoice->customer)
                            <div class="fiscal-name">
                                {{ $invoice->customer['legal_name'] }}
                            </div>

                            <div>NIF: {{ $invoice->customer['tax_id'] }}</div>
                            <div>{{ $invoice->customer['street'] }}</div>

                            <div>
                                {{ $invoice->customer['postal_code'] }}
                                {{ $invoice->customer['city'] }}
                            </div>

                            <div>{{ $invoice->customer['province'] }}</div>

                            <div>
                                {{ $invoice->customer['country'] === 'ES'
                                    ? 'España'
                                    : $invoice->customer['country'] }}
                            </div>
                        @else
                            <div class="muted">Consumidor final</div>
                        @endif
                    </div>
                </td>
            </tr>
        </table>

        {{-- Referencias de sustitución o rectificación --}}
        @if ($invoice->status === \App\Enums\InvoiceStatus::Replaced)
            <div class="invoice-status">
                FACTURA SUSTITUIDA

                @foreach ($invoice->replacements as $replacement)
                    <div>
                        Sustituida por la factura
                        {{ $replacement->series }}-{{ sprintf('%06d', $replacement->number) }}
                    </div>
                @endforeach
            </div>
        @elseif ($invoice->status === \App\Enums\InvoiceStatus::Voided)
            <div class="invoice-status">
                FACTURA ANULADA
            </div>
        @endif

        @if ($invoice->replacedInvoice)
            <div class="invoice-reference">
                <strong>Factura simplificada sustituida:</strong>

                {{ $invoice->replacedInvoice->series }}-{{ sprintf('%06d', $invoice->replacedInvoice->number) }}

                <div>
                    Fecha de emisión original:
                    {{ $invoice->replacedInvoice->issued_at->copy()->timezone('Europe/Madrid')->format('d/m/Y') }}
                </div>
            </div>
        @endif

        @if ($invoice->rectifiedInvoice)
            <div class="invoice-reference">
                <strong>Factura rectificada:</strong>

                {{ $invoice->rectifiedInvoice->series }}-{{ sprintf('%06d', $invoice->rectifiedInvoice->number) }}

                <div>
                    Fecha de emisión original:
                    {{ $invoice->rectifiedInvoice->issued_at->copy()->timezone('Europe/Madrid')->format('d/m/Y') }}
                </div>

                <div>
                    <strong>Motivo de rectificación:</strong>
                    {{ $invoice->rectification_reason }}
                </div>
            </div>
        @endif

        {{-- Líneas de productos --}}
        @php
            $sign = $invoice->invoice_type === \App\Enums\InvoiceType::Rectifying ? -1 : 1;
        @endphp

        <div class="section">
            <table class="items-table">
                <thead>
                    <tr>
                        <th style="width: 30%; text-align: left;">Producto</th>
                        <th class="text-right">Cantidad</th>
                        <th class="text-right">Precio sin IVA</th>
                        <th class="text-right">Dto.</th>
                        <th class="text-right">Base</th>
                        <th class="text-right">IVA</th>
                        <th class="text-right">Total</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($invoice->order->items as $item)
                        <tr>
                            <td>
                                <div class="product-name">
                                    {{ $item->product_name }}
                                </div>

                                <div class="product-detail">
                                    Ref.: {{ $item->sku }}
                                </div>

                                @if ($item->preparation_name)
                                    <div class="product-detail">
                                        Preparación: {{ $item->preparation_name }}
                                    </div>

                                    @if ((float) $item->preparation_price_net > 0)
                                        <div class="product-detail">
                                            Suplemento:
                                            {{ number_format((float) $item->preparation_price_net, 4, ',', '.') }} €
                                        </div>
                                    @endif
                                @endif
                            </td>

                            <td class="text-right">
                                @if ($item->unit_type === 'kg')
                                    {{ number_format($sign * (float) $item->quantity, 3, ',', '.') }} kg
                                @else
                                    {{ number_format($sign * (float) $item->quantity, 0, ',', '.') }} ud.
                                @endif
                            </td>

                            <td class="text-right">
                                {{ number_format((float) $item->unit_price_net, 4, ',', '.') }} €
                            </td>

                            <td class="text-right">
                                {{ number_format($sign * (float) $item->discount_net, 2, ',', '.') }} €
                            </td>

                            <td class="text-right">
                                {{ number_format($sign * (float) $item->total_net, 2, ',', '.') }} €
                            </td>

                            <td class="text-right">
                                {{ number_format((float) $item->vat_rate, 2, ',', '.') }} %
                            </td>

                            <td class="text-right">
                                {{ number_format($sign * (float) $item->total_gross, 2, ',', '.') }} €
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Desglose de IVA e importes totales --}}
        <div class="section invoice-summary">
            <table class="summary-table">
                <tr>
                    <td style="width: 55%; padding-right: 15px;">
                        <div class="section-title">Desglose de IVA</div>

                        <table class="tax-table">
                            <thead>
                                <tr>
                                    <th>Tipo de IVA</th>
                                    <th class="text-right">Base imponible</th>
                                    <th class="text-right">Cuota de IVA</th>
                                </tr>
                            </thead>

                            <tbody>
                                @foreach ($invoice->taxLines as $taxLine)
                                    <tr>
                                        <td class="text-center">
                                            {{ number_format((float) $taxLine->vat_rate, 2, ',', '.') }} %
                                        </td>

                                        <td class="text-right">
                                            {{ number_format((float) $taxLine->taxable_base, 2, ',', '.') }} €
                                        </td>

                                        <td class="text-right">
                                            {{ number_format((float) $taxLine->tax_amount, 2, ',', '.') }} €
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </td>

                    <td style="width: 45%;">
                        <div class="section-title">Resumen de importes</div>

                        <table class="totals-table">
                            <tr>
                                <td>Base imponible</td>
                                <td class="text-right">
                                    {{ number_format((float) $invoice->subtotal_net, 2, ',', '.') }} €
                                </td>
                            </tr>

                            <tr>
                                <td>Total IVA</td>
                                <td class="text-right">
                                    {{ number_format((float) $invoice->tax_amount, 2, ',', '.') }} €
                                </td>
                            </tr>

                            <tr class="grand-total">
                                <td>TOTAL</td>
                                <td class="text-right">
                                    {{ number_format((float) $invoice->total_gross, 2, ',', '.') }} €
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </div>

        {{-- Pie del documento --}}
        <div class="footer">
            <div class="footer-brand">
                Carnes4You · {{ $invoice->issuer['store_name'] }}
            </div>

            <div>
                Establecimiento: {{ $invoice->issuer['store_code'] }}
            </div>

            <div class="demo-notice">
                Documento generado en el marco de un proyecto académico.
                Sin validez fiscal.
            </div>
        </div>

    </body>
</html>