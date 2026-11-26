<?php

namespace App\Support;

use App\Enums\UnitType;
use App\Models\Product;

// Cálculo de precios con números enteros, nunca con decimales de coma flotante:
// así la web, el TPV y la factura dan siempre los mismos céntimos.
final class Price
{
    // Precio con IVA de un producto, en céntimos
    public static function grossCents(Product $product): int
    {
        return self::grossFromNet((string) $product->price_net, (string) $product->vat_rate);
    }

    // Precio con IVA, en céntimos, a partir de un importe sin IVA (4 decimales) y un tipo de IVA.
    // Regla del precio: se redondea a 2 decimales y el 0.5 sube.
    public static function grossFromNet(string $net, string $vatRate): int
    {
        $netUnits = self::toUnits($net, 4);     // diezmilésimas de euro
        $vatUnits = self::toUnits($vatRate, 2); // centésimas de punto porcentual

        // net/10000 € x (1 + vat/10000) x 100 céntimos = net x (10000 + vat) / 1.000.000
        return intdiv($netUnits * (10000 + $vatUnits) + 500000, 1000000);
    }

    // 1290 => "12,90 €"
    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.') . '€';
    }

    // Unidad para mostrar junto al precio
    public static function unitLabel(Product $product): string
    {
        return $product->unit_type === UnitType::Kg ? 'kg' : 'ud';
    }

    // "0.250" kg => "250 g", "1.500 kg" => "1,5 kg", "1.000" ud => "1 ud"
    public static function quantityLabel(string $quantity, UnitType $unit): string
    {
        $thousandths = self::toUnits($quantity, 3);

        if ($unit === UnitType::Kg && $thousandths < 1000) {
            return $thousandths . ' g';
        }

        $number = rtrim(rtrim(number_format($thousandths / 1000, 3, ',', ''), '0'), ',');

        return $number . ($unit === UnitType::Kg ? ' kg' : ' ud');
    }

    // "11.7273" con 4 decimales => 117273. Sin pasar por float.
    private static function toUnits(string $value, int $decimals): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, $decimals), $decimals, '0');

        return (int) ($whole . $fraction);
    }
}