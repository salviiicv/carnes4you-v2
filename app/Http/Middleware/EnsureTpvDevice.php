<?php

namespace App\Http\Middleware;

use App\Services\TpvDeviceResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// El TPV solo funciona desde el equipo registrado: el navegador guarda el token del terminal
// en una cookie cifrada. Sin token válido, o con el terminal o la tienda desactivados,
// se vuelve a la pantalla de activación.
class EnsureTpvDevice
{
    public function __construct(private TpvDeviceResolver $devices)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $terminal = $this->devices->resolve($request);

        if ($terminal === null) {
            return redirect()->route('tpv.activate');
        }

        // Los controladores recogen el terminal de aquí
        $request->attributes->set('tpv_terminal', $terminal);

        // Última vez que se vio el terminal (como mucho una vez por minuto)
        if ($terminal->last_seen_at === null || $terminal->last_seen_at->lt(now()->subMinute())) {
            $terminal->forceFill(['last_seen_at' => now()])->save();
        }

        return $next($request);
    }
}