<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Enums\UnitType;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos generales')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        TextInput::make('name')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, ?string $state) => $set('slug', Str::slug($state ?? ''))),

                        TextInput::make('slug')
                            ->label('Slug (parte de la dirección web)')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),

                        Select::make('category_id')
                            ->label('Categoría')
                            ->relationship('category', 'name')
                            ->required()
                            ->searchable()
                            ->preload(),

                        Select::make('supplier_id')
                            ->label('Proveedor habitual')
                            ->relationship('supplier', 'name')
                            ->searchable()
                            ->preload(),
                        
                        TextInput::make('sku')
                            ->label('SKU')
                            ->maxLength(50)
                            ->unique(ignoreRecord: true)
                            ->dehydrateStateUsing(fn (?string $state) => filled($state) ? $state : null),

                        TextInput::make('barcode')
                            ->label('Código de barras')
                            ->maxLength(50)
                            ->unique(ignoreRecord: true)
                            ->dehydrateStateUsing(fn (?string $state) => filled($state) ? $state : null),

                        TextInput::make('short_description')
                            ->label('Descripción corta')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        
                        Textarea::make('description')
                            ->label('Descripción')
                            ->rows(4)
                            ->columnSpanFull(),
                    ]),

                Section::make('Precio e IVA')
                    ->description('Escribe el precio sin IVA o el precio final: el otro se calcula solo. Solo se guarda el precio sin IVA.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        TextInput::make('vat_rate')
                            ->label('IVA')
                            ->numeric()
                            ->required()
                            ->default(10)
                            ->minValue(0)
                            ->maxValue(100)
                            ->step(0.01)
                            ->suffix('%')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => $set('price_gross', self::grossFromNet($get('price_net'), $get('vat_rate')))),

                        TextInput::make('cost_price')
                            ->label('Coste de compra (sin IVA)')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.0001)
                            ->suffix('€'),

                        TextInput::make('price_net')
                            ->label('Precio sin IVA')
                            ->numeric()
                            ->required()
                            ->minValue(0)
                            ->step(0.0001)
                            ->suffix('€')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => $set('price_gross', self::grossFromNet($get('price_net'), $get('vat_rate')))),

                        // No es una columna de la tabla: solo sirve para escribir o ver el precio final
                        TextInput::make('price_gross')
                            ->label('Precio con IVA')
                            ->numeric()
                            ->minValue(0)
                            ->step(0.01)
                            ->suffix('€')
                            ->dehydrated(false)
                            ->live(onBlur: true)
                            ->afterStateHydrated(fn (TextInput $component, Get $get) => $component->state(self::grossFromNet($get('price_net'), $get('vat_rate'))))
                            ->afterStateUpdated(fn (Get $get, Set $set) => $set('price_net', self::netFromGross($get('price_gross'), $get('vat_rate')))),
                    ]),
                
                Section::make('Venta')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        Toggle::make('is_pack')
                            ->label('Es un pack de carne preparada')
                            ->live()
                            ->afterStateUpdated(fn (bool $state, Set $set) => $state ? $set('unit_type', UnitType::Unit->value) : null)
                            ->columnSpanFull(),

                        // Un pack siempre se vende por unidad; el campo se bloquea pero se sigue guardando
                        Select::make('unit_type')
                            ->label('Se vende')
                            ->options(UnitType::class)
                            ->required()
                            ->live()
                            ->disabled(fn (Get $get): bool => (bool) $get('is_pack'))
                            ->dehydrated(),
                        
                        TextInput::make('min_quantity')
                            ->label('Cantidad mínima')
                            ->numeric()
                            ->required()
                            ->default(1)
                            ->minValue(0.001)
                            ->step(0.001)
                            ->suffix(fn (Get $get): string => $get('unit_type') === UnitType::Kg->value ? 'kg' : 'ud'),

                        TextInput::make('step_quantity')
                            ->label('Salto entre cantidades')
                            ->helperText('Por ejemplo 0,250 para vender de 250 en 250 gramos.')
                            ->numeric()
                            ->required()
                            ->default(1)
                            ->minValue(0.001)
                            ->step(0.001)
                            ->suffix(fn (Get $get): string => $get('unit_type') === UnitType::Kg->value ? 'kg' : 'ud'),

                        Textarea::make('pack_contents')
                            ->label('Contenido del pack')
                            ->rows(3)
                            ->visible(fn (Get $get): bool => (bool) $get('is_pack'))
                            ->required(fn (Get $get): bool => (bool) $get('is_pack'))
                            ->columnSpanFull(),
                    ]),

                Section::make('Información del producto')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        CheckboxList::make('allergens')
                            ->label('Alérgenos')
                            ->options([
                                'gluten' => 'Cereales con gluten',
                                'crustaceans' => 'Crustáceos',
                                'eggs' => 'Huevos',
                                'fish' => 'Pescado',
                                'peanuts' => 'Cacahuetes',
                                'soy' => 'Soja',
                                'milk' => 'Leche y lácteos',
                                'nuts' => 'Frutos de cáscara',
                                'celery' => 'Apio',
                                'mustard' => 'Mostaza',
                                'sesame' => 'Granos de sésamo',
                                'sulphites' => 'Dióxido de azufre y sulfitos',
                                'lupin' => 'Altramuces',
                                'molluscs' => 'Moluscos'
                            ])
                            ->columns(3)
                            ->columnSpanFull(),
                        
                        TextInput::make('origin')
                            ->label('Origen')
                            ->maxLength(255),
                        
                        TextInput::make('storage_notes')
                            ->label('Conservación')
                            ->maxLength(255),
                    ]),
                
                Section::make('Visibilidad')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        Toggle::make('is_active')
                            ->label('Visible en la web')
                            ->default(true),

                        Toggle::make('is_featured')
                            ->label('Destacado'),
                    ]),
            ]);
    }

    // Precio con IVA a partir del neto: redondeo a 2 decimales (el 0,5 sube)
    private static function grossFromNet(mixed $net, mixed $vat): ?string
    {
        if (! is_numeric($net) || ! is_numeric($vat)) {
            return null;
        }

        return number_format(round((float) $net * (1 + (float) $vat / 100), 2), 2, '.', '');
    }

    // Precio neto a partir del final, con 4 decimales para reproducir el precio final exacto
    private static function netFromGross(mixed $gross, mixed $vat): ?string
    {
        if (! is_numeric($gross) || ! is_numeric($vat)) {
            return null;
        }

        return number_format(round((float) $gross / (1 + (float) $vat / 100), 4), 4, '.', '');
    }
}