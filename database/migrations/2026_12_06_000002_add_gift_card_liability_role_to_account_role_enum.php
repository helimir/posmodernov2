<?php

use App\Support\Database\EnumRoleRollback;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M54 — el rol `gift_card_liability`: el pasivo de las TARJETAS DE REGALO.
 *
 * POR QUE UN ROL NUEVO, Y NO EL `liability` DE SIEMPRE:
 *
 * El rol `liability` es el pasivo de la TIENDA: el credito a favor del
 * cliente de una venta anulada y las deudas a los PROVEEDORES. El pasivo de
 * las tarjetas de regalo es OTRO pasivo, con OTRO significado: el dinero que
 * la tienda tiene en la gaveta y que NO es suyo hasta que la tarjeta se gaste.
 *
 * Y MEZCLARLOS SERIA PERDER LA TRAZA: con un solo rol, el saldo de las
 * tarjetas se pierde dentro de las cuentas por pagar, y nadie puede decir
 * cuanto debe la tienda por sus tarjetas. Con dos roles, cada cuenta dice que
 * es, y el saldo de las tarjetas se puede auditar SOLO.
 *
 * EL ROL ES UN VALOR DEL ENUM DE POSTGRES (`account_role`), no un `varchar`
 * con un `CHECK`: el conjunto cerrado de los roles es del ESQUEMA, y un rol
 * que no esta en el conjunto no se puede ni escribir. Es el mismo criterio
 * que el rol `liability` (M57) y que el `inventory` (M44).
 *
 * Y EL ROL NO ES OBLIGATORIO DEL COBRO: una tienda sin el sigue cobrando
 * (la decision de la F2-13b: NINGUNA TIENDA DEJA DE COBRAR). Lo que no puede
 * es ASENTAR una tarjeta de regalo: sin cuenta donde asentar el pasivo, la
 * venta de la tarjeta no se puede escribir.
 *
 * El valor se anade FUERA de la transaccion de la migracion: en PostgreSQL un
 * valor nuevo de un enum no se puede usar en la misma transaccion que lo anade.
 */
return new class extends Migration
{
    use EnumRoleRollback;

    /**
     * El DDL de un enum no vive en la transaccion de la migracion.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement("ALTER TYPE account_role ADD VALUE IF NOT EXISTS 'gift_card_liability'");
    }

    public function down(): void
    {
        // El ROL se retira de las tiendas si no tiene asientos; el valor del
        // enum se queda, porque PostgreSQL no lo puede quitar.
        $this->retirarElRol('gift_card_liability');

        // Un valor de un enum de PostgreSQL NO se puede quitar: el enum de
        // Postgres no tiene `DROP VALUE`, y quitarlo en caliente dejaria
        // filas con un rol que ya no existe. La vuelta atras de esta
        // migracion es, por tanto, la de no hacer nada: el rol
        // `gift_card_liability` se queda como un rol VALIDO y asignable.
    }
};
