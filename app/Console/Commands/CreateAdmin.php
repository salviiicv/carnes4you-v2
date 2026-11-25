<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin';

    protected $description = 'Crea un usuario administrador para el panel de administración';

    public function handle(): int
    {
        $name = text(label: 'Nombre', required: true);

        $surname = text(label: 'Apellidos');

        $email = mb_strtolower(trim(text(
            label: 'Email',
            required: true,
            validate: fn (string $value) => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'El email no es válido.',
        )));

        $plainPassword = password(
            label: 'Contraseña (mínimo 12 carácteres)',
            required: true,
            validate: fn (string $value) => mb_strlen($value) >= 12 ? null : 'La contraseña debe tener al menos 12 carácteres.',
        );

        // También se comprueban los usuarios borrados: el email sigue ocupado
        if (User::withTrashed()->where('email', $email)->exists()) {
            $this->error('Ya existe un usuario con ese email.');

            return self::FAILURE;
        }

        // Los campos protegidos se asignan de forma explícita, no están en $fillable a propósito
        $user = new User();
        $user->forceFill([
            'name' => $name,
            'surname' => $surname != '' ? $surname : null,
            'email' => $email,
            'password' => $plainPassword,
            'role' => UserRole::Admin,
            'is_active' => true,
            'email_verified_at' => now(),
        ])->save();

        $this->info("Administrador creado: {$user->email}");

        return self::SUCCESS;
    }
}