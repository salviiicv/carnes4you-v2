<?php

namespace App\Services;

use App\Models\Discount;
use App\Support\Price;

// Calcula el pedido completo (líneas, descuento y totales) con enteros, en céntimos
class PricingService
{
    // $lines son las líneas disponibles del carrito (las que devuelve CartService::summary).
    // Con descuento, se reparte entre las líneas (discount_net) y se recalcula cada una.
    // @return array{lines: array, net: int, vat: int, total: int, base_total: int, discount_gross: int}
    public function quote(array $lines, ?Discount $discount): array
    {
        $lines = array_values($lines);

        // 1. Cada línea sin descuento
        $base = [];
        foreach ($lines as $i => $line) {
            $base[$i] = $this->lineTotals($line, 0);
        }

        $baseTotal = array_sum(array_column($base, 'gross'));

        // 2. Descuento sin IVA de cada línea, en céntimos
        $discountNet = array_fill(0, count($lines), 0);

        if ($discount !== null && $baseTotal > 0) {
            if ($discount->is_percentage) {
                // Porcentaje sobre la base de cada línea (el porcentaje va en centésimas: 10,00 % = 1000)
                $percent = Price::toUnits((string) $discount->amount, 2);

                foreach ($base as $i => $totals) {
                    $discountNet[$i] = intdiv($totals['net'] * $percent + 5000, 10000);
                }
            } else {
                // Importe fijo con IVA, repartido en proporción al importe de cada línea
                $fixed = min(Price::toUnits((string) $discount->amount, 2), $baseTotal);
                $shares = $this->allocate($fixed, array_column($base, 'gross'));

                foreach ($base as $i => $totals) {
                    $vat = Price::toUnits((string) $lines[$i]['product']->vat_rate, 2);

                    // Se quita el IVA incluido en su parte para obtener el descuento sin IVA
                    $discountNet[$i] = intdiv($shares[$i] * 10000 + intdiv(10000 + $vat, 2), 10000 + $vat);
                }
            }
        }

        // 3. Cada línea con su descuento (nunca por encima de su base)
        $finalLines = [];
        $net = 0;
        $vat = 0;

        foreach ($lines as $i => $line) {
            $lineDiscount = min($discountNet[$i], $base[$i]['net']);
            $totals = $this->lineTotals($line, $lineDiscount);

            $finalLines[] = array_merge($line, [
                'discount_net' => $lineDiscount,
                'totals' => $totals,
            ]);

            $net += $totals['net'];
            $vat += $totals['vat'];
        }

        return [
            'lines' => $finalLines,
            'net' => $net,
            'vat' => $vat,
            'total' => $net + $vat,
            'base_total' => $baseTotal,
            'discount_gross' => $baseTotal - ($net + $vat),
        ];
    }

    private function lineTotals(array $line, int $discountNetCents): array
    {
        return Price::line(
            (string) $line['item']->quantity,
            (string) $line['product']->price_net,
            (string) ($line['preparation']?->extra_price_net ?? '0'),
            $discountNetCents,
            (string) $line['product']->vat_rate,
        );
    }

    // Reparte un importe en proporción a unos pesos, sin perder ni inventar céntimos
    // (método del mayor resto): la suma de las partes es siempre exactamente el importe.
    // @param array<int, int> $weights
    // @return array<int, int>
    private function allocate(int $amount, array $weights): array
    {
        $total = array_sum($weights);
        $shares = [];
        $remainders = [];

        foreach ($weights as $i => $weight) {
            $shares[$i] = intdiv($amount * $weight, $total);
            $remainders[$i] = ($amount * $weight) % $total;
        }

        $left = $amount - array_sum($shares);

        // Los céntimos que sobran van a las partes con mayor resto
        arsort($remainders);

        foreach (array_keys($remainders) as $i) {
            if ($left <= 0) {
                break;
            }

            $shares[$i]++;
            $left--;
        }

        return $shares;
    }
}