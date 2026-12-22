<?php

namespace Database\Seeders;

use App\Domain\Stores\BusinessStores;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * El DESTINO DE IMPRESION de la tienda de demostracion: el del AGENTE LAN.
 *
 * Lo que trae:
 *
 *  - La IMPRESORA del catalogo (`printers`): la identidad del modelo, que se
 *    puede reutilizar en varias tiendas. Su codigo es su clave natural, y es
 *    el codigo que el agente declara en su inventario: sin la fila en el
 *    catalogo, el heartbeat avisa de que el destino no esta cubierto;
 *  - El DESTINO (`print_targets`): la impresora concreta en la tienda
 *    concreta, con su transporte, su perfil ESC/POS, su codepagina, su ancho
 *    de linea y su soporte de QR.
 *
 * LAS CAPACIDADES SON DATO, NO CODIGO (design D5): el renderer consulta las
 * capacidades REALES del perfil declarado antes de componer una sola letra, y
 * un destino que declara una linea mas larga que su papel no recorta el
 * comprobante en silencio: falla en el servidor.
 *
 * Y EL ANCHO DE 120 CARACTERES NO ES UN CAPRICHO: la referencia de la
 * providencia que lleva el perfil venezolano mide 119 caracteres, y el
 * comprobante la imprime CON la palabra "Emitido conforme a" delante. Con un
 * ancho de 42 (el de una termica de 80 mm) el comprobante del demo no
 * cabria, y el destino rechazaria el ticket entero. Es el ancho del DESTINO
 * DE DEMOSTRACION, no el de una impresora de verdad: una tienda real declara
 * el ancho de SU impresora.
 *
 * Y EL ENDPOINT ES UNA DECLARACION, NO UNA CONEXION: el transporte
 * `lan_agent` lo escribe el AGENTE, que es quien conoce la impresora; el
 * servidor solo deja el trabajo encolado y NUNCA marca ese endpoint. El
 * esquema lo exige (un transporte fisico declara donde se escriben los
 * bytes), asi que se declara uno de DEMOSTRACION, que no apunta a ninguna
 * impresora de verdad.
 *
 * Y ES EL UNICO DESTINO ACTIVO DE LA TIENDA: el encolado del ticket NO
 * elige destino (con mas de uno activo no se encola nada, porque el sistema
 * no elige por el cajero), asi que un segundo destino activo dejaria el
 * ticket del demo sin imprimir.
 *
 * Es IDEMPOTENTE: los `upsert` se apoyan en las restricciones unicas de cada
 * tabla (`printers.code` y `print_targets (store_id, name)`).
 */
class DemoPrintTargetSeeder extends Seeder
{
    /**
     * El codigo de la impresora del catalogo.
     *
     * Es la clave natural del catalogo, y es el codigo que el agente LAN
     * declara en su inventario.
     */
    private const CODIGO_IMPRESORA = 'DEMO-TERMICA';

    /**
     * El nombre de la impresora del catalogo.
     */
    private const NOMBRE_IMPRESORA = 'Termica de demostracion';

    /**
     * El nombre del destino, unico dentro de la tienda.
     */
    private const NOMBRE_DESTINO = 'Caja de la tienda de demostracion';

    /**
     * El TRANSPORTE: el del agente de la LAN.
     */
    private const TRANSPORTE = 'lan_agent';

    /**
     * El ENDPOINT de DEMOSTRACION.
     *
     * No apunta a ninguna impresora: el agente es quien escribe los bytes y
     * es quien conoce la impresora. El esquema lo exige para un transporte
     * fisico.
     */
    private const ENDPOINT = 'tcp://demo-impresora.local:9100';

    /**
     * El PERFIL ESC/POS de la impresora.
     */
    private const PERFIL = 'default';

    /**
     * La CODEPAGINA de la impresora.
     *
     * CP850 y no CP858 porque CP858 NO es codificable en la libreria de
     * impresion: el texto saldria con signos de interrogacion, y un ticket
     * con signos de interrogacion es un ticket mudo.
     */
    private const CODEPAGINA = 'CP850';

    /**
     * El ANCHO de linea del destino, en caracteres.
     */
    private const ANCHO = 120;

    /**
     * El LIMITE del payload del QR, en bytes.
     */
    private const LIMITE_QR = 512;

    /**
     * Si la impresora del demo sabe hacer QR.
     */
    private const SABE_QR = true;

    /**
     * Siembra la impresora del catalogo y el destino de la tienda de
     * demostracion.
     */
    public function run(): void
    {
        $now = now();

        $tienda = (int) DB::table('stores')->where('code_name', BusinessStores::DEMO_CODE_NAME)->value('id');

        if ($tienda === 0) {
            // Sin tienda no hay destino: el destino es de una tienda.
            return;
        }

        $impresoraId = $this->impresora($now);

        $this->destino($tienda, $impresoraId, $now);
    }

    /**
     * La IMPRESORA del catalogo.
     *
     * Su codigo es su clave natural, y el `upsert` se apoya en el indice
     * unico de la columna.
     */
    private function impresora(Carbon $now): int
    {
        DB::table('printers')->upsert([
            [
                'code' => self::CODIGO_IMPRESORA,
                'name' => self::NOMBRE_IMPRESORA,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['code'], ['name', 'is_active', 'updated_at']);

        return (int) DB::table('printers')->where('code', self::CODIGO_IMPRESORA)->value('id');
    }

    /**
     * El DESTINO de impresion de la tienda de demostracion.
     *
     * Su nombre es unico dentro de la tienda, y el `upsert` se apoya en esa
     * restriccion: sembrar dos veces no puede dejar dos destinos.
     */
    private function destino(int $tienda, int $impresoraId, Carbon $now): void
    {
        DB::table('print_targets')->upsert([
            [
                'printer_id' => $impresoraId,
                'store_id' => $tienda,
                'name' => self::NOMBRE_DESTINO,
                'transport' => self::TRANSPORTE,
                'endpoint' => self::ENDPOINT,
                'printer_profile' => self::PERFIL,
                'char_per_line' => self::ANCHO,
                'charset' => self::CODEPAGINA,
                'max_qr_payload_bytes' => self::LIMITE_QR,
                'supports_qr' => self::SABE_QR,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['store_id', 'name'], [
            'printer_id', 'transport', 'endpoint', 'printer_profile', 'char_per_line',
            'charset', 'max_qr_payload_bytes', 'supports_qr', 'is_active', 'updated_at',
        ]);
    }
}
