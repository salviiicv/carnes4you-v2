<?php

namespace App\Filament\Resources\StockMovements;

use App\Enums\MovementType;
use App\Filament\Resources\StockMovements\Pages\ManageStockMovements;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Store;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use UnitEnum;

class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Inventario';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'movimiento';

    protected static ?string $pluralModelLabel = 'movimientos';

    protected static ?string $recordTitleAttribute = 'id';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(
                fn (Builder $query) => $query->with([
                    'store' => fn ($query) => $query->withTrashed(),
                    'product' => fn ($query) => $query->withTrashed(),
                    'batch',
                    'user',
                ])
            )
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Fecha y hora')
                    ->dateTime('d/m/Y H:i:s')
                    ->timezone('Europe/Madrid')
                    ->sortable(),

                TextColumn::make('store.name')
                    ->label('Tienda')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('product.name')
                    ->label('Producto')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('batch.batch_code')
                    ->label('Lote')
                    ->searchable()
                    ->placeholder('—'),

                TextColumn::make('movement_type')
                    ->label('Tipo')
                    ->badge()
                    ->formatStateUsing(
                        fn (MovementType $state): string => match ($state) {
                            MovementType::Purchase => 'Compra',
                            MovementType::Sale => 'Venta',
                            MovementType::CustomerReturn => 'Devolución',
                            MovementType::Waste => 'Merma',
                            MovementType::Adjustment => 'Ajuste',
                        }
                    )
                    ->color(
                        fn (MovementType $state): string => match ($state) {
                            MovementType::Purchase => 'success',
                            MovementType::Sale => 'info',
                            MovementType::CustomerReturn => 'success',
                            MovementType::Waste => 'danger',
                            MovementType::Adjustment => 'warning',
                        }
                    ),

                TextColumn::make('quantity')
                    ->label('Cantidad')
                    ->formatStateUsing(
                        function (string $state, StockMovement $record): string {
                            $decimals = $record->product?->unit_type->value === 'unit'
                                ? 0
                                : 3;

                            $quantity = (float) $state;

                            return ($quantity > 0 ? '+' : '')
                                . number_format($quantity, $decimals, ',', '.');
                        }
                    )
                    ->color(
                        fn (string $state): string => (float) $state > 0
                            ? 'success'
                            : 'danger'
                    )
                    ->sortable(),

                TextColumn::make('product.unit_type')
                    ->label('Unidad')
                    ->formatStateUsing(
                        fn ($state): string => $state->value === 'kg'
                            ? 'kg'
                            : 'ud'
                    ),

                TextColumn::make('user.name')
                    ->label('Responsable')
                    ->searchable()
                    ->placeholder('—'),

                TextColumn::make('reason')
                    ->label('Motivo')
                    ->wrap()
                    ->searchable()
                    ->placeholder('—'),

                TextColumn::make('order_item_id')
                    ->label('Línea de pedido')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('store_id')
                    ->label('Tienda')
                    ->options(
                        fn (): array => Store::withTrashed()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all()
                    )
                    ->searchable(),

                SelectFilter::make('product_id')
                    ->label('Producto')
                    ->options(
                        fn (): array => Product::withTrashed()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all()
                    )
                    ->searchable(),

                SelectFilter::make('movement_type')
                    ->label('Tipo de movimiento')
                    ->options([
                        MovementType::Purchase->value => 'Compra',
                        MovementType::Sale->value => 'Venta',
                        MovementType::CustomerReturn->value => 'Devolución',
                        MovementType::Waste->value => 'Merma',
                        MovementType::Adjustment->value => 'Ajuste',
                    ]),

                Filter::make('created_at')
                    ->label('Fecha')
                    ->schema([
                        DatePicker::make('from')
                            ->label('Desde'),

                        DatePicker::make('until')
                            ->label('Hasta')
                            ->afterOrEqual('from'),
                    ])
                    ->query(
                        function (Builder $query, array $data): Builder {
                            return $query
                                ->when(
                                    $data['from'] ?? null,
                                    fn (Builder $query, string $date) => $query
                                        ->where(
                                            'created_at',
                                            '>=',
                                            Carbon::parse($date, 'Europe/Madrid')
                                                ->startOfDay()
                                                ->utc()
                                        )
                                )
                                ->when(
                                    $data['until'] ?? null,
                                    fn (Builder $query, string $date) => $query
                                        ->where(
                                            'created_at',
                                            '<',
                                            Carbon::parse($date, 'Europe/Madrid')
                                                ->addDay()
                                                ->startOfDay()
                                                ->utc()
                                        )
                                );
                        }
                    ),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStockMovements::route('/'),
        ];
    }
}