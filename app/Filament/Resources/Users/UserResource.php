<?php

namespace App\Filament\Resources\Users;

use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Usuarios';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'usuario';

    protected static ?string $pluralModelLabel = 'usuarios';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Datos personales')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        TextInput::make('name')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('surname')
                            ->label('Apellidos')
                            ->maxLength(255),

                        // Obligatorio salvo en clientes de mostrador. La unicidad se comprueba sin
                        // distinguir mayúsculas y contando también los usuarios borrados,
                        // igual que el índice de la base de datos.
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->maxLength(255)
                            ->required(fn (Get $get): bool => self::roleValue($get('role')) !== UserRole::Customer->value)
                            ->rules([
                                fn (?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                                    $exists = User::withTrashed()
                                        ->where('email', mb_strtolower(trim((string) $value)))
                                        ->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))
                                        ->exists();

                                    if ($exists) {
                                        $fail('Ya existe un usuario con ese email.');
                                    }
                                },
                            ]),

                        TextInput::make('phone')
                            ->label('Teléfono')
                            ->tel()
                            ->maxLength(30),
                    ]),

                Section::make('Acceso')
                    ->columns(2)
                    ->columnSpanFull()
                    ->components([
                        // No puedes cambiarte tu propio rol ni desactivarte: te quedarías sin acceso
                        Select::make('role')
                            ->label('Rol')
                            ->options(UserRole::class)
                            ->required()
                            ->default(UserRole::Employee->value)
                            ->live()
                            ->disabled(fn (?Model $record): bool => self::isCurrentUser($record))
                            ->dehydrated(),

                        Toggle::make('is_active')
                            ->label('Activo')
                            ->default(true)
                            ->disabled(fn (?Model $record): bool => self::isCurrentUser($record))
                            ->dehydrated(),

                        TextInput::make('password')
                            ->label('Contraseña')
                            ->helperText('Mínimo 12 caracteres. Al editar, déjala vacía para no cambiarla.')
                            ->password()
                            ->revealable()
                            ->minLength(12)
                            ->required(fn (string $operation, Get $get): bool => $operation === 'create' && self::roleValue($get('role')) === UserRole::Admin->value)
                            ->dehydrated(fn (?string $state): bool => filled($state)),

                        // No es una columna: la fecha de verificación se calcula al guardar
                        Toggle::make('email_verified')
                            ->label('Email verificado')
                            ->helperText('Los administradores necesitan el email verificado para entrar al panel.')
                            ->afterStateHydrated(fn (Toggle $component, ?Model $record) => $component->state($record?->email_verified_at !== null)),
                    ]),

                Section::make('Empleado (TPV)')
                    ->description('Con su código y su PIN se identifica en el TPV de las tiendas donde trabaja.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->visible(fn (Get $get): bool => self::roleValue($get('role')) === UserRole::Employee->value)
                    ->components([
                        TextInput::make('employee_code')
                            ->label('Código de empleado')
                            ->required()
                            ->maxLength(20)
                            ->unique(ignoreRecord: true)
                            ->dehydrateStateUsing(fn (?string $state) => filled($state) ? mb_strtoupper(trim($state)) : null),

                        // No es una columna: se guarda convertido en hash en pin_hash
                        TextInput::make('pin')
                            ->label('PIN')
                            ->helperText(fn (?Model $record): string => $record?->pin_hash
                                ? 'Ya tiene PIN. Escribe uno nuevo solo si quieres cambiarlo.'
                                : '4 a 6 números.')
                            ->password()
                            ->revealable()
                            ->maxLength(6)
                            ->regex('/^\d{4,6}$/')
                            ->validationMessages(['regex' => 'El PIN debe tener de 4 a 6 números.'])
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state)),

                        Select::make('stores')
                            ->label('Tiendas donde trabaja')
                            ->relationship('stores', 'name')
                            ->multiple()
                            ->preload()
                            ->required()
                            ->columnSpanFull(),
                    ]),

                Section::make('Notas internas')
                    ->columnSpanFull()
                    ->collapsed()
                    ->components([
                        Textarea::make('internal_notes')
                            ->label('Notas')
                            ->helperText('Solo notas objetivas: el cliente puede pedir verlas (RGPD).')
                            ->rows(3),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('stores'))
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->state(fn (User $record): string => trim($record->name . ' ' . $record->surname))
                    ->searchable(['name', 'surname'])
                    ->sortable(['name']),

                TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->placeholder('—'),

                TextColumn::make('role')
                    ->label('Rol')
                    ->badge(),

                TextColumn::make('employee_code')
                    ->label('Código')
                    ->searchable()
                    ->placeholder('—'),

                TextColumn::make('stores.name')
                    ->label('Tiendas')
                    ->badge()
                    ->placeholder('—'),

                IconColumn::make('email_verified')
                    ->label('Email verificado')
                    ->boolean()
                    ->getStateUsing(fn (User $record): bool => $record->email_verified_at !== null),

                IconColumn::make('is_active')
                    ->label('Activo')
                    ->boolean(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('role')
                    ->label('Rol')
                    ->options(UserRole::class),

                TernaryFilter::make('is_active')
                    ->label('Activo'),

                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->hidden(fn (User $record): bool => self::isCurrentUser($record)),
                RestoreAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }

    // Permite abrir también los usuarios borrados (para restaurarlos)
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'surname', 'email', 'employee_code'];
    }

    // ¿Es el usuario que tiene la sesión abierta?
    public static function isCurrentUser(?Model $record): bool
    {
        return $record !== null && $record->getKey() === auth()->id();
    }

    // El rol como texto ('employee', 'admin'...), tanto si el estado llega como enum
    // como si llega como texto. Todas las comprobaciones de rol pasan por aquí.
    public static function roleValue(mixed $role): ?string
    {
        if ($role instanceof BackedEnum) {
            return (string) $role->value;
        }

        return is_string($role) ? $role : null;
    }

    // Convierte los datos del formulario en los atributos reales del usuario.
    // Lo usan las páginas de crear y editar.
    public static function prepareData(array $data, ?User $record = null): array
    {
        $role = self::roleValue($data['role'] ?? null);
        $data['role'] = $role;

        // Email verificado: si ya lo estaba se conserva la fecha original
        $verified = (bool) ($data['email_verified'] ?? false);
        $data['email_verified_at'] = $verified ? ($record?->email_verified_at ?? now()) : null;
        unset($data['email_verified']);

        if ($role !== UserRole::Employee->value) {
            // Solo los empleados tienen código y PIN
            $data['employee_code'] = null;
            $data['pin_hash'] = null;
            $data['pin_failed_attempts'] = 0;
            $data['pin_locked_until'] = null;
        } elseif (filled($data['pin'] ?? null)) {
            // El modelo convierte pin_hash en hash al asignarlo (cast "hashed").
            // Un PIN nuevo reinicia los intentos fallidos y el bloqueo.
            $data['pin_hash'] = $data['pin'];
            $data['pin_failed_attempts'] = 0;
            $data['pin_locked_until'] = null;
        }

        unset($data['pin']);

        return $data;
    }
}