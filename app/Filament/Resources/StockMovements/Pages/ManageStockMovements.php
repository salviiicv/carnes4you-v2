<?php

namespace App\Filament\Resources\StockMovements\Pages;

use App\Enums\MovementType;
use App\Filament\Resources\StockMovements\StockMovementResource;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockMovement;
use App\Models\Store;
use App\Services\StockService;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Auth;

class ManageStockMovements extends ManageRecords
{
    protected static string $resource = StockMovementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Registrar movimiento')
                ->modalHeading('Registrar movimiento de inventario')
                ->modalSubmitActionLabel('Registrar movimiento')
                ->createAnother(false)
                ->schema([
                    Select::make('store_id')
                        ->label('Tienda')
                        ->options(
                            fn (): array => Store::query()
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all()
                        )
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(function (Set $set): void {
                            $set('product_id', null);
                            $set('batch_id', null);
                            $set('quantity', null);
                        })
                        ->required(),

                    Select::make('product_id')
                        ->label('Producto')
                        ->options(function (Get $get): array {
                            if (! $get('store_id')) {
                                return [];
                            }

                            return Product::query()
                                ->where('is_active', true)
                                ->whereIn(
                                    'id',
                                    ProductBatch::query()
                                        ->where('store_id', $get('store_id'))
                                        ->select('product_id')
                                )
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all();
                        })
                        ->searchable()
                        ->live()
                        ->disabled(fn (Get $get): bool => ! $get('store_id'))
                        ->afterStateUpdated(function (Set $set): void {
                            $set('batch_id', null);
                            $set('quantity', null);
                        })
                        ->required(),

                    Select::make('batch_id')
                        ->label('Lote')
                        ->options(function (Get $get): array {
                            if (! $get('store_id') || ! $get('product_id')) {
                                return [];
                            }

                            return ProductBatch::query()
                                ->where('store_id', $get('store_id'))
                                ->where('product_id', $get('product_id'))
                                ->orderBy('received_at')
                                ->orderBy('id')
                                ->get()
                                ->mapWithKeys(function (ProductBatch $batch): array {
                                    return [
                                        $batch->id => $batch->batch_code
                                            . ' — Disponible: '
                                            . $batch->quantity_remaining,
                                    ];
                                })
                                ->all();
                        })
                        ->searchable()
                        ->live()
                        ->disabled(fn (Get $get): bool => ! $get('product_id'))
                        ->afterStateUpdated(
                            fn (Set $set) => $set('quantity', null)
                        )
                        ->required(),

                    Select::make('movement_type')
                        ->label('Tipo de movimiento')
                        ->options([
                            MovementType::Waste->value => 'Merma',
                            MovementType::Adjustment->value => 'Ajuste',
                        ])
                        ->live()
                        ->afterStateUpdated(function (Set $set): void {
                            $set('direction', null);
                            $set('quantity', null);
                        })
                        ->required(),

                    Select::make('direction')
                        ->label('Sentido del ajuste')
                        ->options([
                            'increase' => 'Aumentar existencias',
                            'decrease' => 'Reducir existencias',
                        ])
                        ->visible(
                            fn (Get $get): bool => $get('movement_type')
                                === MovementType::Adjustment->value
                        )
                        ->required(
                            fn (Get $get): bool => $get('movement_type')
                                === MovementType::Adjustment->value
                        )
                        ->live(),

                    TextInput::make('quantity')
                        ->label('Cantidad')
                        ->numeric()
                        ->required()
                        ->minValue(
                            fn (Get $get) => self::isUnitProduct($get)
                                ? 1
                                : 0.001
                        )
                        ->maxValue(9999999.999)
                        ->step(
                            fn (Get $get) => self::isUnitProduct($get)
                                ? 1
                                : 0.001
                        )
                        ->rules(
                            fn (Get $get): array => self::isUnitProduct($get)
                                ? ['integer']
                                : ['decimal:0,3']
                        )
                        ->suffix(
                            fn (Get $get): string => self::isUnitProduct($get)
                                ? 'ud'
                                : 'kg'
                        )
                        ->disabled(fn (Get $get): bool => ! $get('batch_id'))
                        ->helperText(
                            'Introduce una cantidad positiva. El sentido del movimiento determinará si se suma o se resta.'
                        ),

                    Textarea::make('reason')
                        ->label('Motivo')
                        ->required()
                        ->maxLength(255)
                        ->rows(3)
                        ->columnSpanFull(),
                ])
                ->using(function (array $data): StockMovement {
                    $type = MovementType::from($data['movement_type']);

                    $quantity = (string) $data['quantity'];

                    if (
                        $type === MovementType::Waste
                        || (
                            $type === MovementType::Adjustment
                            && ($data['direction'] ?? null) === 'decrease'
                        )
                    ) {
                        $quantity = '-' . $quantity;
                    }

                    return app(StockService::class)->recordManualMovement(
                        storeId: (int) $data['store_id'],
                        productId: (int) $data['product_id'],
                        batchId: (int) $data['batch_id'],
                        type: $type,
                        quantity: $quantity,
                        userId: (int) Auth::id(),
                        reason: $data['reason'],
                    );
                })
                ->successNotificationTitle(
                    'Movimiento registrado correctamente'
                ),
        ];
    }

    private static function isUnitProduct(Get $get): bool
    {
        if (! $get('product_id')) {
            return false;
        }

        return Product::find($get('product_id'))
            ?->unit_type->value === 'unit';
    }
}