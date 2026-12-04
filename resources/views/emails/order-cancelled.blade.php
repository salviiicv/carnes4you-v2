@use('App\Support\Price')

<!DOCTYPE html>
<html lang="es">
<body style="margin:0; padding:0; background:#f5f5f5; font-family:Arial, Helvetica, sans-serif; color:#262626;">
    <div style="max-width:560px; margin:0 auto; padding:24px;">

        <p style="font-size:22px; font-weight:bold; color:#b91c1c; margin:0 0 16px;">carnes4you</p>

        <div style="background:#ffffff; border:1px solid #e5e5e5; border-radius:8px; padding:24px;">
            <h1 style="font-size:20px; margin:0 0 8px;">Hemos tenido que cancelar tu pedido</h1>

            <p style="margin:0 0 16px; line-height:1.5;">
                Hola {{ $order->customer_name }}, sentimos comunicarte que no hemos podido preparar tu pedido
                <strong>{{ $order->order_number }}</strong>.
            </p>

            <div style="background:#f5f5f5; border-radius:6px; padding:12px 14px; margin:0 0 16px; font-size:14px; line-height:1.5;">
                <strong>Motivo:</strong> {{ $reason }}
            </div>

            <p style="margin:0 0 16px; line-height:1.5;">
                Te hemos reembolsado <strong>{{ Price::format(Price::toUnits((string) $order->total_gross, 2)) }}</strong>
                en la misma tarjeta con la que pagaste. Según tu banco, puede tardar de 5 a 10 días hábiles en aparecer en tu cuenta.
            </p>

            <p style="margin:0; font-size:13px; color:#737373; line-height:1.5;">
                Lamentamos las molestias. Si tienes cualquier duda, puedes llamarnos a la tienda
                @if ($order->store->phone) ({{ $order->store->phone }}) @endif.
            </p>
        </div>
    </div>
</body>
</html>