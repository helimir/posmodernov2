<?php

namespace App\Models;

use App\Support\Pos\StoreScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una CAMPANA de tarjetas de regalo: el LOTE DECLARADO por la tienda.
 *
 * Y EL ALCANCE POR DEFECTO es el del ROL (el mismo de las ventas): una
 * campana de otra tienda no existe para quien pregunta. El filtro no es un
 * `where` de cada pantalla: es el alcance de la propia tabla, y por eso la
 * lista y la ficha no pueden separarse.
 *
 * Y LA CAMPANA NO GUARDA SU CONTABILIDAD: cuantas se vendieron, cuanto dinero
 * entro y cuanta promocion costo salen de la SUMA de los movimientos de sus
 * tarjetas (su libro). Un contador guardado en la cabecera es una segunda
 * verdad que se desincroniza del libro.
 */
class GiftCardCampaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'name',
        'card_count',
        'granted_amount',
        'expires_at',
        'promotion_expense_category_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'string',
            'card_count' => 'integer',
            'granted_amount' => 'decimal:4',
            'expires_at' => 'date',
            'store_id' => 'integer',
            'promotion_expense_category_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    /**
     * El ALCANCE POR DEFECTO de las campanas.
     *
     * REGLA que fija este metodo: *una campana de otra tienda no se puede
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

    /**
     * La CATEGORIA de gasto donde se carga la promocion de la campana.
     */
    public function promotionCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'promotion_expense_category_id');
    }
}
