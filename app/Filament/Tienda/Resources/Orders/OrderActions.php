<?php

namespace App\Filament\Tienda\Resources\Orders;

use App\Enums\FulfillmentStatus;
use App\Enums\StockReservationStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\UnitType;
use App\Models\Order;
use App\Models\StockReservation;
use App\Services\OrderStatusService;
use App\Services\StockService;
use App\Support\Price;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class OrderActions
{
    /** @return array<int, Action> */
    public static function all(): array
    {
        return [
            self::startPreparing(),
            self::markReady(),
            self::markCompleted(),
            self::cancel(),
            self::resolveReservation(),
        ];
    }

    public static function startPreparing(): Action
    {
        return Action::make('startPreparing')
            ->label('Empezar a preparar')
            ->icon(Heroicon::OutlinedPlay)
            ->color('info')
            ->visible(fn (Order $record): bool =>
                $record->cancellation_requested_at === null
                && $record->fulfillment_status === FulfillmentStatus::Received
            )
            ->action(fn (Order $record) => self::run(
                $record,
                fn (OrderStatusService $service) => $service->startPreparing($record, auth()->user()),
                'Pedido en preparación',
            ));
    }

    public static function markReady(): Action
    {
        return Action::make('markReady')
            ->label('Marcar como listo')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (Order $record): bool =>
                $record->cancellation_requested_at === null
                && in_array($record->fulfillment_status, [
                    FulfillmentStatus::Received,
                    FulfillmentStatus::Preparing,
                ], true)
            )
            ->requiresConfirmation()
            ->modalDescription('Se avisará al cliente por email y el pedido quedará reservado.')
            ->action(fn (Order $record) => self::run(
                $record,
                fn (OrderStatusService $service) => $service->markReady($record, auth()->user()),
                'Pedido listo. Se ha avisado al cliente.',
            ));
    }

    public static function markCompleted(): Action
    {
        return Action::make('markCompleted')
            ->label('Entregado al cliente')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('gray')
            ->visible(fn (Order $record): bool =>
                $record->cancellation_requested_at === null
                && $record->fulfillment_status === FulfillmentStatus::Ready
            )
            ->requiresConfirmation()
            ->action(fn (Order $record) => self::run(
                $record,
                fn (OrderStatusService $service) => $service->markCompleted($record, auth()->user()),
                'Pedido entregado',
            ));
    }

    public static function cancel(): Action
    {
        return Action::make('cancelByStore')
            ->databaseTransaction(false)
            ->label(fn (Order $record): string =>
                $record->cancellation_requested_at !== null
                    ? 'Reintentar cancelación'
                    : 'Cancelar y reembolsar'
            )
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Order $record): bool => $record->payment_status === OrderPaymentStatus::Paid
                && in_array($record->fulfillment_status, [FulfillmentStatus::Received, FulfillmentStatus::Preparing, FulfillmentStatus::Ready], true))
            ->requiresConfirmation()
            ->modalHeading('Cancelar el pedido y reembolsar al cliente')
            ->modalDescription(fn (Order $record): string =>
                $record->cancellation_requested_at !== null
                    ? 'Este pedido tiene una cancelación pendiente. Se comprobará el estado del reembolso en Stripe antes de continuar.'
                    : 'Se devolverá el importe completo a la tarjeta del cliente y se le avisará por email. No se puede deshacer.'
            )
            ->schema([
                Textarea::make('reason')
                    ->label('Motivo (se le muestra al cliente)')
                    ->default(fn (Order $record): ?string =>
                        $record->cancellation_reason
                    )
                    ->readOnly(fn (Order $record): bool =>
                        $record->cancellation_requested_at !== null
                    )
                    ->required()
                    ->maxLength(255)
                    ->rows(2),
            ])
            ->action(fn (Order $record, array $data) => self::run(
                $record,
                fn (OrderStatusService $service) => $service->cancelByStore($record, auth()->user(), $data['reason']),
                'Pedido cancelado y reembolsado',
            ));
    }

    public static function resolveReservation(): Action
    {
        return Action::make('resolveReservation')
            ->label('Resolver mercancía reservada')
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color('warning')
            ->visible(fn (Order $record): bool =>
                in_array($record->fulfillment_status, [
                    FulfillmentStatus::Cancelled,
                    FulfillmentStatus::NotPickedUp,
                ], true)
                && StockReservation::query()
                    ->whereIn('order_item_id', $record->items()->select('id'))
                    ->where('status', StockReservationStatus::Active->value)
                    ->exists()
            )
            ->modalHeading('Resolver mercancía reservada')
            ->modalDescription(
                'Comprueba el estado de la mercancía antes de decidir '
                .'si puede volver a venderse o debe desecharse. '
                .'Esta operación no modifica el pago del pedido.'
            )
            ->modalSubmitActionLabel('Confirmar resolución')
            ->schema([
                Select::make('reservation_id')
                    ->label('Mercancía reservada')
                    ->options(function (Order $record): array {
                        return StockReservation::query()
                            ->whereIn(
                                'order_item_id',
                                $record->items()->select('id')
                            )
                            ->where(
                                'status',
                                StockReservationStatus::Active->value
                            )
                            ->with(['orderItem', 'batch'])
                            ->orderBy('id')
                            ->get()
                            ->mapWithKeys(function (
                                StockReservation $reservation
                            ): array {
                                $item = $reservation->orderItem;

                                return [
                                    $reservation->id =>
                                        $item->product_name
                                        .' — '.Price::quantityLabel(
                                            (string) $reservation->quantity,
                                            UnitType::from($item->unit_type)
                                        )
                                        .' — Lote '.$reservation->batch->batch_code,
                                ];
                            })
                            ->all();
                    })
                    ->required(),

                Select::make('resolution_type')
                    ->label('Resolución')
                    ->options([
                        'recovered' => 'Recuperar para la venta',
                        'waste' => 'Desechar como merma',
                    ])
                    ->required()
                    ->native(false),

                Textarea::make('reason')
                    ->label('Motivo de la resolución')
                    ->required()
                    ->maxLength(255)
                    ->rows(3),
            ])
            ->action(function (Order $record, array $data): void {
                try {
                    $reservation = StockReservation::query()
                        ->whereIn(
                            'order_item_id',
                            $record->items()->select('id')
                        )
                        ->where(
                            'status',
                            StockReservationStatus::Active->value
                        )
                        ->find($data['reservation_id']);

                    if ($reservation === null) {
                        throw ValidationException::withMessages([
                            'reservation_id' =>
                                'La reserva seleccionada ya no está disponible.',
                        ]);
                    }

                    app(StockService::class)->resolveReservation(
                        reservationId: $reservation->id,
                        by: auth()->user(),
                        resolutionType: $data['resolution_type'],
                        reason: $data['reason'],
                    );

                    $record->refresh();

                    Notification::make()
                        ->title('Mercancía resuelta correctamente')
                        ->success()
                        ->send();
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title(collect($e->errors())->flatten()->first())
                        ->danger()
                        ->send();
                }
            });
    }

    // Ejecuta el cambio y avisa del resultado. Los errores de validación se muestran como aviso rojo.
    private static function run(Order $record, Closure $change, string $success): void
    {
        try {
            $change(app(OrderStatusService::class));

            $record->refresh();

            Notification::make()->title($success)->success()->send();
        } catch (ValidationException $e) {
            // Actualiza el pedido por si se ha registrado una solicitud de cancelación.
            $record->refresh();

            Notification::make()
                ->title(collect($e->errors())->flatten()->first())
                ->danger()
                ->send();
        }
    }
}