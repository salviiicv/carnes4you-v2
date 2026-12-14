<?php

namespace App\Filament\Tienda\Resources\Orders;

use App\Enums\FulfillmentStatus;
use App\Enums\HistoryStatusType;
use App\Enums\OrderPaymentStatus;
use App\Enums\UnitType;
use App\Filament\Tienda\Resources\Orders\Pages\ListOrders;
use App\Filament\Tienda\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Support\Price;
use App\Support\StoreAccess;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OrderResource extends Resource
{
    private const TIMEZONE = 'Europe/Madrid';

    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static ?string $modelLabel = 'pedido';

    protected static ?string $pluralModelLabel = 'pedidos';

    protected static ?string $recordTitleAttribute = 'order_number';

    // Cada empleado solo ve los pedidos de sus tiendas; el administrador, todos
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $storeIds = StoreAccess::storeIds(auth()->user());

        return $storeIds === null ? $query : $query->whereIn('store_id', $storeIds);
    }

    // No se crean ni se editan pedidos a mano
    public static function canCreate(): bool
    {
        return false;
    }

    // Número de pedidos nuevos esperando en el menú
    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()
            ->where('fulfillment_status', FulfillmentStatus::Received->value)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('store')->withCount('items'))
            ->poll('30s')
            ->columns([
                TextColumn::make('order_number')
                    ->label('Pedido')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('placed_at')
                    ->label('Hecho el')
                    ->dateTime('d/m/Y H:i', self::TIMEZONE)
                    ->sortable(),

                TextColumn::make('customer_name')
                    ->label('Cliente')
                    ->placeholder('Mostrador')
                    ->searchable(),

                TextColumn::make('store.name')
                    ->label('Tienda'),

                TextColumn::make('items_count')
                    ->label('Líneas'),

                TextColumn::make('total_gross')
                    ->label('Total')
                    ->money('EUR', locale: 'es')
                    ->sortable(),

                TextColumn::make('payment_status')
                    ->label('Pago')
                    ->badge(),

                TextColumn::make('fulfillment_status')
                    ->label('Estado')
                    ->badge(),

                TextColumn::make('cancellation_pending')
                    ->label('Cancelación')
                    ->state(fn (Order $record): ?string =>
                        $record->cancellation_requested_at !== null
                        && $record->payment_status === OrderPaymentStatus::Paid
                            ? 'Cancelación pendiente'
                            : null
                    )
                    ->badge()
                    ->color('warning')
                    ->placeholder('—'),

                TextColumn::make('expires_at')
                    ->label('Reservado hasta')
                    ->dateTime('d/m/Y H:i', self::TIMEZONE)
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            // Los más antiguos primero: es la cola de trabajo de la tienda
            ->defaultSort('placed_at')
            ->filters([
                SelectFilter::make('fulfillment_status')
                    ->label('Estado')
                    ->options(FulfillmentStatus::class)
                    ->multiple()
                    ->default([
                        FulfillmentStatus::Received->value,
                        FulfillmentStatus::Preparing->value,
                        FulfillmentStatus::Ready->value,
                    ]),

                SelectFilter::make('store_id')
                    ->label('Tienda')
                    ->relationship('store', 'name')
                    ->visible(fn (): bool => auth()->user()?->isAdmin() ?? false),
            ])
            ->recordActions([
                ViewAction::make(),
                ...OrderActions::all(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pedido')
                    ->columns(3)
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('order_number')->label('Número'),
                        TextEntry::make('fulfillment_status')->label('Estado')->badge(),
                        TextEntry::make('payment_status')->label('Pago')->badge(),
                        TextEntry::make('placed_at')->label('Hecho el')->dateTime('d/m/Y H:i', self::TIMEZONE),
                        TextEntry::make('store.name')->label('Tienda de recogida'),
                        TextEntry::make('expires_at')->label('Reservado hasta')->dateTime('d/m/Y H:i', self::TIMEZONE)->placeholder('—'),
                    ]),

                Section::make('Solicitud de cancelación')
                    ->columns(3)
                    ->columnSpanFull()
                    ->visible(fn (Order $record): bool =>
                        $record->cancellation_requested_at !== null
                    )
                    ->components([
                        TextEntry::make('cancellation_pending')
                            ->label('Estado de la cancelación')
                            ->state(fn (Order $record): string =>
                                $record->payment_status === OrderPaymentStatus::Refunded
                                    ? 'Completada'
                                    : 'Pendiente de revisión'
                            )
                            ->badge()
                            ->color(fn (Order $record): string =>
                                $record->payment_status === OrderPaymentStatus::Refunded
                                    ? 'success'
                                    : 'warning'
                            ),

                        TextEntry::make('cancellation_requested_at')
                            ->label('Fecha de solicitud')
                            ->dateTime('d/m/Y H:i', self::TIMEZONE),

                        TextEntry::make('cancellationRequestedBy.name')
                            ->label('Solicitada por'),

                        TextEntry::make('cancellation_reason')
                            ->label('Motivo')
                            ->columnSpanFull(),
                    ]),

                Section::make('Cliente')
                    ->columns(3)
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('customer_name')->label('Nombre')->placeholder('Mostrador'),
                        TextEntry::make('customer_phone')->label('Teléfono')->placeholder('—'),
                        TextEntry::make('customer_email')->label('Email')->placeholder('—'),
                        TextEntry::make('customer_notes')->label('Notas del cliente')->placeholder('—')->columnSpanFull(),
                    ]),

                Section::make('Productos')
                    ->columnSpanFull()
                    ->components([
                        RepeatableEntry::make('items')
                            ->label('')
                            ->columns(5)
                            ->schema([
                                TextEntry::make('product_name')->label('Producto'),
                                TextEntry::make('quantity')
                                    ->label('Cantidad')
                                    ->state(fn ($record): string => Price::quantityLabel((string) $record->quantity, UnitType::from($record->unit_type))),
                                TextEntry::make('preparation_name')->label('Preparación')->placeholder('—'),
                                TextEntry::make('notes')->label('Nota')->placeholder('—'),
                                TextEntry::make('total_gross')->label('Importe')->money('EUR', locale: 'es'),
                            ]),
                    ]),

                Section::make('Importes')
                    ->columns(4)
                    ->columnSpanFull()
                    ->components([
                        TextEntry::make('subtotal_net')->label('Base imponible')->money('EUR', locale: 'es'),
                        TextEntry::make('tax_amount')->label('IVA')->money('EUR', locale: 'es'),
                        TextEntry::make('discount_amount')
                            ->label(fn (Order $record): string => $record->discount_code ? 'Descuento (' . $record->discount_code . ')' : 'Descuento')
                            ->money('EUR', locale: 'es'),
                        TextEntry::make('total_gross')->label('Total')->money('EUR', locale: 'es'),
                    ]),

                Section::make('Historial')
                    ->collapsed()
                    ->columnSpanFull()
                    ->components([
                        RepeatableEntry::make('statusHistories')
                            ->label('')
                            ->columns(3)
                            ->schema([
                                TextEntry::make('created_at')->label('Cuándo')->dateTime('d/m/Y H:i', self::TIMEZONE),
                                TextEntry::make('to_status')
                                    ->label('Estado')
                                    ->formatStateUsing(function ($state, $record): string {
                                        $enum = $record->status_type === HistoryStatusType::Payment
                                            ? OrderPaymentStatus::tryFrom($state)
                                            : FulfillmentStatus::tryFrom($state);

                                        return $enum?->getLabel() ?? $state;
                                    }),
                                TextEntry::make('note')->label('Nota')->placeholder('—'),
                            ]),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}