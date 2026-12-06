<?php

namespace App\Support;

use App\Enums\UnitType;
use App\Models\Product;

// Cálculo de precios con números enteros, nunca con decimales de coma flotante:
// así la web, el TPV y la factura dan siempre los mismos céntimos.
final class Price
{
    // Cantidad máxima por línea, en milésimas (100 kg o 100 unidades)
    public const MAX_QUANTITY = 100000;

    // Precio con IVA de un producto, en céntimos
    public static function grossCents(Product $product): int
    {
        return self::grossFromNet((string) $product->price_net, (string) $product->vat_rate);
    }

    // Precio con IVA, en céntimos, a partir de un importe sin IVA (4 decimales) y un tipo de IVA.
    // Se redondea a 2 decimales y el 0,5 sube.
    public static function grossFromNet(string $net, string $vatRate): int
    {
        $netUnits = self::toUnits($net, 4);      // diezmilésimas de euro
        $vatUnits = self::toUnits($vatRate, 2);  // centésimas de punto porcentual

        // net/10000 € × (1 + vat/10000) × 100 céntimos = net × (10000 + vat) / 1.000.000
        return intdiv($netUnits * (10000 + $vatUnits) + 500000, 1000000);
    }

    // Una línea de pedido, regla de la sección 3 del diseño:
    //   neto  = redondear(cantidad × precio neto unitario + extra de preparación − descuento)
    //   IVA   = redondear(neto × tipo / 100)
    //   total = neto + IVA
    // Devuelve céntimos. El descuento va en céntimos sin IVA.
    // @return array{net: int, vat: int, gross: int}
    public static function line(string $quantity, string $unitNet, string $extraNet, int $discountNetCents, string $vatRate): array
    {
        $quantityUnits = self::toUnits($quantity, 3);  // milésimas
        $unitUnits = self::toUnits($unitNet, 4);       // diezmilésimas de euro
        $extraUnits = self::toUnits($extraNet, 4);     // diezmilésimas de euro
        $vatUnits = self::toUnits($vatRate, 2);        // centésimas de punto porcentual

        // Todo en diezmillonésimas de euro (1e-7): cantidad × precio, extra y descuento
        $raw = $quantityUnits * $unitUnits + $extraUnits * 1000 - $discountNetCents * 100000;

        $net = $raw <= 0 ? 0 : intdiv($raw + 50000, 100000);
        $vat = intdiv($net * $vatUnits + 5000, 10000);

        return ['net' => $net, 'vat' => $vat, 'gross' => $net + $vat];
    }

    // 1290 => "12,90 €" y -100 => "-1,00 €"
    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.') . ' €';
    }

    // 1173 => "11.73" y -100 => "-1.00" (para guardar en la base de datos)
    public static function centsToDecimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return $sign . sprintf('%d.%02d', intdiv($abs, 100), $abs % 100);
    }

    // Lee un importe escrito por una persona ("150", "12,5", "12.50") y lo devuelve en céntimos.
    // Devuelve null si no es un importe válido.
    public static function parseMoney(string $input): ?int
    {
        $value = str_replace(',', '.', trim($input));

        if (! preg_match('/^\d{1,7}(\.\d{1,2})?$/', $value)) {
            return null;
        }

        return self::toUnits($value, 2);
    }

    // Unidad para mostrar junto al precio
    public static function unitLabel(Product $product): string
    {
        return $product->unit_type === UnitType::Kg ? 'kg' : 'ud';
    }

    // "0.250" kg => "250 g", "1.500" kg => "1,5 kg", "1.000" ud => "1 ud"
    public static function quantityLabel(string $quantity, UnitType $unit): string
    {
        $thousandths = self::toUnits($quantity, 3);

        if ($unit === UnitType::Kg && $thousandths < 1000) {
            return $thousandths . ' g';
        }

        return self::quantityInput($quantity) . ($unit === UnitType::Kg ? ' kg' : ' ud');
    }

    // "0.250" => "0,25" (para rellenar un campo de cantidad)
    public static function quantityInput(string $quantity): string
    {
        $thousandths = self::toUnits($quantity, 3);

        return rtrim(rtrim(number_format($thousandths / 1000, 3, ',', ''), '0'), ',');
    }

    // Lee lo que escribe el cliente ("0,5", "1.25", "2") y lo devuelve como "0.500".
    // Devuelve null si no es un número válido o es cero.
    public static function parseQuantity(string $input): ?string
    {
        $value = str_replace(',', '.', trim($input));

        if (! preg_match('/^\d{1,5}(\.\d{1,3})?$/', $value)) {
            return null;
        }

        $thousandths = self::toUnits($value, 3);

        return $thousandths > 0 ? self::fromThousandths($thousandths) : null;
    }

    // ¿Es una cantidad que se puede vender de este producto?
    // Debe ser al menos la mínima y subir de salto en salto (mínimo + k × salto).
    public static function isValidQuantity(Product $product, string $quantity): bool
    {
        $units = self::toUnits($quantity, 3);
        $min = self::toUnits((string) $product->min_quantity, 3);
        $step = self::toUnits((string) $product->step_quantity, 3);

        return $units >= $min
            && $units <= self::MAX_QUANTITY
            && $step > 0
            && ($units - $min) % $step === 0;
    }

    // "0.500" + "0.250" => "0.750"
    public static function addQuantities(string $a, string $b): string
    {
        return self::fromThousandths(self::toUnits($a, 3) + self::toUnits($b, 3));
    }

    // "11.7273" con 4 decimales => 117273. Sin pasar por float.
    public static function toUnits(string $value, int $decimals): int
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad(substr($fraction, 0, $decimals), $decimals, '0');

        return (int) ($whole . $fraction);
    }

    // 750 => "0.750"
    private static function fromThousandths(int $thousandths): string
    {
        return sprintf('%d.%03d', intdiv($thousandths, 1000), $thousandths % 1000);
    }
}