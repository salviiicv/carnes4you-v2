<?php

namespace App\Services;

use App\Models\TpvTerminal;
use App\Support\DeviceToken;
use Illuminate\Http\Request;

// Averigua a qué terminal corresponde el equipo que hace la petición, leyendo su cookie.
// Lo usan el middleware de las rutas del TPV y la pantalla de venta (cada acción de Livewire
// llega como una petición aparte y tiene que comprobarlo de nuevo).
class TpvDeviceResolver
{
    public function resolve(Request $request): ?TpvTerminal
    {
        $token = $request->cookie('tpv_device');

        if (! is_string($token) || $token === '') {
            return null;
        }

        $terminal = TpvTerminal::with('store')
            ->where('device_token_hash', DeviceToken::hash($token))
            ->where('is_active', true)
            ->first();

        if ($terminal === null || $terminal->store === null || ! $terminal->store->is_active) {
            return null;
        }

        return $terminal;
    }
}