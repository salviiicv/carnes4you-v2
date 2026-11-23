<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Store extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code', 'name', 'legal_name', 'tax_id', 'street', 'postal_code', 'city', 'province', 'phone', 'email', 'timezone', 'is_active',
    ];

    protected $attributes = [
        'timezone' => 'Europe/Madrid',
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'store_user')->withPivot('created_at');
    }
}