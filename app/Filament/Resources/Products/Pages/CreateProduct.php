<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Solo los packs llevan contenido (lo exige también la base de datos)
        if (! ($data['is_pack'] ?? false)) {
            $data['pack_contents'] = null;
        }

        return $data;
    }

    // Se ejecuta cuando ya se han guardado el producto y sus imágenes
    protected function afterCreate(): void
    {
        $this->record->refreshPrimaryImage();
    }
}