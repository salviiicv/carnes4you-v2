@use('App\Support\Price')
@use('App\Enums\UnitType')

<!DOCTYPE html>
<html lang="es">
<body style="margin:0; padding:0; background:#f5f5f5; font-family:Arial, Helvetica, sans-serif; color:#262626;">
    <div style="max-width:560px; margin:0 auto; padding:24px;">

        <p style="font-size:22px; font-weight:bold; color:#b91c1c; margin:0 0 16px;">carnes4you</p>

        <div style="background:#ffffff; border:1px solid #e5e5e5; border-radius:8px; padding:24px;">
            <h1 style="font-size:20px; margin:0 0 8px;">¡Tu pedido está listo!</h1>

            <p style="margin:0 0 16px; line-height:1.5;">
                Hola {{ $order->customer_name }}, tu pedido <strong>{{ $order->order_number }}</strong> ya está preparado y te espera en la tienda.
            </p>

            <div style="background:#fef3c7; border:1px solid #fde68a; border-radius:6px; padding:12px 14px; margin:0 0 16px; font-size:14px; line-height:1.5;">
                Te lo reservamos hasta el
                <strong>{{ $order->expires_at->timezone('Europe/Madrid')->format('d/m/Y \a \l\a\s H:i') }}</strong>.
                Pasado ese momento, el pedido se considera no recogido.
            </div>

            <h2 style="font-size:16px; margin:0 0 4px;">Dónde recogerlo</h2>
            <p style="margin:0 0 16px; line-height:1.5;">
                <strong>{{ $order->store->name }}</strong><br>
                {{ $order->store->street }}, {{ $order->store->postal_code }} {{ $order->store->city }}
                @if ($order->store->phone) <br>Tel. {{ $order->store->phone }} @endif
            </p>

            <h2 style="font-size:16px; margin:0 0 4px;">Tu pedido</h2>
            <table style="width:100%; border-collapse:collapse; font-size:14px;">
                @foreach ($order->items as $item)
                    <tr>
                        <td style="padding:6px 0; border-bottom:1px solid #f0f0f0;">
                            {{ $item->product_name }}
                            <span style="color:#737373;">
                                · {{ Price::quantityLabel((string) $item->quantity, UnitType::from($item->unit_type)) }}
                                @if ($item->preparation_name) · {{ $item->preparation_name }} @endif
                            </span>
                        </td>
                    </tr>
                @endforeach
            </table>

            <p style="margin:16px 0 0; font-size:13px; color:#737373;">
                Ya está pagado ({{ Price::format(Price::toUnits((string) $order->total_gross, 2)) }}): solo tienes que venir a recogerlo.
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