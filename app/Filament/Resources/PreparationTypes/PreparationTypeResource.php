<?php

namespace App\Filament\Resources\PreparationTypes;

use App\Filament\Resources\PreparationTypes\Pages\ManagePreparationTypes;
use App\Models\PreparationType;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PreparationTypeResource extends Resource
{
    protected static ?string $model = PreparationType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScissors;

    protected static string|UnitEnum|null $navigationGroup = 'Catálogo';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'preparación';

    protected static ?string $pluralModelLabel = 'preparaciones';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(255),

                TextInput::make('extra_price_net')
                    ->label('Extra por línea (sin IVA)')
                    ->helperText('0 si la preparación no cuesta nada.')
                    ->numeric()
                    ->required()
                    ->default(0)
                    ->minValue(0)
                    ->step(0.0001)
                    ->suffix('€'),

                TextInput::make('sort_order')
                    ->label('Orden')
                    ->numeric()
                    ->required()
                    ->default(0),

                Toggle::make('is_active')
                    ->label('Activa')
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

                TextColumn::make('extra_price_net')
                    ->label('Extra (sin IVA)')
                    ->money('EUR', locale: 'es'),

                TextColumn::make('products_count')
                    ->label('Productos')
                    ->counts('products'),

                IconColumn::make('is_active')
                    ->label('Activa')
                    ->boolean(),

                TextColumn::make('sort_order')
                    ->label('Orden')
                    ->sortable(),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePreparationTypes::route('/'),
        ];
    }
}