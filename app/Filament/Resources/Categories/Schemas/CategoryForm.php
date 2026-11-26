<?php

namespace App\Filament\Resources\Categories\Schemas;

use Closure;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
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

                Select::make('parent_id')
                    ->label('Categoría superior')
                    ->relationship('parent', 'name')
                    ->searchable()
                    ->preload()
                    ->placeholder('Ninguna (categoría principal)')
                    ->rules([
                        fn (?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                            if ($record !== null && (int) $value === (int) $record->getKey()) {
                                $fail('Una categoría no puede ser su propia categoría superior.');
                            }
                        },
                    ]),

                TextInput::make('sort_order')
                    ->label('Orden')
                    ->numeric()
                    ->required()
                    ->default(0),

                Textarea::make('description')
                    ->label('Descripción')
                    ->rows(3)
                    ->columnSpanFull(),

                // Se guarda la ruta dentro del disco, no la URL completa
                FileUpload::make('image_path')
                    ->label('Imagen')
                    ->image()
                    ->disk('public')
                    ->directory('categories')
                    ->columnSpanFull(),

                Toggle::make('is_active')
                    ->label('Visible en la web')
                    ->default(true),
            ]);
    }
}