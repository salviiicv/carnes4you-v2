<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceTaxLine extends Model
{
    public $timestamps = false;

    // invoice_id no es fillable: se asigna siempre a través de $invoice->taxLines()
    protected $fillable = [
        'vat_rate', 'taxable_base', 'tax_amount',
    ];

    protected function casts(): array
    {
        return [
            'vat_rate' => 'decimal:2',
            'taxable_base' => 'decimal:2',
            'tax_amount' => 'decimal:2',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}