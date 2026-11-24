<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    // Solo tiene created_at, no updated_at
    const UPDATED_AT = null;

    protected $fillable = [
        'provider', 'event_id', 'event_type', 'processed_at',
    ];

    protected function casts(): array
    {
        return ['processed_at' => 'datetime'];
    }
}