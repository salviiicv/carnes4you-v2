<?php

namespace App\Filament\Resources\Stores;

use App\Filament\Resources\Stores\Pages\CreateStore;
use App\Filament\Resources\Stores\Pages\EditStore;
use App\Filament\Resources\Stores\Pages\ListStores;
use App\Models\Store;
use App\Models\StoreOpeningHour;
use BackedEnum;
use DateTimeZone;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class StoreResource extends Resource
{
    protected static ?string $model = Store::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Tiendas';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'tienda';

    protected static ?string $pluralModelLabel = 'tiendas';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos de la tienda')
                    ->description('El nombre fiscal y el NIF aparecerán en las facturas.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        TextInput::make('code')
                            ->label('Código')
                            ->helperText('Por ejemplo SEV01.')
                            ->required()
                            ->maxLength(20)
                            ->unique(ignoreRecord: true)
                            ->dehydrateStateUsing(fn (string $state) => mb_strtoupper(trim($state))),

                        TextInput::make('name')
                            ->label('Nombre comercial')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('legal_name')
                            ->label('Razón social')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('tax_id')
                            ->label('NIF/CIF')
                            ->required()
                            ->maxLength(20),

                        TextInput::make('phone')
                            ->label('Teléfono')
                            ->tel()
                            ->maxLength(30),

                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->maxLength(255),

                        Select::make('timezone')
                            ->label('Zona horaria')
                            ->options(
                                collect(DateTimeZone::listIdentifiers(DateTimeZone::EUROPE))
                                    ->mapWithKeys(fn (string $zone) => [$zone => $zone])
                                    ->all()
                            )
                            ->searchable()
                            ->required()
                            ->default('Europe/Madrid'),

                        Toggle::make('is_active')
                            ->label('Activa')
                            ->helperText('Una tienda no se borra: se desactiva.')
                            ->default(true),
                    ]),

                Section::make('Dirección')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        TextInput::make('street')
                            ->label('Calle y número')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull(),

                        TextInput::make('postal_code')
                            ->label('Código postal')
                            ->required()
                            ->maxLength(10),

                        TextInput::make('city')
                            ->label('Ciudad')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('province')
                            ->label('Provincia')
                            ->required()
                            ->maxLength(255),
                    ]),

                Section::make('Horario de apertura')
                    ->description('Puedes añadir varias franjas el mismo día (mañana y tarde). Los días sin franjas la tienda está cerrada.')
                    ->columnSpanFull()
                    ->components([
                        Repeater::make('openingHours')
                            ->label('Franjas de apertura')
                            ->relationship()
                            ->addActionLabel('Añadir franja')
                            ->itemLabel(fn (array $state): ?string => StoreOpeningHour::WEEKDAYS[(int) ($state['weekday'] ?? 0)] ?? null)
                            ->columns(3)
                            ->schema([
                                Select::make('weekday')
                                    ->label('Día')
                                    ->options(StoreOpeningHour::WEEKDAYS)
                                    ->required(),

                                TimePicker::make('opens_at')
                                    ->label('Abre')
                                    ->seconds(false)
                                    ->required(),

                                TimePicker::make('closes_at')
                                    ->label('Cierra')
                                    ->seconds(false)
                                    ->required()
                                    ->after('opens_at'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Código')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('city')
                    ->label('Ciudad')
                    ->sortable(),

                TextColumn::make('phone')
                    ->label('Teléfono'),

                IconColumn::make('is_active')
                    ->label('Activa')
                    ->boolean(),
            ])
            ->defaultSort('code')
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStores::route('/'),
            'create' => CreateStore::route('/create'),
            'edit' => EditStore::route('/{record}/edit'),
        ];
    }
}