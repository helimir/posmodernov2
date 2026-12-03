<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * El MOVIMIENTO del LIBRO del proveedor: el mini-libro de sus deudas.
 *
 * El libro del proveedor tiene la misma forma que el del cliente
 * (`customer_ledger_entries`): el `type` dice QUE paso, el `amount` va CON SU
 * SIGNO (positivo es lo que la tienda DEBE al proveedor, y negativo es el
 * anticipo: lo que el proveedor le debe a la tienda) y el `balance_after` es
 * el saldo DERIVADO tras el movimiento.
 *
 * El `type` es un ENUM DE POSTGRES (`supplier_ledger_entry_type`), no un
 * `varchar` con un `CHECK`: un tipo nuevo en el esquema es un enum, y su
 * conjunto es cerrado.
 */
class SupplierLedgerEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'supplier_id',
        'store_id',
        'type',
        'reference_no',
        'opening_balance_id',
        'amount',
        'balance_after',
        'entry_date',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'supplier_id' => 'integer',
            'store_id' => 'integer',
            'type' => 'string',
            'opening_balance_id' => 'integer',
            'amount' => 'decimal:4',
            'balance_after' => 'decimal:4',
            'entry_date' => 'date',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }
}
