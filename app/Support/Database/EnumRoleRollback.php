<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * La VUELTA ATRAS de un ROL de enum: lo que SI se puede deshacer, y lo que no.
 *
 * REGLA que fija este trait: *un valor de un enum de PostgreSQL no se puede
 * quitar* (no hay `DROP VALUE`), y una migracion que solo anade un valor no
 * tiene nada mas que deshacer. Por eso su `down()` no hacia NADA, y un
 * rollback "exitoso" no cambiaba nada: las tiendas se quedaban con un rol que
 * el codigo revertido ya no conoce.
 *
 * Y LO QUE SI SE PUEDE DESHACER ES EL ROL, y por eso la vuelta atras hace dos
 * cosas:
 *
 *  - SE NIEGA si el rol ya tiene asientos: retirarlo dejaria movimientos
 *    huerfanos, y un rollback que deja la base peor es peor que no tener
 *    rollback. El operador se entera en vez de quedarse con una base a medias.
 *  - Y SI NO TIENE ASIENTOS, RETIRA el rol de las tiendas: el valor del enum
 *    se queda (es inocuo), pero ninguna tienda lo cumple ya, que es lo que
 *    significa "esto no existe".
 *
 * Y EL VALOR DEL ENUM SE QUEDA, y se dice por que: en PostgreSQL no se puede
 * quitar, y un valor que nadie usa no hace dano.
 */
trait EnumRoleRollback
{
    /**
     * RETIRA el rol de las tiendas, si no tiene asientos.
     *
     * @throws RuntimeException Cuando el rol tiene asientos en alguna tienda.
     */
    protected function retirarElRol(string $rol): void
    {
        $cuentas = DB::table('store_accounts')
            ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
            ->where('store_accounts.role', $rol)
            ->orderBy('store_accounts.store_id')
            ->get([
                'store_accounts.store_id as store_id',
                'accounts.code as code',
            ]);

        foreach ($cuentas as $cuenta) {
            $movimientos = DB::table('ledger_lines')
                ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
                ->where('ledger_entries.store_id', (int) $cuenta->store_id)
                ->where('ledger_lines.account_code', (string) $cuenta->code)
                ->count();

            if ($movimientos > 0) {
                throw new RuntimeException(
                    "El rol `{$rol}` tiene {$movimientos} asientos en la cuenta {$cuenta->code} de la tienda {$cuenta->store_id}: no se puede retirar sin dejarlos huerfanos."
                );
            }
        }

        DB::table('store_accounts')->where('role', $rol)->delete();
    }
}
