<?php

namespace App\Services;

use App\Enums\FulfillmentStatus;
use App\Enums\OrderPaymentStatus;
use App\Mail\OrderCancelledByStore;
use App\Mail\OrderReady;
use App\Models\Order;
use App\Models\User;
use App\Support\Settings;
use App\Support\StoreAccess;
use Closure;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

// Los cambios de estado de un pedido pagado, hechos por el personal de la tienda
// (o por el programador de tareas, cuando $by es null).
// Todos bloquean el pedido, comprueban que sigue en el estado esperado y anotan el historial.
class OrderStatusService
{
    public function __construct(
        private RefundService $refunds,
        private DiscountService $discounts,
    ) {
    }

    // Recibido -> En preparación
    public function startPreparing(Order $order, User $by): Order
    {
        return $this->transition($order, $by, [FulfillmentStatus::Received], FulfillmentStatus::Preparing, 'Pedido en preparación');
    }

    // Recibido o En preparación -> Listo. Fija el fin de la reserva y avisa al cliente.
    public function markReady(Order $order, User $by): Order
    {
        $ready = $this->transition(
            $order,
            $by,
            [FulfillmentStatus::Received, FulfillmentStatus::Preparing],
            FulfillmentStatus::Ready,
            'Pedido listo para recoger',
            function (Order $locked) {
                $locked->ready_at = now();
                $locked->expires_at = now()->addHours(Settings::int('pickup_hold_hours', 24));
            },
        );

        $this->send($ready, new OrderReady($ready->load(['items', 'store'])));

        return $ready;
    }

    // Listo -> Entregado
    public function markCompleted(Order $order, User $by): Order
    {
        return $this->transition(
            $order,
            $by,
            [FulfillmentStatus::Ready],
            FulfillmentStatus::Completed,
            'Pedido entregado al cliente',
            fn (Order $locked) => $locked->picked_up_at = now(),
        );
    }

    // Listo -> No recogido (lo hace la tarea programada cuando vence la reserva)
    public function markNotPickedUp(Order $order, ?User $by = null): Order
    {
        return $this->transition(
            $order,
            $by,
            [FulfillmentStatus::Ready],
            FulfillmentStatus::NotPickedUp,
            'No recogido dentro de la reserva',
        );
    }

    // La tienda cancela un pedido ya pagado: se reembolsa, se cancela, se libera el descuento y se avisa.
    public function cancelByStore(Order $order, User $by, string $reason): Order
    {
        $this->authorize($by, $order);

        $order->refresh();

        $cancellable = [FulfillmentStatus::Received, FulfillmentStatus::Preparing, FulfillmentStatus::Ready];

        if (! in_array($order->fulfillment_status, $cancellable, true) || $order->payment_status !== OrderPaymentStatus::Paid) {
            throw ValidationException::withMessages([
                'status' => 'Este pedido ya no se puede cancelar.',
            ]);
        }

        // 1. Primero se devuelve el dinero: si Stripe falla, no se cambia nada
        $this->refunds->refundOrder($order);

        // 2. Después se cambia el pedido
        $cancelled = DB::transaction(function () use ($order, $by, $reason) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->fulfillment_status;

            $locked->forceFill([
                'fulfillment_status' => FulfillmentStatus::Cancelled,
                'payment_status' => OrderPaymentStatus::Refunded,
                'cancelled_at' => now(),
            ])->save();

            $locked->statusHistories()->create([
                'status_type' => 'fulfillment',
                'from_status' => $previous->value,
                'to_status' => FulfillmentStatus::Cancelled->value,
                'changed_by' => $by->id,
                'note' => mb_substr('Cancelado por la tienda: ' . $reason, 0, 250),
            ]);

            $locked->statusHistories()->create([
                'status_type' => 'payment',
                'from_status' => OrderPaymentStatus::Paid->value,
                'to_status' => OrderPaymentStatus::Refunded->value,
                'changed_by' => $by->id,
                'note' => 'Pago reembolsado',
            ]);

            if ($locked->discount_id !== null) {
                $this->discounts->releaseUse($locked->discount_id);
            }

            return $locked;
        });

        $this->send($cancelled, new OrderCancelledByStore($cancelled->load(['items', 'store']), $reason));

        return $cancelled;
    }

    // Cambio de estado genérico y seguro
    private function transition(Order $order, ?User $by, array $from, FulfillmentStatus $to, string $note, ?Closure $fill = null): Order
    {
        $this->authorize($by, $order);

        return DB::transaction(function () use ($order, $by, $from, $to, $note, $fill) {
            // Se bloquea el pedido: dos personas no pueden cambiarlo a la vez
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->fulfillment_status, $from, true)) {
                throw ValidationException::withMessages([
                    'status' => 'Este pedido ya no está en un estado que permita esa acción. Actualiza la pantalla.',
                ]);
            }

            $previous = $locked->fulfillment_status;
            $locked->fulfillment_status = $to;

            if ($fill !== null) {
                $fill($locked);
            }

            $locked->save();

            $locked->statusHistories()->create([
                'status_type' => 'fulfillment',
                'from_status' => $previous->value,
                'to_status' => $to->value,
                'changed_by' => $by?->id,
                'note' => $note,
            ]);

            return $locked;
        });
    }

    // Solo personal activo y solo de las tiendas que puede gestionar. Sin usuario = proceso automático.
    private function authorize(?User $by, Order $order): void
    {
        if ($by === null) {
            return;
        }

        abort_unless(
            ($by->isAdmin() || $by->isEmployee())
            && $by->is_active
            && StoreAccess::canManage($by, $order->store_id),
            403,
        );
    }

    // Un fallo del correo no deshace el cambio de estado
    private function send(Order $order, Mailable $mail): void
    {
        if ($order->customer_email === null) {
            return;
        }

        try {
            Mail::to($order->customer_email)->send($mail);
        } catch (Throwable $e) {
            Log::error('No se pudo enviar el email del pedido', [
                'order' => $order->order_number,
                'mail' => $mail::class,
                'error' => $e->getMessage(),
            ]);
        }
    }
}