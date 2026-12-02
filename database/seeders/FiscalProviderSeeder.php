<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * El CANAL FISCAL por defecto: el proveedor local y su entorno.
 *
 * QUE SIEMBRA, Y POR QUE:
 *
 *  - EL PROVEEDOR LOCAL (`kind = 'printer'`): el camino de ROL DUAL, en el
 *    que el sistema es emisor E imprenta. Es el unico canal que se puede
 *    sembrar sin afirmar una conexion que no existe: no hay ni una URL, ni
 *    unas credenciales, ni un actor externo. El numero de control lo genera
 *    el generador local;
 *  - SU ENTORNO, de PAPEL `issuer`: el entorno decide que despliegue se usa, y
 *    el papel dice el papel del sistema en ese despliegue.
 *
 * EL ENTORNO SIGUE AL INTERRUPTOR (`fiscal.environment`): el resolutor busca
 * el entorno de pruebas cuando el interruptor es `testing` y el de produccion
 * cuando es `production`, asi que un entorno sembrado con banderas que no
 * corresponden al interruptor NO se resuelve, y la demo se queda sin canal por
 * el que emitir. Los banderas se SIEMBRAN, no se deducen: son la declaracion
 * del despliegue.
 *
 * LO QUE NO SIEMBRA, Y POR QUE:
 *
 *  - NO se siembran proveedores de otros tipos (`pac`, `portal`): no hay a
 *    que actor externo conectarse, y sembrarlos afirmaria un canal que nadie
 *    ha verificado.
 *
 * Es IDEMPOTENTE: los `upsert` se apoyan en las restricciones unicas de cada
 * tabla.
 */
class FiscalProviderSeeder extends Seeder
{
    /**
     * El codigo del proveedor local.
     */
    private const CODIGO_PROVEEDOR = 'local_printer';

    /**
     * El codigo del entorno local.
     *
     * El codigo nombra el CANAL (el local), no el despliegue: el despliegue lo
     * dicen los banderas (`is_testing` / `is_production`), que son los que
     * consulta el resolutor.
     */
    private const CODIGO_ENTORNO = 'local';

    /**
     * El nombre del despliegue de PRUEBAS.
     */
    private const ETIQUETA_PRUEBAS = 'Canal local del despliegue de pruebas';

    /**
     * El nombre del despliegue de PRODUCCION.
     */
    private const ETIQUETA_PRODUCCION = 'Canal local del despliegue de produccion';

    /**
     * El papel del entorno sembrado: el sistema EMITE.
     */
    private const PAPEL = 'issuer';

    /**
     * El tipo del proveedor local: el de rol dual, el que hace de imprenta.
     */
    private const TIPO = 'printer';

    /**
     * Siembra el proveedor local y su entorno de pruebas.
     */
    public function run(): void
    {
        $now = now();

        foreach ($this->perfiles() as $perfilId) {
            $proveedorId = $this->proveedor((int) $perfilId, $now);

            $this->entorno((int) $perfilId, $proveedorId, $now);
        }
    }

    /**
     * Los PERFILES sembrados: el canal local se sembrea en todos, porque el
     * rol dual no es una rareza de un pais: es un papel del despliegue.
     *
     * @return list<int>
     */
    private function perfiles(): array
    {
        return DB::table('fiscal_profiles')->orderBy('id')->pluck('id')->all();
    }

    /**
     * El PROVEEDOR LOCAL del perfil.
     */
    private function proveedor(int $perfilId, Carbon $now): int
    {
        DB::table('fiscal_providers')->upsert([
            [
                'fiscal_profile_id' => $perfilId,
                'code' => self::CODIGO_PROVEEDOR,
                'name' => 'Imprenta local del sistema',
                'kind' => self::TIPO,
                // El canal local no tiene donde esperar una peticion, ni
                // quien le pida una credencial.
                'base_url' => null,
                'auth_scheme' => null,
                'credentials_ref' => null,
                // El canal local NO tiene credenciales: no hay a quien
                // autenticarse. Su prefijo en `null` es una configuracion
                // LEGITIMA, no un olvido.
                'credential_env_prefix' => null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['fiscal_profile_id', 'code'], ['name', 'kind', 'base_url', 'auth_scheme', 'credentials_ref', 'credential_env_prefix', 'is_active', 'updated_at']);

        return (int) DB::table('fiscal_providers')
            ->where('fiscal_profile_id', $perfilId)
            ->where('code', self::CODIGO_PROVEEDOR)
            ->value('id');
    }

    /**
     * EL ENTORNO local del perfil, con los banderas del DESPLIEGUE.
     *
     * REGLA que fija este metodo: *el entorno sembrado es el del despliegue
     * que dice el interruptor*. El resolutor busca el entorno con el bandera
     * que corresponde al interruptor (`is_testing` o `is_production`), asi que
     * un entorno sembrado con el otro bandera no se resuelve: el canal
     * aparece y no hay canal por el que emitir.
     *
     * Y EL CANAL ES EL MISMO EN LOS DOS DESPLIEGUES: el proveedor local es el
     * rol dual (el sistema es emisor E imprenta), y no hay ninguna autoridad
     * detras a la que conectarse. Lo que cambia de un despliegue a otro es la
     * ETIQUETA, que dice en que despliegue se esta.
     *
     * Y UN INTERRUPTOR QUE NO ES UNO DE LOS DOS no se siembra: el resolutor
     * lo rechaza con un error claro, y sembrar un entorno de pruebas para un
     * interruptor invalido taparia ese error.
     */
    private function entorno(int $perfilId, int $proveedorId, Carbon $now): void
    {
        $produccion = $this->despliegueEsProduccion();

        DB::table('fiscal_profile_environments')->upsert([
            [
                'fiscal_profile_id' => $perfilId,
                'code' => self::CODIGO_ENTORNO,
                'label' => $produccion ? self::ETIQUETA_PRODUCCION : self::ETIQUETA_PRUEBAS,
                'role' => self::PAPEL,
                'provider_id' => $proveedorId,
                'base_url' => null,
                'auth_scheme' => null,
                'is_testing' => ! $produccion,
                'is_production' => $produccion,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['fiscal_profile_id', 'code'], ['label', 'role', 'provider_id', 'base_url', 'auth_scheme', 'is_testing', 'is_production', 'updated_at']);
    }

    /**
     * EL DESPLIEGUE del interruptor: el de produccion, o el de pruebas.
     *
     * Y UN INTERRUPTOR QUE NO ES UNO DE LOS DOS es un ERROR, no un "por
     * defecto": el resolutor lo rechaza con un error claro, y sembrar aqui
     * un entorno de pruebas lo taparia.
     *
     * @throws RuntimeException Cuando el interruptor no es un despliegue.
     */
    private function despliegueEsProduccion(): bool
    {
        $nombre = (string) config('fiscal.environment', 'testing');

        if ($nombre === 'production') {
            return true;
        }

        if ($nombre === 'testing') {
            return false;
        }

        throw new RuntimeException(
            "El entorno fiscal '{$nombre}' no existe: solo se admiten testing y production."
        );
    }
}
