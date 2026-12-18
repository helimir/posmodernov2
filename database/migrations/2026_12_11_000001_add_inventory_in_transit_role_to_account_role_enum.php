<?php

use App\Support\Database\EnumRoleRollback;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * M58 — el rol `inventory_in_transit`: la MERCADERIA QUE VIAJA.
 *
 * POR QUE UN ROL NUEVO, Y NO EL `inventory` DE SIEMPRE:
 *
 * El rol `inventory` es donde se asienta el stock QUE ESTA EN LA TIENDA: el
 * DEBE de la compra y el HABER de la venta. Y el stock EN TRANSITO es OTRO
 * hecho: la mercaderia que ha salido del almacen origen y todavia no ha
 * llegado al destino. No esta en ninguna capa (ni en el origen ni en el
 * destino) y su valor FALTA del inventario valorado, que se deriva de los
 * lotes.
 *
 * Y MEZCLARLOS SERIA PERDER LA TRAZA: con un solo rol, el valor de lo que
 * viaja se pierde dentro del saldo del inventario, y nadie puede auditar
 * cuanto tiene la cadena en la calle. Con dos roles, cada cuenta dice que es,
 * y el stock en camino se puede auditar SOLO.
 *
 * Y EL ROL ES UN VALOR DEL ENUM DE POSTGRES (`account_role`), no un `varchar`
 * con un `CHECK`: el conjunto cerrado de los roles es del ESQUEMA, y un rol
 * que no esta en el conjunto no se puede ni escribir. Es el mismo criterio
 * que el rol `liability` (M57), que el `inventory` (M44) y que el pasivo de
 * las tarjetas de regalo (M54).
 *
 * Y EL ROL ES DE TIPO ACTIVO: el stock que viaja es un activo de la tienda
 * (es lo que tiene, aunque este en la calle). Y NO ES OBLIGATORIO DEL COBRO:
 * una tienda sin el sigue cobrando (la decision de la F2-13b: NINGUNA TIENDA
 * DEJA DE COBRAR). Lo que no puede es ASENTAR un traslado: sin cuenta donde
 * asentar la mercaderia en camino, el traslado no se puede escribir en el
 * libro, y eso se AVISA (el criterio de la F3-07: el hecho no se bloquea, la
 * contabilidad se avisa).
 *
 * El valor se anade FUERA de la transaccion de la migracion: en PostgreSQL un
 * valor nuevo de un enum no se puede usar en la misma transaccion que lo anade
 * (`unsafe use of new value`).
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
        DB::statement("ALTER TYPE account_role ADD VALUE IF NOT EXISTS 'inventory_in_transit'");
    }

    public function down(): void
    {
        // El ROL se retira de las tiendas si no tiene asientos; el valor del
        // enum se queda, porque PostgreSQL no lo puede quitar.
        $this->retirarElRol('inventory_in_transit');

        // Un valor de un enum de PostgreSQL NO se puede quitar: el enum de
        // Postgres no tiene `DROP VALUE`, y quitarlo en caliente dejaria
        // filas con un rol que ya no existe. La vuelta atras de esta
        // migracion es, por tanto, la de no hacer nada: el rol
        // `inventory_in_transit` se queda como un rol VALIDO y asignable.
    }
};
