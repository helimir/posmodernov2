<?php

use App\Domain\Fiscal\Enums\ProviderKind;
use App\Domain\Fiscal\FiscalProviderResolver;
use App\Print\PrintProfiles;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithoutWrappingTransaction;

/**
 * F3-16 — los SEEDERS siembran el CANAL PROPIO y el DESTINO de impresion.
 *
 * REGLA que fija este test: *la demo se puede emitir sola*.
 *
 * Y son tres cosas, y las tres son DATOS de la semilla (no codigo):
 *
 *  - el PROVEEDOR local, de tipo `printer`: el sistema es emisor E imprenta
 *    (el rol dual), y es el unico canal que se puede sembrar sin afirmar una
 *    conexion que no existe;
 *  - su ENTORNO de emision, de papel `issuer`, con el proveedor apuntado: sin
 *    entorno no hay canal por el que emitir, y el resolutor dice
 *    "no hay canal por el que emitir";
 *  - el DESTINO de impresion `lan_agent` de la tienda de demostracion, que es
 *    lo que permite encolar el ticket y probar el agente LAN de extremo a
 *    extremo contra el demo.
 *
 * Y EL ENTORNO SIGUE AL INTERRUPTOR (`fiscal.environment`): el entorno es el
 * del despliegue, y un despliegue en produccion que se siembra con el entorno
 * de pruebas no tiene canal por el que emitir.
 *
 * Los tests van SIN transaccion envolvente (`WithoutWrappingTransaction`): un
 * `migrate:fresh` DENTRO de una transaccion la aborta entera, porque el DDL de
 * PostgreSQL no vive dentro de la transaccion que la prueba abrio.
 */
uses(WithoutWrappingTransaction::class);

afterEach(function () {
    DB::table('legacy_translation_map')->delete();

    DB::table('users')->whereIn('email', [
        'test@example.com',
        'cashier@example.com',
    ])->delete();

    DB::statement(
        'TRUNCATE customer_ledger_entries, sales, customers, stores, fiscal_profiles,'
        .' countries, currencies RESTART IDENTITY CASCADE'
    );
});

/**
 * F3-16 — el canal propio queda sembrado: el proveedor local y su entorno.
 *
 * REGLA que fija: *el perfil fiscal del demo tiene un entorno de emision con
 * papel de emisor y su proveedor*: sin el, el canal no se puede resolver y la
 * demo no emite.
 */
test('test_la_semilla_siembra_el_canal_propio_con_su_proveedor_y_su_entorno_de_emision', function () {
    Artisan::call('migrate:fresh', ['--seed' => true]);

    // 1. La TIENDA de demostracion, con su perfil fiscal declarado.
    $tienda = DB::table('stores')->where('code_name', 'DEMO')->first();

    expect($tienda)->not->toBeNull('La semilla no siembra la tienda de demostracion.');

    $perfilId = (int) $tienda->fiscal_profile_id;

    expect($perfilId)->toBeGreaterThan(0, 'La tienda de demostracion no declara su perfil fiscal.');

    // 2. EL ENTORNO de emision: el de papel `issuer`, con su proveedor.
    $entorno = DB::table('fiscal_profile_environments')
        ->where('fiscal_profile_id', $perfilId)
        ->where('role', 'issuer')
        ->first();

    expect($entorno)->not->toBeNull('El perfil fiscal del demo no tiene entorno de emision.')
        ->and((int) $entorno->provider_id)->not->toBe(0, 'El entorno de emision no declara su proveedor.');

    // 3. Y el PROVEEDOR es el local, de tipo `printer` (el rol dual).
    $proveedor = DB::table('fiscal_providers')->where('id', (int) $entorno->provider_id)->first();

    expect($proveedor)->not->toBeNull()
        ->and((string) $proveedor->kind)->toBe('printer')
        ->and((bool) $proveedor->is_active)->toBeTrue();

    // 4. Y EL CANAL SE RESUELVE: no basta con que las filas existan, tiene que
    //    salir el tipo del proveedor por el camino de la resolucion.
    $serie = DB::table('fiscal_series')
        ->where('store_id', (int) $tienda->id)
        ->where('series_role', 'document')
        ->orderBy('id')
        ->first();

    expect($serie)->not->toBeNull('La tienda de demostracion no tiene serie de documento.');

    $tipo = (new FiscalProviderResolver(DB::connection()))
        ->kind((int) $serie->id);

    expect($tipo)->toBe(ProviderKind::Printer);
});

