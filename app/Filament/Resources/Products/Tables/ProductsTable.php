<?php

namespace App\Filament\Resources\Products\Tables;

use App\Enums\UnitType;
use App\Models\Product;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Se cargan de golpe categoría e imágenes para no hacer una consulta por fila
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'images']))
            ->columns([
                ImageColumn::make('image')
                    ->label('Imagen')
                    ->disk('public')
                    ->state(fn (Product $record): ?string => ($record->images->firstWhere('is_primary', true) ?? $record->images->first())?->path)
                    ->square(),

                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('category.name')
                    ->label('Categoría')
                    ->sortable(),

                TextColumn::make('price_gross')
                    ->label('Precio con IVA')
                    ->state(fn (Product $record): float => round((float) $record->price_net * (1 + (float) $record->vat_rate / 100), 2))
                    ->money('EUR', locale: 'es')
                    ->description(fn (Product $record): string => $record->unit_type === UnitType::Kg ? 'por kg' : 'por unidad'),

                TextColumn::make('vat_rate')
                    ->label('IVA')
                    ->suffix(' %'),

                IconColumn::make('is_pack')
                    ->label('Pack')
                    ->boolean(),

                IconColumn::make('is_featured')
                    ->label('Destacado')
                    ->boolean(),

                IconColumn::make('is_active')
                    ->label('Visible')
                    ->boolean(),

                TextColumn::make('sku')
                    ->label('SKU')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('category_id')
                    ->label('Categoría')
                    ->relationship('category', 'name'),

                TernaryFilter::make('is_active')
                    ->label('Visible en la web'),

                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                RestoreAction::make(),
            ]);
    }
}