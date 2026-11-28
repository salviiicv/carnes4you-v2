<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

// Configuración global guardada en la tabla settings (pares clave-valor)
final class Settings
{
    public static function int(string $key, int $default): int
    {
        $value = DB::table('settings')->where('key', $key)->value('value');

        return is_numeric($value) ? (int) $value : $default;
    }
}