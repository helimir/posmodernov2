<?php

namespace App\Models;

use App\Domain\Numeration\PaymentMethodCatalogue;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * El MEDIO DE PAGO: su identidad (el codigo y el nombre) y su TIPO.
 *
 * Y EL TIPO lo declara el DOMINIO (`PaymentMethodCatalogue`): el vocabulario
 * del tipo es uno solo, y el modelo no lo inventa.
 *
 * Y EL MAESTRO NO TIENE ESTADO: el maestro es GLOBAL (lo comparten todas las
 * tiendas) y el estado es del vinculo por tienda (`payment_method_stores`).
 */
class PaymentMethod extends Model
{
    use HasFactory;

    /**
     * El TIPO del medio de pago de CREDITO.
     *
     * Un pago con un metodo de este tipo NO es un cobro: es DEUDA del
     * cliente, y por eso no genera movimiento de pago en su libro.
     */
    public const TYPE_CREDIT = PaymentMethodCatalogue::TIPO_CREDITO;

    /**
     * El TIPO del medio de pago de TARJETA DE REGALO.
     *
     * Un pago con un metodo de este tipo NO es un cobro en efectivo: el
     * saldo de la tarjeta es un PASIVO de la tienda, y el dinero esta en la
     * gaveta desde que la tarjeta se vendio. Pagar con una tarjeta NO mueve el
     * efectivo: mueve el pasivo, y el ingreso de la venta aparece.
     */
    public const TYPE_GIFT_CARD = PaymentMethodCatalogue::TIPO_TARJETA_REGALO;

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
