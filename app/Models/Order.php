<?php

namespace App\Models;

use App\Enums\FulfillmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\OrderChannel;
use App\Enums\OrderPaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    // Los pedidos los crea siempre código del servidor, por eso el fillable incluye los datos de creación.
    protected $fillable = [
        'order_number', 'store_id', 'user_id', 'employee_id', 'tpv_session_id', 'channel', 'fulfillment_type', 'payment_status', 'fulfillment_status', 'delivery_zone_id', 'shipping_address_id', 'billing_address_id', 'shipping_address', 'billing_address', 'invoice_customer', 'invoice_required', 'customer_name', 'customer_phone', 'customer_email', 'discount_id', 'discount_code', 'discount_amount', 'subtotal_net', 'shipping_net', 'shipping_vat', 'tax_amount', 'total_gross', 'customer_notes', 'internal_notes', 'placed_at', 'payment_expires_at', 'cancellation_requested_at', 'cancellation_requested_by', 'cancellation_reason',
    ];

    // Mismos valores por defecto que la base de datos
    protected $attributes = [
        'fulfillment_type' => 'pickup',
        'payment_status' => 'unpaid',
        'fulfillment_status' => 'pending_payment',
        'discount_amount' => '0.00',
        'shipping_net' => '0.00',
        'shipping_vat' => '0.00',
    ];

    protected function casts(): array
    {
        return [
            'channel' => OrderChannel::class,
            'fulfillment_type' => FulfillmentType::class,
            'payment_status' => OrderPaymentStatus::class,
            'fulfillment_status' => FulfillmentStatus::class,
            'shipping_address' => 'array',
            'billing_address' => 'array',
            'invoice_customer' => 'array',
            'invoice_required' => 'boolean',
            'discount_amount' => 'decimal:2',
            'subtotal_net' => 'decimal:2',
            'shipping_net' => 'decimal:2',
            'shipping_vat' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_gross' => 'decimal:2',
            'placed_at' => 'datetime',
            'payment_expires_at' => 'datetime',
            'ready_at' => 'datetime',
            'expires_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancellation_requested_at' => 'datetime',
            'cancellation_requested_by' => 'integer',
        ];
    }

    public static function nextOrderNumber(): string
    {
        $next = DB::selectOne("SELECT nextval('order_number_seq') AS n")->n;
        return sprintf('C4Y-%d-%06d', now()->year, $next);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    // Cliente (nulo solo en ventas de mostrador sin cliente)
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Empleado que hizo la venta en el TPV
    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    public function tpvSession(): BelongsTo
    {
        return $this->belongsTo(TpvSession::class, 'tpv_session_id');
    }

    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class);
    }

    public function shippingAddressRecord(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'shipping_address_id');
    }

    public function billingAddressRecord(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'billing_address_id');
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    // Usuario que solicitó la cancelación del pedido.
    public function cancellationRequestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancellation_requested_by');
    }
}