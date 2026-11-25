<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Solo los packs llevan contenido
        if (! ($data['is_pack'] ?? false)) {
            $data['pack_contents'] = null;
        }

        return $data;
    }
}