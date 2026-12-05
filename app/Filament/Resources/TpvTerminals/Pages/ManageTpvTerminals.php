<?php

namespace App\Filament\Resources\TpvTerminals\Pages;

use App\Filament\Resources\TpvTerminals\TpvTerminalResource;
use App\Models\Store;
use App\Models\TpvTerminal;
use App\Support\DeviceToken;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTpvTerminals extends ManageRecords
{
    protected static string $resource = TpvTerminalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // El terminal se crea con un código de activación aleatorio (solo se guarda su hash)
            CreateAction::make()
                ->using(function (array $data): TpvTerminal {
                    $token = DeviceToken::make();

                    // store_id no es "fillable" a propósito: el terminal se crea desde su tienda
                    $terminal = Store::findOrFail($data['store_id'])
                        ->tpvTerminals()
                        ->create([
                            'name' => $data['name'],
                            'device_token_hash' => DeviceToken::hash($token),
                            'is_active' => $data['is_active'] ?? true,
                        ]);

                    TpvTerminalResource::announceToken($terminal->name, $token);

                    return $terminal;
                }),
        ];
    }
}