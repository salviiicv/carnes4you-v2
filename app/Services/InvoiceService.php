<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\OrderPaymentStatus;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Store;
use App\Support\Price;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public const SIMPLIFIED_LIMIT_CENTS = 300000;

    public function issueForOrder(
        int $orderId,
        ?array $customer = null
    ): Invoice {
        return DB::transaction(function () use ($orderId, $customer) {
            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($orderId);

            $existing = Invoice::query()
                ->where('order_id', $order->id)
                ->where('invoice_type', '<>', InvoiceType::Rectifying->value)
                ->where('status', InvoiceStatus::Issued->value)
                ->first();

            if ($existing !== null) {
                return $existing->load('taxLines');
            }

            if ($order->payment_status !== OrderPaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'invoice' => 'Solo se pueden facturar pedidos pagados.',
                ]);
            }

            if ($order->invoices()->exists()) {
                throw ValidationException::withMessages([
                    'invoice' => 'El pedido ya tiene un historial de facturación.',
                ]);
            }

            if ($order->paid_at === null) {
                throw ValidationException::withMessages([
                    'invoice' => 'El pedido no tiene fecha de pago.',
                ]);
            }

            $store = Store::withTrashed()->findOrFail($order->store_id);

            $total = Price::toUnits((string) $order->total_gross, 2);

            $type = $customer !== null
                || $total > self::SIMPLIFIED_LIMIT_CENTS
                ? InvoiceType::Full
                : InvoiceType::Simplified;

            $customerData = $type === InvoiceType::Full
                ? $this->validateCustomer($customer)
                : null;

            $issuer = $this->issuerSnapshot($store);
            $taxLines = $this->buildTaxLines($order);
            $series = $this->series($store, $type);

            $invoice = Invoice::create([
                'store_id' => $store->id,
                'order_id' => $order->id,
                'series' => $series,
                'number' => Invoice::nextNumber($store->id, $series),
                'invoice_type' => $type,
                'status' => InvoiceStatus::Issued,
                'issued_at' => now(),
                'operation_at' => $order->paid_at,
                'issuer' => $issuer,
                'customer' => $customerData,
                'subtotal_net' => $order->subtotal_net,
                'tax_amount' => $order->tax_amount,
                'total_gross' => $order->total_gross,
            ]);

            $invoice->taxLines()->createMany($taxLines);

            return $invoice->load('taxLines');
        });
    }

    public function replaceSimplified(
        int $invoiceId,
        array $customer
    ): Invoice {
        return DB::transaction(function () use ($invoiceId, $customer) {
            $reference = Invoice::findOrFail($invoiceId);

            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($reference->order_id);

            $original = Invoice::query()
                ->lockForUpdate()
                ->findOrFail($invoiceId);

            if ($original->invoice_type !== InvoiceType::Simplified) {
                throw ValidationException::withMessages([
                    'invoice' => 'Solo se pueden sustituir facturas simplificadas.',
                ]);
            }

            if ($original->status === InvoiceStatus::Replaced) {
                $existing = $original->replacements()->first();

                if ($existing !== null) {
                    return $existing->load('taxLines');
                }

                throw ValidationException::withMessages([
                    'invoice' => 'No se encuentra la factura sustitutiva.',
                ]);
            }

            if ($original->status !== InvoiceStatus::Issued) {
                throw ValidationException::withMessages([
                    'invoice' => 'Solo se pueden sustituir facturas emitidas.',
                ]);
            }

            if ($order->payment_status !== OrderPaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'invoice' => 'Solo se pueden sustituir facturas de pedidos pagados.',
                ]);
            }

            if ($original->rectifications()->exists()) {
                throw ValidationException::withMessages([
                    'invoice' => 'No se puede sustituir una factura rectificada.',
                ]);
            }

            $customerData = $this->validateCustomer($customer);

            $store = Store::withTrashed()->findOrFail($original->store_id);

            $series = $this->series($store, InvoiceType::Full);

            $taxLines = $original->taxLines()
                ->get()
                ->map(fn ($line) => [
                    'vat_rate' => $line->vat_rate,
                    'taxable_base' => $line->taxable_base,
                    'tax_amount' => $line->tax_amount,
                ])
                ->all();

            $original->update([
                'status' => InvoiceStatus::Replaced,
            ]);

            $replacement = Invoice::create([
                'store_id' => $original->store_id,
                'order_id' => $original->order_id,
                'series' => $series,
                'number' => Invoice::nextNumber($original->store_id, $series),
                'invoice_type' => InvoiceType::Full,
                'replaces_invoice_id' => $original->id,
                'status' => InvoiceStatus::Issued,
                'issued_at' => now(),
                'operation_at' => $original->operation_at,
                'issuer' => $original->issuer,
                'customer' => $customerData,
                'subtotal_net' => $original->subtotal_net,
                'tax_amount' => $original->tax_amount,
                'total_gross' => $original->total_gross,
            ]);

            $replacement->taxLines()->createMany($taxLines);

            return $replacement->load('taxLines');
        });
    }

    public function rectifyForOrder(
        int $orderId,
        string $reason
    ): Invoice {
        return DB::transaction(function () use ($orderId, $reason) {
            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($orderId);

            if ($order->payment_status !== OrderPaymentStatus::Refunded) {
                throw ValidationException::withMessages([
                    'invoice' => 'Solo se pueden rectificar facturas de pedidos reembolsados.',
                ]);
            }

            $original = Invoice::query()
                ->where('order_id', $order->id)
                ->where('status', InvoiceStatus::Issued->value)
                ->where('invoice_type', '!=', InvoiceType::Rectifying->value)
                ->lockForUpdate()
                ->first();

            if (! $original) {
                throw ValidationException::withMessages([
                    'invoice' => 'El pedido no tiene una factura emitida que pueda rectificarse.',
                ]);
            }

            $existing = $original->rectifications()->first();

            if ($existing) {
                return $existing->load('taxLines');
            }

            $reason = trim($reason);

            validator(
                ['reason' => $reason],
                ['reason' => ['required', 'string', 'max:255']]
            )->validate();

            $store = Store::withTrashed()->findOrFail($original->store_id);

            $series = $this->series($store, InvoiceType::Rectifying);

            $subtotalNet = $this->decimal(
                -Price::toUnits($original->subtotal_net, 2)
            );

            $taxAmount = $this->decimal(
                -Price::toUnits($original->tax_amount, 2)
            );

            $totalGross = $this->decimal(
                -Price::toUnits($original->total_gross, 2)
            );

            $taxLines = $original->taxLines()
                ->get()
                ->map(fn ($line) => [
                    'vat_rate' => $line->vat_rate,
                    'taxable_base' => $this->decimal(
                        -Price::toUnits($line->taxable_base, 2)
                    ),
                    'tax_amount' => $this->decimal(
                        -Price::toUnits($line->tax_amount, 2)
                    ),
                ])
                ->all();

            $rectification = Invoice::create([
                'store_id' => $original->store_id,
                'order_id' => $original->order_id,
                'series' => $series,
                'number' => Invoice::nextNumber($original->store_id, $series),
                'invoice_type' => InvoiceType::Rectifying,
                'rectifies_invoice_id' => $original->id,
                'rectification_reason' => $reason,
                'status' => InvoiceStatus::Issued,
                'issued_at' => now(),
                'operation_at' => $original->operation_at,
                'issuer' => $original->issuer,
                'customer' => $original->customer,
                'subtotal_net' => $subtotalNet,
                'tax_amount' => $taxAmount,
                'total_gross' => $totalGross,
            ]);

            $rectification->taxLines()->createMany($taxLines);

            return $rectification->load('taxLines');
        });
    }

    private function issuerSnapshot(Store $store): array
    {
        $issuer = [
            'legal_name' => $store->legal_name,
            'tax_id' => $store->tax_id,
            'street' => $store->street,
            'postal_code' => $store->postal_code,
            'city' => $store->city,
            'province' => $store->province,
        ];

        foreach ($issuer as $value) {
            if (trim((string) $value) === '') {
                throw ValidationException::withMessages([
                    'invoice' => 'La tienda no tiene completos sus datos fiscales.',
                ]);
            }
        }

        return array_merge($issuer, [
            'country' => 'ES',
            'store_code' => $store->code,
            'store_name' => $store->name,
        ]);
    }

    public function validateCustomer(?array $customer): array
    {
        return validator($customer ?? [], [
            'legal_name' => ['required', 'string', 'max:255'],
            'tax_id' => ['required', 'string', 'max:30'],
            'street' => ['required', 'string', 'max:255'],
            'postal_code' => ['required', 'string', 'max:20'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'country' => ['required', 'string', 'size:2'],
        ])->validate();
    }

    private function series(Store $store, InvoiceType $type): string
    {
        $suffix = match ($type) {
            InvoiceType::Simplified => 'S',
            InvoiceType::Full => 'F',
            InvoiceType::Rectifying => 'R',
        };

        $series = $store->code . '-' . $suffix;

        if (strlen($series) > 10) {
            throw ValidationException::withMessages([
                'invoice' => 'La serie de facturación supera los 10 caracteres.',
            ]);
        }

        return $series;
    }

    private function buildTaxLines(Order $order): array
    {
        $items = $order->items()->get();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'invoice' => 'No se puede facturar un pedido sin líneas.',
            ]);
        }

        if (
            Price::toUnits((string) $order->shipping_net, 2) !== 0
            || Price::toUnits((string) $order->shipping_vat, 2) !== 0
        ) {
            throw ValidationException::withMessages([
                'invoice' => 'La facturación de gastos de envío todavía no está disponible.',
            ]);
        }

        $groups = [];
        $net = 0;
        $vat = 0;
        $gross = 0;

        foreach ($items as $item) {
            $rate = Price::toUnits((string) $item->vat_rate, 2);
            $lineNet = Price::toUnits((string) $item->total_net, 2);
            $lineVat = Price::toUnits((string) $item->total_vat, 2);
            $lineGross = Price::toUnits((string) $item->total_gross, 2);

            if (
                $lineNet < 0
                || $lineVat < 0
                || $lineGross !== $lineNet + $lineVat
            ) {
                throw ValidationException::withMessages([
                    'invoice' => 'El pedido contiene una línea con importes incoherentes.',
                ]);
            }

            if (!isset($groups[$rate])) {
                $groups[$rate] = [
                    'net' => 0,
                    'vat' => 0,
                ];
            }

            $groups[$rate]['net'] += $lineNet;
            $groups[$rate]['vat'] += $lineVat;

            $net += $lineNet;
            $vat += $lineVat;
            $gross += $lineGross;
        }

        if (
            $net !== Price::toUnits((string) $order->subtotal_net, 2)
            || $vat !== Price::toUnits((string) $order->tax_amount, 2)
            || $gross !== Price::toUnits((string) $order->total_gross, 2)
        ) {
            throw ValidationException::withMessages([
                'invoice' => 'Los importes del pedido no coinciden con sus líneas.',
            ]);
        }

        ksort($groups);

        $taxLines = [];

        foreach ($groups as $rate => $amounts) {
            $taxLines[] = [
                'vat_rate' => $this->decimal($rate),
                'taxable_base' => $this->decimal($amounts['net']),
                'tax_amount' => $this->decimal($amounts['vat']),
            ];
        }

        return $taxLines;
    }

    private function decimal(int $units): string
    {
        $sign = $units < 0 ? '-' : '';
        $absolute = abs($units);

        return $sign
            . intdiv($absolute, 100)
            . '.'
            . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}