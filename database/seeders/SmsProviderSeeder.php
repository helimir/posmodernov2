<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * EL CATALOGO de TRANSPORTES del SMS: el local y el Twilio.
 *
 * Y QUE SIEMBRA, Y POR QUE:
 *
 *  - **EL LOCAL** (`local`): el transporte que NO sale a la red. Escribe el
 *    envio en el registro y lo dice. Es el unico que se puede sembrar sin
 *    afirmar una conexion que no existe: no hay ni una credencial, ni un
 *    destino, ni un tercero al que llamar. Es el mismo truco que el canal
 *    fiscal local (`local_printer`): una instalacion recien hecha tiene el
 *    modulo VIVO, y lo que no tiene son credenciales.
 *
 *  - **EL TWILIO** (`twilio`): el primer transporte REAL (ADR-0009), y el que
 *    el mantenedor eligio. Sus credenciales NO estan aqui: la fila guarda el
 *    **PREFIJO** (`TWILIO`), y las variables que lo siguen (`TWILIO_ACCOUNT_SID`,
 *    `TWILIO_AUTH_TOKEN`, `TWILIO_FROM`) las pone el despliegue.
 *
 * Y EL PREFIJO DEL LOCAL ES `null`, Y NO ES UN OLVIDO: el transporte local no
 * tiene con que autenticarse, y un prefijo en `null` es una configuracion
 * **legitima**. Es lo que hace el proveedor fiscal local con su
 * `credential_env_prefix`.
 *
 * LO QUE NO SIEMBRA, Y POR QUE:
 *
 *  - NO se siembran los demas transportes del legacy (Clickatell, Msg91,
 *    Mimsms, Onnorokomsms, ITS24): sembrarlos afirmaria un canal que nadie ha
 *    verificado. Un transporte entra en el catalogo el dia que tiene
 *    credenciales y alguien lo ha elegido.
 *
 * Es IDEMPOTENTE: el `upsert` se apoya en la restriccion unica del `code`.
 */
class SmsProviderSeeder extends Seeder
{
    /**
     * Siembra el catalogo de transportes.
     */
    public function run(): void
    {
        $now = now();

        DB::table('sms_providers')->upsert([
            [
                'code' => 'local',
                'name' => 'Registro local',
                // El transporte local no tiene con que autenticarse.
                'credential_env_prefix' => null,
                'supports_scheduling' => false,
                'status' => true,
                'sort_order' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'twilio',
                'name' => 'Twilio',
                // El PREFIJO del secreto, nunca el secreto: las variables las
                // pone el despliegue.
                'credential_env_prefix' => 'TWILIO',
                'supports_scheduling' => true,
                'status' => true,
                'sort_order' => 10,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['code'], ['name', 'credential_env_prefix', 'supports_scheduling', 'status', 'sort_order', 'updated_at']);
    }
}
