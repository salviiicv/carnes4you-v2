<?php

namespace App\Support;

use Illuminate\Support\Str;

// Token que identifica el equipo de un terminal del TPV.
// En la base de datos solo se guarda su hash, nunca el token.
final class DeviceToken
{
    public static function make(): string
    {
        return Str::random(32);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}