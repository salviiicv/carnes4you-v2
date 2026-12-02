@use('App\Support\Price')
@use('App\Support\Settings')
@use('App\Enums\UnitType')

<!DOCTYPE html>
<html lang="es">
<body style="margin:0; padding:0; background:#f5f5f5; font-family:Arial, Helvetica, sans-serif; color:#262626;">
    <div style="max-width:560px; margin:0 auto; padding:24px;">

        <p style="font-size:22px; font-weight:bold; color:#b91c1c; margin:0 0 16px;">carnes4you</p>

        <div style="background:#ffffff; border:1px solid #e5e5e5; border-radius:8px; padding:24px;">
            <h1 style="font-size:20px; margin:0 0 8px;">¡Gracias por tu pedido, {{ $order->user?->name ?? 'cliente' }}!</h1>

            <p style="margin:0 0 16px; line-height:1.5;">
                Hemos recibido tu pago y tu pedido <strong>{{ $order->order_number }}</strong> ya está en marcha.
                Te avisaremos por email en cuanto esté listo para recoger.
            </p>

            <table style="width:100%; border-collapse:collapse; font-size:14px;">
                @foreach ($order->items as $item)
                    <tr>
                        <td style="padding:8px 0; border-bottom:1px solid #f0f0f0;">
                            <strong>{{ $item->product_name }}</strong><br>
                            <span style="color:#737373;">
                                {{ Price::quantityLabel((string) $item->quantity, UnitType::from($item->unit_type)) }}
                                @if ($item->preparation_name) · {{ $item->preparation_name }} @endif
                            </span>
                        </td>
                        <td style="padding:8px 0; border-bottom:1px solid #f0f0f0; text-align:right; white-space:nowrap;">
                            {{ Price::format(Price::toUnits((string) $item->total_gross, 2)) }}
                        </td>
                    </tr>
                @endforeach

                @if ($order->discount_code)
                    <tr>
                        <td style="padding:8px 0; color:#15803d;">Descuento ({{ $order->discount_code }})</td>
                        <td style="padding:8px 0; text-align:right; color:#15803d;">−{{ Price::format(Price::toUnits((string) $order->discount_amount, 2)) }}</td>
                    </tr>
                @endif

                <tr>
                    <td style="padding:12px 0 0; font-size:16px;"><strong>Total pagado (IVA incluido)</strong></td>
                    <td style="padding:12px 0 0; text-align:right; font-size:16px;"><strong>{{ Price::format(Price::toUnits((string) $order->total_gross, 2)) }}</strong></td>
                </tr>
            </table>

            <h2 style="font-size:16px; margin:24px 0 4px;">Dónde recogerlo</h2>
            <p style="margin:0; line-height:1.5;">
                <strong>{{ $order->store->name }}</strong><br>
                {{ $order->store->street }}, {{ $order->store->postal_code }} {{ $order->store->city }}
                @if ($order->store->phone) <br>Tel. {{ $order->store->phone }} @endif
            </p>

            <p style="margin:16px 0 0; font-size:13px; color:#737373; line-height:1.5;">
                Cuando el pedido esté listo, lo reservaremos para ti durante {{ Settings::int('pickup_hold_hours', 24) }} horas.
            </p>

            <p style="margin:24px 0 0;">
                <a href="{{ route('orders.show', $order->order_number) }}" style="display:inline-block; background:#b91c1c; color:#ffffff; text-decoration:none; padding:10px 18px; border-radius:6px; font-weight:bold;">
                    Ver mi pedido
                </a>
            </p>
        </div>
    </div>
</body>
</html>