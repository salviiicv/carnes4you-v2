<?php

namespace App\Filament\Tienda\Resources\Orders;

use App\Enums\FulfillmentStatus;
use App\Enums\OrderPaymentStatus;
use App\Models\Order;
use App\Services\OrderStatusService;
use Closure;
use Filament\Actions\Action;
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
        ];
    }

    public static function startPreparing(): Action
    {
        return Action::make('startPreparing')
            ->label('Empezar a preparar')
            ->icon(Heroicon::OutlinedPlay)
            ->color('info')
            ->visible(fn (Order $record): bool => $record->fulfillment_status === FulfillmentStatus::Received)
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
            ->visible(fn (Order $record): bool => in_array($record->fulfillment_status, [FulfillmentStatus::Received, FulfillmentStatus::Preparing], true))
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
            ->visible(fn (Order $record): bool => $record->fulfillment_status === FulfillmentStatus::Ready)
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
            ->label('Cancelar y reembolsar')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Order $record): bool => $record->payment_status === OrderPaymentStatus::Paid
                && in_array($record->fulfillment_status, [FulfillmentStatus::Received, FulfillmentStatus::Preparing, FulfillmentStatus::Ready], true))
            ->requiresConfirmation()
            ->modalHeading('Cancelar el pedido y reembolsar al cliente')
            ->modalDescription('Se devolverá el importe completo a la tarjeta del cliente y se le avisará por email. No se puede deshacer.')
            ->schema([
                Textarea::make('reason')
                    ->label('Motivo (se le muestra al cliente)')
                    ->required()
                    ->maxLength(200)
                    ->rows(2),
            ])
            ->action(fn (Order $record, array $data) => self::run(
                $record,
                fn (OrderStatusService $service) => $service->cancelByStore($record, auth()->user(), $data['reason']),
                'Pedido cancelado y reembolsado',
            ));
    }

    // Ejecuta el cambio y avisa del resultado. Los errores de validación se muestran como aviso rojo.
    private static function run(Order $record, Closure $change, string $success): void
    {
        try {
            $change(app(OrderStatusService::class));

            $record->refresh();

            Notification::make()->title($success)->success()->send();
        } catch (ValidationException $e) {
            Notification::make()
                ->title(collect($e->errors())->flatten()->first())
                ->danger()
                ->send();
        }
    }
}