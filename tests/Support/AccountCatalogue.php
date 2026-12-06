<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * EL CATALOGO DE CUENTAS de la suite: la cuenta que se pide, exista o no.
 *
 * REGLA que fija esta clase: *el codigo de una cuenta es su clave natural, y
 * el catalogo de cuentas es un MAESTRO compartido por todas las tiendas*.
 *
 * EL POR QUE: una escena que necesita un plan de cuentas (una tienda con su
 * caja, su cartera y sus ingresos) NO puede INSERTAR sus cuentas a pelo: si
 * otra prueba ya dejo ese codigo sembrado, el INSERT revienta con
 * `accounts_code_unique`, y la prueba muere por el estado que otro dejo. En
 * `main` eso pasaba: `tests/Feature/I18n` y `tests/Feature/Domain` corren
 * antes que `tests/Feature/Accounting` en el orden inverso, dejan el
 * catalogo de demostracion sembrado FUERA de la transaccion, y los tests de
 * saldos de apertura morian con ese error.
 *
 * Y LO QUE SE PIDE ES JUSTO ESO: *la cuenta con ESE codigo*. Si ya existe, se
 * REUTILIZA (la cuenta es del catalogo, no de la escena); si no, se crea (con
 * el nombre y el tipo que pide la escena). Lo que es de la ESCENA es su PLAN
 * (los vinculos con la tienda, en `store_accounts`), y eso lo escribe la
 * escena.
 *
 * Y NO ES UN ARREGLO QUE ESCONDA ALGO: una cuenta con el MISMO codigo y otro
 * tipo seria un DEFECTO del dominio, y el dominio lo rechaza (`ChartOfAccounts::
 * create()`). Aqui el tipo se respeta: si la cuenta existe con otro tipo, se
 * dice, y no se reescribe en silencio.
 */
final class AccountCatalogue
{
    /**
     * La CUENTA del catalogo con ese codigo: se crea si no existe.
     *
     * @param  string  $code  El codigo de la cuenta: su clave natural.
     * @param  string  $name  El nombre, el de la escena si la cuenta no
     *                        existe todavia.
     * @param  string  $type  El tipo contable ('asset', 'liability', …).
     *
     * @throws \RuntimeException Si la cuenta existe con OTRO tipo: dos
     *                           cuentas distintas no pueden compartir codigo.
     */
    public static function ensure(string $code, string $name, string $type): int
    {
        $existente = DB::table('accounts')->where('code', $code)->first();

        if ($existente !== null) {
            if ((string) $existente->type !== $type) {
                throw new \RuntimeException(
                    "La cuenta {$code} ya existe con el tipo '{$existente->type}' "
                    ."y se ha pedido con el tipo '{$type}': dos cuentas distintas "
                    .'no pueden compartir el codigo.'
                );
            }

            return (int) $existente->id;
        }

        return (int) DB::table('accounts')->insertGetId([
            'code' => $code,
            'name' => $name,
            'type' => $type,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
