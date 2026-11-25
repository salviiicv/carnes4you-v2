<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Solo los packs llevan contenido (lo exige también la base de datos)
        if (! ($data['is_pack'] ?? false)) {
            $data['pack_contents'] = null;
        }

        return $data;
    }

    // Se ejecuta cuando ya se han guardado el producto y sus imágenes
    protected function afterSave(): void
    {
        $this->record->refreshPrimaryImage();
    }
}