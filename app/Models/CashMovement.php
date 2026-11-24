<?php

namespace App\Models;

use App\Enums\CashMovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashMovement extends Model
{
    // Solo tiene created_at, no updated_at
    const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'movement_type', 'amount', 'reason',
    ];

    protected function casts(): array
    {
        return [
            'movement_type' => CashMovementType::class,
            'amount' => 'decimal:2',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TpvSession::class, 'tpv_session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}