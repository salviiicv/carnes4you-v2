<?php

namespace App\Filament\Resources\Discounts;

use App\Filament\Resources\Discounts\Pages\ManageDiscounts;
use App\Models\Discount;
use BackedEnum;
use Faker\Provider\de_AT\Text;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class DiscountResource extends Resource
{
    // Las fechas de validez se escriben y muestran en hora de Madrid
    private const TIMEZONE = 'Europe/Madrid';

    protected static ?string $model = Discount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = 'Catálogo';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'descuento';

    protected static ?string $pluralModelLabel = 'descuentos';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(255),

                // Se pasa a mayúsculas al salir del campo, para que la comprobación de
                // código repetido funcione aunque se escriba en minúsculas
                TextInput::make('code')
                    ->label('Código')
                    ->helperText('El cliente lo escribe en el carrito.')
                    ->required()
                    ->maxLength(50)
                    ->unique(ignoreRecord: true)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('code', mb_strtoupper(trim($state ?? '')))),

                Toggle::make('is_percentage')
                    ->label('El descuento es un porcentaje')
                    ->helperText('Si lo desmarcas, es un importe fijo en euros.')
                    ->live()
                    ->columnSpanFull(),

                TextInput::make('amount')
                    ->label('Descuento')
                    ->numeric()
                    ->required()
                    ->minValue(0.01)
                    ->maxValue(fn (Get $get): ?int => $get('is_percentage') ? 100 : null)
                    ->step(0.01)
                    ->suffix(fn (Get $get): string => $get('is_percentage') ? '%' : '€'),

                TextInput::make('min_order_amount')
                    ->label('Pedido mínimo')
                    ->helperText('Vacío = sin mínimo.')
                    ->numeric()
                    ->minValue(0)
                    ->step(0.01)
                    ->suffix('€'),

                // El máximo no puede ser menor que los usos ya consumidos
                TextInput::make('max_uses')
                    ->label('Usos máximos')
                    ->helperText('Vacío = sin límite.')
                    ->integer()
                    ->minValue(fn (?Model $record): int => max(1, (int) ($record->uses_count ?? 0))),

                // Solo informativo: lo incrementa el sistema al usar el código
                TextInput::make('uses_count')
                    ->label('Usos hasta ahora')
                    ->disabled()
                    ->dehydrated(false)
                    ->visibleOn('edit'),

                DateTimePicker::make('valid_from')
                    ->label('Válido desde')
                    ->helperText('Vacío = ya vigente.')
                    ->native(false)
                    ->seconds(false)
                    ->timezone(self::TIMEZONE),

                DateTimePicker::make('valid_until')
                    ->label('Válido hasta')
                    ->helperText('Vacío = sin fecha de fin.')
                    ->native(false)
                    ->seconds(false)
                    ->timezone(self::TIMEZONE)
                    ->after('valid_from'),

                Toggle::make('is_active')
                    ->label('Activo')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('code')
                    ->label('Código')
                    ->searchable()
                    ->copyable(),

                TextColumn::make('amount')
                    ->label('Descuento')
                    ->state(fn (Discount $record): string => number_format((float) $record->amount, 2, ',', '.') . ($record->is_percentage ? ' %' : ' €')),

                TextColumn::make('uses')
                    ->label('Usos')
                    ->state(fn (Discount $record): string => $record->uses_count . ($record->max_uses ? ' / ' . $record->max_uses : '')),

                TextColumn::make('valid_from')
                    ->label('Desde')
                    ->dateTime('d/m/Y H:i', self::TIMEZONE)
                    ->placeholder('—'),

                TextColumn::make('valid_until')
                    ->label('Hasta')
                    ->dateTime('d/m/Y H:i', self::TIMEZONE)
                    ->placeholder('—'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Activo'),

                TrashedFilter::make()
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDiscounts::route('/'),
        ];
    }
}