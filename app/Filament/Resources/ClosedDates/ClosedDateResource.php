<?php

namespace App\Filament\Resources\ClosedDates;

use App\Filament\Resources\ClosedDates\Pages\ManageClosedDates;
use App\Models\ClosedDate;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Validation\Rules\Unique;
use NumberFormatter;
use UnitEnum;

class ClosedDateResource extends Resource
{
    protected static ?string $model = ClosedDate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Tiendas';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'día cerrado';

    protected static ?string $pluralModelLabel = 'días cerrados';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('store_id')
                    ->label('Tienda')
                    ->relationship('store', 'name')
                    ->placeholder('Todas las tiendas')
                    ->helperText('Si no eliges ninguna, el cierre afecta a todas las tiendas (por ejemplo un festivo).')
                    ->preload()
                    ->live(),

                // No se puede repetir el mismo día para la misma tienda (ni dos veces para "todas")
                DatePicker::make('closed_on')
                    ->label('Fecha')
                    ->required()
                    ->native(false)
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get) => $get('store_id')
                            ? $rule->where('store_id', $get('store_id'))
                            : $rule->whereNull('store_id'),
                    ),

                TextInput::make('reason')
                    ->label('Motivo')
                    ->maxLength(255),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('closed_on')
                    ->label('Fecha')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('store.name')
                    ->label('Tienda')
                    ->placeholder('Todas las tiendas'),

                TextColumn::make('reason')
                    ->label('Motivo'),
            ])
            ->defaultSort('closed_on', 'desc')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageClosedDates::route('/'),
        ];
    }


}