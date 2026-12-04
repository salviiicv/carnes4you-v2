<?php

namespace App\Models;

use App\Enums\UserRole;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser, HasName, MustVerifyEmail
{
    use HasFactory, Notifiable, SoftDeletes;

    // Solo lo que puede rellenar el propio usuario en un formulario.
    // role, is_active, employee_code, pin_* e internal_notes NO están aquí
    // a propósito: se asignan siempre de forma explícita (evita escalada de privilegios).
    protected $fillable = [
        'name',
        'surname',
        'email',
        'password',
        'phone',
        'terms_accepted_at',
        'marketing_opt_in_at',
    ];

    protected $hidden = [
        'password',
        'pin_hash',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'pin_hash' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'pin_locked_until' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'marketing_opt_in_at' => 'datetime',
            'anonymized_at' => 'datetime',
        ];
    }

    // El email se guarda siempre en minúsculas, para que login y búsquedas coincidan
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }

    // Quién puede entrar a cada panel. En los dos hace falta cuenta activa con el email verificado.
    //  - admin: solo administradores
    //  - tienda: empleados y administradores (gestión de pedidos)
    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->is_active || ! $this->hasVerifiedEmail()) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->isAdmin(),
            'tienda' => $this->isAdmin() || $this->isEmployee(),
            default => false,
        };
    }

    // Nombre que muestra Filament (nombre y apellidos)
    public function getFilamentName(): string
    {
        return trim($this->name . ' ' . $this->surname);
    }

    // Direcciones del usuario (las borradas lógicamente no salen)
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    // Carritos del usuario (solo uno puede estar activo)
    public function shoppingCarts(): HasMany
    {
        return $this->hasMany(ShoppingCart::class);
    }

    // Tiendas en las que puede trabajar (empleados)
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'store_user')->withPivot('created_at');
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isEmployee(): bool
    {
        return $this->role === UserRole::Employee;
    }

    public function isCustomer(): bool
    {
        return $this->role === UserRole::Customer;
    }
}