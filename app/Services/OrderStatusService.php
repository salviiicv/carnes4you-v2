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
        private StockService $stock,
        private InvoiceService $invoices,
    ) {
    }

    // Recibido -> En preparación
    public function startPreparing(Order $order, User $by): Order
    {
        return $this->transition(
            $order,
            $by,
            [FulfillmentStatus::Received],
            FulfillmentStatus::Preparing,
            'Pedido en preparación',
            function (Order $locked) {
                $this->validateOrderReservations($locked);
            },
        );
    }

    // Recibido o En preparación -> Listo
    public function markReady(Order $order, User $by): Order
    {
        $ready = $this->transition(
            $order,
            $by,
            [FulfillmentStatus::Received, FulfillmentStatus::Preparing],
            FulfillmentStatus::Ready,
            'Pedido listo para recoger',
            function (Order $locked) {
                $this->validateOrderReservations($locked);

                $locked->ready_at = now();
                $locked->expires_at = now()->addHours(
                    Settings::int('pickup_hold_hours', 24)
                );
            },
        );

        $this->send($ready, new OrderReady($ready->load(['items', 'store'])));

        return $ready;
    }

    // Valida todas las reservas de stock antes de preparar un pedido.
    private function validateOrderReservations(Order $order): void
    {
        if ($order->payment_status !== OrderPaymentStatus::Paid) {
            throw ValidationException::withMessages([
                'status' => 'No se puede preparar un pedido que no está pagado.',
            ]);
        }

        $orderItems = $order->items()
            ->orderBy('product_id')
            ->orderBy('id')
            ->get();

        if ($orderItems->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => 'El pedido no contiene líneas de producto.',
            ]);
        }

        foreach ($orderItems as $orderItem) {
            $this->stock->validateForOrderItem($orderItem->id);
        }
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
            function (Order $locked) use ($by) {
                if ($locked->payment_status !== OrderPaymentStatus::Paid) {
                    throw ValidationException::withMessages([
                        'status' => 'No se puede entregar un pedido que no está pagado.',
                    ]);
                }

                $orderItems = $locked->items()
                    ->orderBy('product_id')
                    ->orderBy('id')
                    ->get();

                foreach ($orderItems as $orderItem) {
                    $this->stock->consumeForOrderItem(
                        orderItemId: $orderItem->id,
                        userId: $by->id,
                    );
                }

                $locked->picked_up_at = now();
            },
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

    // Registra la solicitud de cancelación antes de contactar con Stripe.
    private function requestCancellation(Order $order, User $by, string $reason): Order
    {
        $this->authorize($by, $order);

        return DB::transaction(function () use ($order, $by, $reason) {
            $locked = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->fulfillment_status, [
                FulfillmentStatus::Received,
                FulfillmentStatus::Preparing,
                FulfillmentStatus::Ready,
            ], true) || $locked->payment_status !== OrderPaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'status' => 'Este pedido ya no se puede cancelar.',
                ]);
            }

            // Conserva la solicitud original si se está reintentando.
            if ($locked->cancellation_requested_at !== null) {
                return $locked;
            }

            $reason = trim($reason);

            if ($reason === '' || mb_strlen($reason) > 255) {
                throw ValidationException::withMessages([
                    'reason' => 'El motivo debe contener entre 1 y 255 caracteres.',
                ]);
            }

            $locked->forceFill([
                'cancellation_requested_at' => now(),
                'cancellation_requested_by' => $by->id,
                'cancellation_reason' => $reason,
            ])->save();

            return $locked;
        });
    }

    // Cancela y reembolsa un pedido pagado, gestiona sus reservas y avisa al cliente.
    public function cancelByStore(Order $order, User $by, string $reason): Order
    {
        $order = $this->requestCancellation($order, $by, $reason);

        // Utiliza siempre el motivo de la solicitud original.
        $reason = $order->cancellation_reason;

        $cancelled = DB::transaction(function () use ($order, $by, $reason) {
            $locked = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $cancellable = [
                FulfillmentStatus::Received,
                FulfillmentStatus::Preparing,
                FulfillmentStatus::Ready,
            ];

            if (
                ! in_array($locked->fulfillment_status, $cancellable, true)
                || $locked->payment_status !== OrderPaymentStatus::Paid
            ) {
                throw ValidationException::withMessages([
                    'status' => 'Este pedido ya no se puede cancelar.',
                ]);
            }

            $previous = $locked->fulfillment_status;

            if ($locked->invoice_required) {
                $this->invoices->issueForOrder(
                    $locked->id,
                    $locked->invoice_customer,
                );
            }

            // Realiza el reembolso mientras el pedido permanece bloqueado.
            $this->refunds->refundOrder($locked);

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
                'note' => mb_substr('Cancelado por la tienda: '.$reason, 0, 250),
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

            // Libera las reservas únicamente si la preparación no ha comenzado.
            if ($previous === FulfillmentStatus::Received) {
                $orderItems = $locked->items()
                    ->orderBy('product_id')
                    ->orderBy('id')
                    ->get();

                foreach ($orderItems as $orderItem) {
                    $this->stock->releaseForOrderItem($orderItem->id);
                }
            }

            return $locked;
        });

        if ($cancelled->invoice_required) {
            try {
                $this->invoices->rectifyForOrder(
                    $cancelled->id,
                    $reason,
                );
            } catch (Throwable $e) {
                Log::error('No se pudo emitir la factura rectificativa', [
                    'order' => $cancelled->order_number,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->send(
            $cancelled,
            new OrderCancelledByStore(
                $cancelled->load(['items', 'store']),
                $reason
            )
        );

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

            // Impide avanzar un pedido cuya cancelación está en curso
            if ($locked->cancellation_requested_at !== null) {
                throw ValidationException::withMessages([
                    'status' => 'Este pedido tiene una solicitud de cancelación pendiente de resolver.',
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