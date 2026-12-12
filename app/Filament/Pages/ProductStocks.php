<?php

namespace App\Filament\Pages;

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Store;
use App\Services\StockService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ProductStocks extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon =
        Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup =
        'Inventario';

    protected static ?string $navigationLabel = 'Existencias';

    protected static ?string $title = 'Existencias';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'existencias';

    protected string $view = 'filament.pages.product-stocks';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                ProductStock::query()
                    ->with([
                        'store' => fn ($query) => $query->withTrashed(),
                        'product' => fn ($query) => $query->withTrashed(),
                    ])
                    ->leftJoinSub(
                        app(StockService::class)->availabilityQuery(),
                        'availability',
                        function ($join): void {
                            $join
                                ->on(
                                    'availability.store_id',
                                    '=',
                                    'product_stocks.store_id'
                                )
                                ->on(
                                    'availability.product_id',
                                    '=',
                                    'product_stocks.product_id'
                                );
                        }
                    )
                    ->select('product_stocks.*')
                    ->selectRaw(
                        'COALESCE(availability.reserved_quantity, 0)
                            AS reserved_quantity'
                    )
                    ->selectRaw(
                        'COALESCE(availability.expired_quantity, 0)
                            AS expired_quantity'
                    )
                    ->selectRaw(
                        'COALESCE(availability.available_quantity, 0)
                            AS available_quantity'
                    )
            )
            ->columns([
                TextColumn::make('store.name')
                    ->label('Tienda')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('product.name')
                    ->label('Producto')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('product.sku')
                    ->label('SKU')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('quantity')
                    ->label('Stock físico')
                    ->formatStateUsing(
                        fn ($state, ProductStock $record): string => $this->formatQuantity($state, $record)
                    )
                    ->sortable(),

                TextColumn::make('reserved_quantity')
                    ->label('Reservado')
                    ->formatStateUsing(
                        fn ($state, ProductStock $record): string => $this->formatQuantity($state, $record)
                    )
                    ->color('warning')
                    ->sortable(),

                TextColumn::make('expired_quantity')
                    ->label('Caducado')
                    ->formatStateUsing(
                        fn ($state, ProductStock $record): string => $this->formatQuantity($state, $record)
                    )
                    ->color('danger')
                    ->sortable(),

                TextColumn::make('available_quantity')
                    ->label('Disponible')
                    ->formatStateUsing(
                        fn ($state, ProductStock $record): string => $this->formatQuantity($state, $record)
                    )
                    ->weight('bold')
                    ->sortable(),

                TextColumn::make('low_stock_threshold')
                    ->label('Umbral de stock bajo')
                    ->placeholder('Sin configurar')
                    ->formatStateUsing(
                        fn ($state, ProductStock $record): string => $this->formatQuantity($state, $record)
                    )
                    ->sortable(),

                TextColumn::make('stock_status')
                    ->label('Estado')
                    ->state(
                        fn (ProductStock $record): string => $this->stockStatus($record)
                    )
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Sin existencias' => 'danger',
                        'Stock bajo' => 'warning',
                        'Disponible' => 'success',
                        default => 'gray',
                    }),

                TextColumn::make('updated_at')
                    ->label('Última actualización')
                    ->dateTime('d/m/Y H:i')
                    ->timezone('Europe/Madrid')
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('store_id')
                    ->attribute('product_stocks.store_id')
                    ->label('Tienda')
                    ->options(
                        fn (): array => Store::withTrashed()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all()
                    )
                    ->searchable(),

                SelectFilter::make('product_id')
                    ->attribute('product_stocks.product_id')
                    ->label('Producto')
                    ->options(
                        fn (): array => Product::withTrashed()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all()
                    )
                    ->searchable(),

                SelectFilter::make('stock_status')
                    ->label('Estado de existencias')
                    ->options([
                        'empty' => 'Sin existencias',
                        'low' => 'Stock bajo',
                        'available' => 'Disponible',
                        'unconfigured' => 'Sin umbral',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $available = 'COALESCE(availability.available_quantity, 0)';

                        return match ($data['value'] ?? null) {
                            'empty' => $query
                                ->whereRaw("$available = 0"),

                            'low' => $query
                                ->whereRaw("$available > 0")
                                ->whereNotNull('low_stock_threshold')
                                ->whereRaw("$available <= low_stock_threshold"),

                            'available' => $query
                                ->whereRaw("$available > 0")
                                ->whereNotNull('low_stock_threshold')
                                ->whereRaw("$available > low_stock_threshold"),

                            'unconfigured' => $query
                                ->whereRaw("$available > 0")
                                ->whereNull('low_stock_threshold'),

                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                Action::make('configureThreshold')
                    ->label('Configurar umbral')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->modalHeading('Configurar umbral de stock bajo')
                    ->modalDescription(
                        fn (ProductStock $record): string => $record->product->name
                            .' — '
                            .$record->store->name
                    )
                    ->modalSubmitActionLabel('Guardar umbral')
                    ->fillForm(
                        fn (ProductStock $record): array => [
                            'low_stock_threshold' => match (true) {
                                $record->low_stock_threshold === null => null,
                                $record->product->unit_type->value === 'unit' => (string) (int) $record->low_stock_threshold,
                                default => $record->low_stock_threshold,
                            },
                        ]
                    )
                    ->schema([
                        TextInput::make('low_stock_threshold')
                            ->label('Umbral de stock bajo')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(9999999.999)
                            ->step(
                                fn (ProductStock $record): float => $record->product->unit_type->value === 'unit'
                                        ? 1
                                        : 0.001
                            )
                            ->rules(
                                fn (ProductStock $record): array => $record->product->unit_type->value === 'unit'
                                        ? ['nullable', 'integer']
                                        : ['nullable', 'decimal:0,3']
                            )
                            ->suffix(
                                fn (ProductStock $record): string => $record->product->unit_type->value === 'unit'
                                        ? 'ud.'
                                        : 'kg'
                            )
                            ->helperText(
                                'Deja el campo vacío para desactivar el aviso de stock bajo.'
                            ),
                    ])
                    ->action(function (
                        ProductStock $record,
                        array $data,
                    ): void {
                        $threshold = $data['low_stock_threshold'] ?? null;

                        app(StockService::class)->setLowStockThreshold(
                            storeId: $record->store_id,
                            productId: $record->product_id,
                            threshold: filled($threshold)
                                ? (string) $threshold
                                : null,
                        );

                        Notification::make()
                            ->title('Umbral actualizado correctamente')
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([])
            ->defaultSort('product_stocks.store_id')
            ->defaultKeySort(false)
            ->emptyStateHeading('No hay existencias registradas')
            ->emptyStateDescription(
                'Las existencias aparecerán al registrar entradas de mercancía.'
            );
    }

    public function getTableRecordKey(Model|array $record): string
    {
        return $record->getKey();
    }

    protected function resolveTableRecord(?string $key): Model|array|null
    {
        if (
            $key === null
            || ! preg_match('/^([1-9]\d*):([1-9]\d*)$/D', $key, $matches)
        ) {
            return null;
        }

        return ProductStock::query()
            ->with([
                'store' => fn ($query) => $query->withTrashed(),
                'product' => fn ($query) => $query->withTrashed(),
            ])
            ->where('store_id', $matches[1])
            ->where('product_id', $matches[2])
            ->first();
    }

    private function formatQuantity(
        mixed $quantity,
        ProductStock $record,
    ): string {
        $isUnit = $record->product->unit_type->value === 'unit';

        return number_format(
            (float) $quantity,
            $isUnit ? 0 : 3,
            ',',
            '.',
        ).($isUnit ? ' ud.' : ' kg');
    }

    private function stockStatus(ProductStock $record): string
    {
        $available = (float) $record->available_quantity;

        if ($available <= 0) {
            return 'Sin existencias';
        }

        if ($record->low_stock_threshold === null) {
            return 'Sin umbral';
        }

        if ($available <= (float) $record->low_stock_threshold) {
            return 'Stock bajo';
        }

        return 'Disponible';
    }
}
