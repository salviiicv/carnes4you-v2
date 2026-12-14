<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Invoice extends Model
{
    // Las facturas las crea siempre un servicio del servidor.
    protected $fillable = [
        'store_id',
        'order_id',
        'series',
        'number',
        'invoice_type',
        'rectifies_invoice_id',
        'replaces_invoice_id',
        'rectification_reason',
        'status',
        'issued_at',
        'operation_at',
        'issuer',
        'customer',
        'subtotal_net',
        'tax_amount',
        'total_gross',
    ];

    protected $attributes = [
        'status' => 'issued',
    ];

    protected function casts(): array
    {
        return [
            'invoice_type' => InvoiceType::class,
            'status' => InvoiceStatus::class,
            'issued_at' => 'datetime',
            'operation_at' => 'datetime',
            'issuer' => 'array',
            'customer' => 'array',
            'subtotal_net' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_gross' => 'decimal:2',
        ];
    }

    // Siguiente número de factura de una tienda y serie.
    // Debe llamarse dentro de la misma transacción que inserta la factura.
    public static function nextNumber(int $storeId, string $series): int
    {
        DB::select(
            'SELECT pg_advisory_xact_lock(?::int, ?::int)',
            [$storeId, crc32($series) & 0x7FFFFFFF]
        );

        $max = DB::table('invoices')
            ->where('store_id', $storeId)
            ->where('series', $series)
            ->max('number');

        return ((int) $max) + 1;
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    // Factura que esta rectifica.
    public function rectifiedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'rectifies_invoice_id');
    }

    // Rectificativas que apuntan a esta factura.
    public function rectifications(): HasMany
    {
        return $this->hasMany(Invoice::class, 'rectifies_invoice_id');
    }

    // Factura simplificada que esta factura completa sustituye.
    public function replacedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'replaces_invoice_id');
    }

    // Facturas que sustituyen a esta factura.
    public function replacements(): HasMany
    {
        return $this->hasMany(Invoice::class, 'replaces_invoice_id');
    }

    public function taxLines(): HasMany
    {
        return $this->hasMany(InvoiceTaxLine::class);
    }
}