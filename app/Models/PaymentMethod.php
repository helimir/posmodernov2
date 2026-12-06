<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentMethod extends Model
{
    use HasFactory;

    /**
     * El TIPO del medio de pago de CREDITO.
     *
     * Un pago con un metodo de este tipo NO es un cobro: es DEUDA del
     * cliente, y por eso no genera movimiento de pago en su libro.
     */
    public const TYPE_CREDIT = 'credit';

    /**
     * El TIPO del medio de pago de TARJETA DE REGALO.
     *
     * Un pago con un metodo de este tipo NO es un cobro en efectivo: el
     * saldo de la tarjeta es un PASIVO de la tienda, y el dinero esta en la
     * gaveta desde que la tarjeta se vendio. Pagar con una tarjeta NO mueve el
     * efectivo: mueve el pasivo, y el ingreso de la venta aparece.
     */
    public const TYPE_GIFT_CARD = 'gift_card';

    protected $fillable = [
        'code',
        'name',
        'type',
        'country_rules',
    ];

    protected function casts(): array
    {
        return [
            'country_rules' => 'array',
            'type' => 'string',
        ];
    }

    public function stores(): HasMany
    {
        return $this->hasMany(PaymentMethodStore::class, 'payment_method_id');
    }
}
