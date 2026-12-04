<?php

namespace App\Support;

use App\Models\User;

// Qué tiendas puede gestionar un usuario: el administrador, todas; el empleado, solo
// aquellas a las que está asignado (tabla store_user)
final class StoreAccess
{
    // null significa "todas las tiendas"
    public static function storeIds(User $user): ?array
    {
        if ($user->isAdmin()) {
            return null;
        }

        return $user->stores()->pluck('stores.id')->map(fn ($id) => (int) $id)->all();
    }

    public static function canManage(User $user, int $storeId): bool
    {
        $ids = self::storeIds($user);

        return $ids === null || in_array($storeId, $ids, true);
    }
}