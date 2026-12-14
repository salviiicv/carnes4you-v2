<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\TransactionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderPayment extends Model
{
    // order_id no es fillable: se asigna siempre a través de $order->payments()
    protected $fillable = [
        'tpv_session_id', 'payment_method', 'payment_type', 'status', 'amount', 'amount_tendered', 'change_given', 'provider', 'provider_reference', 'paid_at', 'is_surplus',
    ];

    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'payment_type' => PaymentType::class,
            'status' => TransactionStatus::class,
            'amount' => 'decimal:2',
            'amount_tendered' => 'decimal:2',
            'change_given' => 'decimal:2',
            'paid_at' => 'datetime',
            'is_surplus' => 'boolean',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function tpvSession(): BelongsTo
    {
        return $this->belongsTo(TpvSession::class, 'tpv_session_id');
    }
}