<?php

namespace App\Filament\Resources\PreparationTypes\Pages;

use App\Filament\Resources\PreparationTypes\PreparationTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePreparationTypes extends ManageRecords
{
    protected static string $resource = PreparationTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}