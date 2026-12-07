<?php

namespace App\Models;

use App\Support\Pos\StoreScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una COTIZACION: el documento que se le OFRECE al cliente.
 *
 * Y EL ALCANCE POR DEFECTO es el del ROL (el mismo de las ventas): una
 * cotizacion de otra tienda no existe para quien pregunta. El filtro no es un
 * `where` de cada pantalla: es el alcance de la propia tabla, y por eso la
 * lista y la ficha no pueden separarse, y una pantalla nueva no puede
 * olvidarlo.
 *
 * Y LA COTIZACION NO GUARDA TOTALES: el total es el del motor de impuestos,
 * como el del presupuesto y el de la venta. Un total guardado aparte del
 * motor es una segunda verdad.
 */
class Quotation extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'customer_id',
        'series_id',
        'number',
        'reference_no',
        'status',
        'business_date',
        'issued_at',
        'valid_until',
        'notes',
        'sale_id',
        'cancelled_at',
        'cancel_reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'valid_until' => 'date',
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'status' => 'string',
            'store_id' => 'integer',
            'customer_id' => 'integer',
            'series_id' => 'integer',
            'number' => 'integer',
            'sale_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    /**
     * El ALCANCE POR DEFECTO de las cotizaciones.
     *
     * REGLA que fija este metodo: *una cotizacion de otra tienda no se puede
     * leer*. Y el alcance es el del ROL: el de `PosContext::scopeIds()`.
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new StoreScope);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class, 'quotation_id');
    }

    /**
     * La VENTA que salio de la cotizacion, si la hubo.
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }
}
