<?php

namespace App\Filament\Resources\TpvTerminals;

use App\Filament\Resources\TpvTerminals\Pages\ManageTpvTerminals;
use App\Models\TpvTerminal;
use App\Support\DeviceToken;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class TpvTerminalResource extends Resource
{
    protected static ?string $model = TpvTerminal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static string|UnitEnum|null $navigationGroup = 'Tiendas';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'terminal TPV';

    protected static ?string $pluralModelLabel = 'terminales TPV';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                // La tienda se elige al crear y ya no se cambia (las cajas y ventas pertenecen a esa tienda)
                Select::make('store_id')
                    ->label('Tienda')
                    ->relationship('store', 'name', fn (Builder $query) => $query->where('is_active', true))
                    ->required()
                    ->preload()
                    ->disabled(fn (string $operation): bool => $operation === 'edit')
                    ->dehydrated(fn (string $operation): bool => $operation === 'create'),

                // El nombre no se repite dentro de la misma tienda
                TextInput::make('name')
                    ->label('Nombre')
                    ->helperText('Por ejemplo "Caja 1".')
                    ->required()
                    ->maxLength(255)
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('store_id', $get('store_id')),
                    ),

                Toggle::make('is_active')
                    ->label('Activo')
                    ->helperText('Un terminal desactivado deja de funcionar en su equipo.')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('store'))
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('store.name')
                    ->label('Tienda')
                    ->sortable(),

                IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean(),

                TextColumn::make('last_seen_at')
                    ->label('Visto por última vez')
                    ->dateTime('d/m/Y H:i', 'Europe/Madrid')
                    ->placeholder('Nunca'),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('store_id')
                    ->label('Tienda')
                    ->relationship('store', 'name'),
            ])
            ->recordActions([
                EditAction::make(),

                Action::make('newToken')
                    ->label('Nuevo código de activación')
                    ->icon(Heroicon::OutlinedKey)
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('El equipo que estaba registrado dejará de funcionar hasta que se active de nuevo con el código nuevo.')
                    ->action(function (TpvTerminal $record): void {
                        $token = DeviceToken::make();

                        $record->update(['device_token_hash' => DeviceToken::hash($token)]);

                        self::announceToken($record->name, $token);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTpvTerminals::route('/'),
        ];
    }

    // Muestra el código de activación. Es la única vez: en la base de datos solo queda su hash.
    public static function announceToken(string $terminalName, string $token): void
    {
        Notification::make()
            ->title('Código de activación de «' . e($terminalName) . '»')
            ->body(new HtmlString(
                'Cópialo ahora: <strong>no se volverá a mostrar</strong>.<br>'
                . '<code style="font-size:1.1em">' . e($token) . '</code><br>'
                . 'En el equipo del TPV abre <strong>' . e(route('tpv.activate')) . '</strong> e introdúcelo.'
            ))
            ->success()
            ->persistent()
            ->send();
    }
}