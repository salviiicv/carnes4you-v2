<?php

namespace App\Filament\Resources\ProductBatches;

use App\Filament\Resources\ProductBatches\Pages\ManageProductBatches;
use App\Models\Product;
use App\Models\ProductBatch;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class ProductBatchResource extends Resource
{
    protected static ?string $model = ProductBatch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Inventario';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'lote';

    protected static ?string $pluralModelLabel = 'lotes';

    protected static ?string $recordTitleAttribute = 'batch_code';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('store_id')
                    ->label('Tienda')
                    ->relationship(
                        'store',
                        'name',
                        fn (Builder $query) => $query
                            ->where('is_active', true)
                    )
                    ->searchable()
                    ->preload()
                    ->required(),

                Select::make('product_id')
                    ->label('Producto')
                    ->relationship(
                        'product',
                        'name',
                        fn (Builder $query) => $query
                            ->where('is_active', true)
                    )
                    ->searchable()
                    ->preload()
                    ->live()
                    ->required(),

                Select::make('supplier_id')
                    ->label('Proveedor')
                    ->relationship(
                        'supplier',
                        'name',
                        fn (Builder $query) => $query
                            ->where('is_active', true)
                    )
                    ->searchable()
                    ->preload()
                    ->required(),

                TextInput::make('batch_code')
                    ->label('Código de lote')
                    ->required()
                    ->maxLength(50)
                    ->unique(
                        modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                            ->where('store_id', $get('store_id'))
                            ->where('product_id', $get('product_id')),
                    )
                    ->helperText('Código de trazabilidad del proveedor.'),

                TextInput::make('quantity_received')
                    ->label('Cantidad recibida')
                    ->required()
                    ->numeric()
                    ->minValue(0.001)
                    ->maxValue(9999999.999)
                    ->step(0.001)
                    ->rules(['decimal:0,3'])
                    ->suffix(function (Get $get): string {
                        $product = Product::find($get('product_id'));

                        return match ($product?->unit_type->value) {
                            'kg' => 'kg',
                            'unit' => 'ud.',
                            default => '',
                        };
                    })
                    ->helperText('Cantidad total recibida del lote.'),

                DatePicker::make('received_at')
                    ->label('Fecha de recepción')
                    ->default(now('Europe/Madrid')->toDateString())
                    ->maxDate(now('Europe/Madrid')->toDateString())
                    ->required(),

                DatePicker::make('expires_at')
                    ->label('Fecha de caducidad')
                    ->afterOrEqual('received_at')
                    ->helperText('Déjalo vacío si no corresponde.'),

                TextInput::make('origin')
                    ->label('Origen')
                    ->maxLength(255),

                TextInput::make('cost_price')
                    ->label('Coste unitario sin IVA')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(999999.9999)
                    ->step(0.0001)
                    ->rules(['decimal:0,4'])
                    ->prefix('€')
                    ->helperText('Coste por kilogramo o unidad.'),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(
                fn (Builder $query) => $query->with([
                    'store' => fn ($query) => $query->withTrashed(),
                    'product' => fn ($query) => $query->withTrashed(),
                    'supplier' => fn ($query) => $query->withTrashed(),
                ])
            )
            ->columns([
                TextColumn::make('batch_code')
                    ->label('Lote')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('store.name')
                    ->label('Tienda')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('product.name')
                    ->label('Producto')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('supplier.name')
                    ->label('Proveedor')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('quantity_received')
                    ->label('Recibido')
                    ->numeric(decimalPlaces: 3, locale: 'es')
                    ->sortable(),

                TextColumn::make('quantity_remaining')
                    ->label('Disponible en lote')
                    ->numeric(decimalPlaces: 3, locale: 'es')
                    ->color(fn ($state): string => (float) $state > 0
                        ? 'success'
                        : 'gray')
                    ->sortable(),

                TextColumn::make('product.unit_type')
                    ->label('Unidad')
                    ->formatStateUsing(fn ($state): string => match (
                        $state instanceof BackedEnum ? $state->value : $state
                    ) {
                        'kg' => 'kg',
                        'unit' => 'ud.',
                        default => '—',
                    }),

                TextColumn::make('received_at')
                    ->label('Recepción')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('expires_at')
                    ->label('Caducidad')
                    ->date('d/m/Y')
                    ->placeholder('Sin fecha')
                    ->sortable(),

                TextColumn::make('origin')
                    ->label('Origen')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('cost_price')
                    ->label('Coste unitario neto')
                    ->numeric(decimalPlaces: 4, locale: 'es')
                    ->suffix(' €')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('store_id')
                    ->label('Tienda')
                    ->relationship('store', 'name'),

                SelectFilter::make('product_id')
                    ->label('Producto')
                    ->relationship('product', 'name')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('supplier_id')
                    ->label('Proveedor')
                    ->relationship('supplier', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->defaultSort('received_at', 'desc')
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
            'index' => ManageProductBatches::route('/'),
        ];
    }
}