/**
 * F3-16 — el entorno sembrado corresponde al interruptor `fiscal.environment`.
 *
 * REGLA que fija: *el entorno de emision es el del despliegue*. Con el
 * interruptor en `testing` el entorno sembrado es el de pruebas; con el
 * interruptor en `production` es el de produccion. Un despliegue en produccion
 * sembrado con el entorno de pruebas no tiene canal por el que emitir, y el
 * error sale tarde y en produccion.
 */
test('test_el_entorno_sembrado_corresponde_al_interruptor_del_despliegue', function () {
    // 1. El interruptor en PRUEBAS: el entorno sembrado es el de pruebas.
    config(['fiscal.environment' => 'testing']);

    Artisan::call('migrate:fresh', ['--seed' => true]);

    $tienda = DB::table('stores')->where('code_name', 'DEMO')->first();
    $perfilId = (int) $tienda->fiscal_profile_id;

    $entorno = DB::table('fiscal_profile_environments')
        ->where('fiscal_profile_id', $perfilId)
        ->where('role', 'issuer')
        ->first();

    expect((bool) $entorno->is_testing)->toBeTrue()
        ->and((bool) $entorno->is_production)->toBeFalse();

    // 2. Y el interruptor en PRODUCCION: el entorno sembrado es el de
    //    produccion, y el de pruebas deja de servir.
    config(['fiscal.environment' => 'production']);

    Artisan::call('db:seed', ['--force' => true]);

    $entorno = DB::table('fiscal_profile_environments')
        ->where('fiscal_profile_id', $perfilId)
        ->where('role', 'issuer')
        ->first();

    expect((bool) $entorno->is_production)->toBeTrue()
        ->and((bool) $entorno->is_testing)->toBeFalse();
});

/**
 * F3-16 — la tienda de demostracion tiene UN destino de impresion, y es suyo.
 *
 * REGLA que fija: *el destino de impresion del demo es `lan_agent` y es el
 * UNICO activo de la tienda*. El encolado del ticket no elige destino: con
 * mas de uno activo no se encola nada (el sistema no elige por el cajero), y
 * con ninguno tampoco.
 */
test('test_la_tienda_de_demostracion_tiene_un_unico_destino_de_impresion_lan_agent', function () {
    Artisan::call('migrate:fresh', ['--seed' => true]);

    $tienda = DB::table('stores')->where('code_name', 'DEMO')->first();

    $destinos = DB::table('print_targets')->where('store_id', (int) $tienda->id)->get();

    // 1. UN SOLO destino: el que el encolado necesita para no dudar.
    expect($destinos)->toHaveCount(1);

    $destino = $destinos->first();

    // 2. Y es el del AGENTE LAN, activo, con su impresora del catalogo.
    expect((string) $destino->transport)->toBe('lan_agent')
        ->and((bool) $destino->is_active)->toBeTrue();

    $impresora = DB::table('printers')->where('id', (int) $destino->printer_id)->first();

    expect($impresora)->not->toBeNull('El destino de impresion no declara su impresora.');

    // 3. Y DECLARA lo que el renderer necesita: el perfil ESC/POS, la
    //    codepagina, el ancho de linea, el soporte de QR y el limite del QR.
    expect((string) $destino->printer_profile)->not->toBe('')
        ->and((string) $destino->charset)->not->toBe('')
        ->and((int) $destino->char_per_line)->toBeGreaterThan(0)
        ->and((bool) $destino->supports_qr)->toBeTrue()
        ->and((int) $destino->max_qr_payload_bytes)->toBeGreaterThan(0);

    // 4. Y el perfil y la codepagina son los que la libreria de impresion
    //    CONOCE: un destino que declara un perfil que no existe no puede
    //    componer un ticket.
    $perfil = PrintProfiles::carga((string) $destino->printer_profile);

    expect(PrintProfiles::tablaDeCodepagina($perfil, (string) $destino->charset))
        ->toBeGreaterThanOrEqual(0);

    // 5. Y la TIENDA IMPRIME AUTOMATICAMENTE: el interruptor del encolado.
    expect((bool) DB::table('store_settings')
        ->where('store_id', (int) $tienda->id)
        ->value('auto_print'))->toBeTrue();
});
