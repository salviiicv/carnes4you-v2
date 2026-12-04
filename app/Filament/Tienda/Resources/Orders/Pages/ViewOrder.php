<?php

namespace App\Filament\Tienda\Resources\Orders\Pages;

use App\Filament\Tienda\Resources\Orders\OrderActions;
use App\Filament\Tienda\Resources\Orders\OrderResource;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return OrderActions::all();
    }
}