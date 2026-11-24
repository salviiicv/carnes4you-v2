<?php

namespace App\Models;

use App\Enums\HistoryStatusType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderStatusHistory extends Model
{
    // solo tiene created_at, no updated_at
    const UPDATED_AT = null;

    protected $fillable = [
        'status_type', 'from_status', 'to_status', 'changed_by', 'note',
    ];

    protected function casts(): array
    {
        return ['status_type' => HistoryStatusType::class];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    // Quién hizo el cambio (nulo si fue automático)
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}