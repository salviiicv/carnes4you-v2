<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    // role, is_active, employee_code y pin_hash no son "fillable" a propósito
    // (un usuario no puede asignárselos desde un formulario público).
    // Aquí los asigna un administrador, por eso se usa forceFill de forma explícita.
    protected function handleRecordCreation(array $data): Model
    {
        $user = new User();
        $user->forceFill(UserResource::prepareData($data))->save();

        return $user;
    }
}