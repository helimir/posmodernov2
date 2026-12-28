<?php

namespace App\Models;

use App\Support\Pos\StoreScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un PEDIDO: el COMPROMISO COMERCIAL del cliente.
 *
 * Y NO ES UNA COTIZACION (la oferta que caduca) ni el CARRITO APARTADO del
 * mostrador (`pos_holdings`): son tres cosas distintas, con tres tablas
 * distintas (ADR-0007).
 *
 * Y EL ALCANCE POR DEFECTO es el del ROL: un pedido de otra tienda no existe
 * para quien pregunta. Y NO GUARDA TOTALES: el total es el del motor.
 */
class Order extends Model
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
        'placed_at',
        'confirmed_at',
        'confirmed_by',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'converted_at',
        'converted_by',
        'sale_id',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'placed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'converted_at' => 'datetime',
            'status' => 'string',
            'store_id' => 'integer',
            'customer_id' => 'integer',
            'series_id' => 'integer',
            'number' => 'integer',
            'confirmed_by' => 'integer',
            'cancelled_by' => 'integer',
            'converted_by' => 'integer',
            'sale_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    /**
     * El ALCANCE POR DEFECTO de los pedidos.
     *
     * REGLA que fija este metodo: *un pedido de otra tienda no se puede leer*.
     * Y el alcance es el del ROL: el de `PosContext::scopeIds()`.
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
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    /**
     * La VENTA que salio del pedido, si la hubo.
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id');
    }
}
