<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Tras varios PIN erróneos el empleado queda bloqueado un tiempo;
            // desde aquí un administrador puede desbloquearlo antes
            Action::make('unlockPin')
                ->label('Desbloquear PIN')
                ->color('warning')
                ->visible(fn (): bool => $this->record->pin_locked_until !== null && $this->record->pin_locked_until->isFuture())
                ->action(function (): void {
                    $this->record->forceFill([
                        'pin_failed_attempts' => 0,
                        'pin_locked_until' => null,
                    ])->save();

                    Notification::make()
                        ->title('PIN desbloqueado')
                        ->success()
                        ->send();
                }),

            DeleteAction::make()
                ->hidden(fn (): bool => UserResource::isCurrentUser($this->record)),

            RestoreAction::make(),
        ];
    }

    // Misma asignación explícita que al crear (ver CreateUser)
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $record */
        $record->forceFill(UserResource::prepareData($data, $record))->save();

        return $record;
    }
}