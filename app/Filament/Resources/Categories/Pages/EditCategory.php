<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Models\Category;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Solo se puede borrar una categoría vacía. Para ocultar una que ya se usa,
            // se desmarca "Visible en la web".
            DeleteAction::make()
                ->hidden(fn (Category $record): bool => $record->products()->exists() || $record->children()->exists()),
        ];
    }
}