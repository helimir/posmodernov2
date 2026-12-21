<?php

use App\Models\BankAccount;
use App\Models\BankAccountStore;
use App\Models\Customer;
use App\Models\CustomerStore;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierStore;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\LegacyFixture;
use Tests\Support\AccountCatalogue;

/**
 * F3-59-T — EL ENSAYO DEL CORTE CUbre LA EXTRACCION: el ensayo extrae del
 * legacy, no espera a que alguien lo haga.
 *
 * EL HUECO QUE ESTA UNIDAD CIERRA: el `ops:cutover-dry-run` NUNCA tocaba la
 * conexion `legacy` (el operador extraia a mano y se lo pasaba), y la
 * extraccion es uno de los DOS pasos del corte que NO se ensayan.
 *
 * Reglas que fija:
 *
 *  - con `--legacy` el ensayo EXTRAE PRIMERO (cifras y catalogo) y USA esa
 *    extraccion como entrada: el mismo codigo que el dia, sin una segunda
 *    copia;
 *  - `--csv` y `--legacy` son MUTUAMENTE EXCLUYENTES (y `--catalogue` con
 *    `--legacy` tambien: el catalogo se extrae o se trae, nunca las dos);
 *  - sin `--legacy` el ensayo es EXACTAMENTE el de antes (`--csv` obligatorio);
 *  - la extraccion escribe FICHEROS, no datos: sin `--confirm` no se ha
 *    escrito nada EN LA BASE DE DATOS;
 *  - el codigo de salida SIGUE SIENDO EL VEREDICTO (F3-58), con y sin
 *    `--confirm`;
 *  - la extraccion es IDEMPOTENTE y NO DEJA BASURA.
 */

/**
 * El ESCENARIO: el legacy con sus cifras y su catalogo, y el v2 con su plan de
 * cuentas y sus clientes (el catalogo NO: lo trae la extraccion).
 *
 * @return array{store_id: int, user_id: int}
 */
function escena_del_ensayo_con_legacy(): array
{
    LegacyFixture::preparar();
    LegacyFixture::sembrar();

    $tienda = Store::create(['name' => 'Sucursal Centro']);

    // El PLAN de cuentas de la tienda: sin el, los saldos no tienen a donde
    // escribir su asiento.
    foreach ([
        'cash' => ['1100000', 'Efectivo y caja', 'asset'],
        'receivable' => ['1200000', 'Cuentas por cobrar', 'asset'],
        'liability' => ['2100000', 'Cuentas por pagar', 'liability'],
        'equity' => ['3100000', 'Capital social', 'equity'],
        'inventory' => ['1300000', 'Inventario de mercaderia', 'asset'],
    ] as $rol => [$codigo, $nombre, $tipo]) {
        DB::table('store_accounts')->insert([
            'account_id' => AccountCatalogue::ensure($codigo, $nombre, $tipo),
            'store_id' => $tienda->id,
            'role' => $rol,
            'status' => 'active',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // Los CLIENTES, los PROVEEDORES y la CUENTA BANCARIA: son el catalogo del
    // v2, y el legacy no tiene el documento fiscal que los identifica.
    foreach (['1' => 'JUAN DE LA VEGA', '2' => 'JOSE TORRES', '3' => 'ROBER CARLOS'] as $identificador => $nombre) {
        $cliente = Customer::create(['name' => $nombre, 'tax_id' => $identificador]);

        CustomerStore::create([
            'customer_id' => $cliente->id,
            'store_id' => $tienda->id,
            'balance' => '0.0000',
            'due' => '0.0000',
            'status' => 'active',
            'sort_order' => 0,
        ]);
    }

    foreach (['1' => 'No Supplier', '2' => 'BAKUS'] as $identificador => $nombre) {
        $proveedor = Supplier::create(['name' => $nombre, 'tax_id' => $identificador]);

        SupplierStore::create([
            'supplier_id' => $proveedor->id,
            'store_id' => $tienda->id,
            'balance' => '0.0000',
            'due' => '0.0000',
            'status' => 'active',
            'sort_order' => 0,
        ]);
    }

    $cuenta = BankAccount::create(['name' => 'Default Account']);

    BankAccountStore::create([
        'bank_account_id' => $cuenta->id,
        'store_id' => $tienda->id,
    ]);

    // Quien FIRMA: `certified_by` es una clave foranea a `users`.
    $firma = User::create([
        'name' => 'Rosa Medina',
        'email' => 'rosa.medina@ejemplo.test',
        'password' => 'contrasena-de-prueba',
    ]);

    return [
        'store_id' => (int) $tienda->id,
        'user_id' => (int) $firma->id,
    ];
}

/**
 * Los INTERRUPTORES del dia, como los exige el corte.
 */
function interruptores_del_corte(): void
{
    config([
        'fiscal.emission_enabled' => true,
        'sync.enabled' => false,
        'sync.legacy_adapter_enabled' => false,
        'print.lan_agent_enabled' => false,
    ]);
}

/**
 * El FICHERO de VALORES del stock: lo que certifica la direccion financiera
 * del cliente (el legacy solo tiene el contador de existencias).
 */
function valores_certificados_del_stock(): string
{
    $ruta = sys_get_temp_dir().'/valores-certificados-'.bin2hex(random_bytes(6)).'.csv';

    file_put_contents($ruta, "code,value\n"
        ."84719278,1234.5000\n"
        ."93376297,1500.0000\n"
        ."63168163,300.0000\n"
        ."54738453,1000.0000\n"
        ."931240157,2500.0000\n");

    return $ruta;
}

/**
 * EL ENSAYO SE EXTRAE A SI MISMO: con `--legacy` extrae las cifras y el
 * catalogo del legacy y ensaya el dia entero con esa extraccion.
 */
test('test_el_ensayo_con_legacy_extrae_el_legacy_y_ensaya_el_dia_entero', function () {
    interruptores_del_corte();

    $escena = escena_del_ensayo_con_legacy();
    $valores = valores_certificados_del_stock();

    $codigo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--legacy' => true,
        '--legacy-store' => 1,
        '--as-of' => '2026-12-01',
        '--stock-values' => $valores,
        '--by' => $escena['user_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    // El VEREDICTO.
    expect($codigo)->toBe(0)
        ->and($salida)->toContain('el corte puede hacerse');

    // Y LA EXTRACCION SE HA HECHO: el ensayo se ha extraido a si mismo, con los
    // MISMOS comandos del dia.
    expect($salida)->toContain('EXTRACCION del legacy')
        ->and($salida)->toContain('Extraccion de las cifras')
        ->and($salida)->toContain('Extraccion del catalogo');

    // Y EL DIA ENTERO: los saldos estan CARGADOS (5 de stock, 3 de cliente, 2
    // de proveedor y 1 de caja), con la FECHA DE NEGOCIO del corte...
    expect(DB::table('opening_balances')->where('store_id', $escena['store_id'])->count())->toBe(11)
        ->and(DB::table('opening_balances')->where('store_id', $escena['store_id'])
            ->where('as_of', '2026-12-01')->count())->toBe(11)
        // ...CERTIFICADOS...
        ->and(DB::table('opening_balances')->where('store_id', $escena['store_id'])
            ->whereNotNull('certified_at')->whereNotNull('certified_by')->count())->toBe(11)
        // ...y APLICADOS: el lote de apertura del stock existe.
        ->and(DB::table('inventory_lots')->where('store_id', $escena['store_id'])
            ->where('origin', 'opening')->count())->toBe(5);

    // Y EL CATALOGO HA VENIDO DEL LEGACY: el producto lo ha creado la
    // importacion de la extraccion (en la escena no habia ninguno).
    expect(DB::table('products')->where('code', '84719278')->count())->toBe(1)
        ->and(DB::table('product_stores')->where('store_id', $escena['store_id'])
            ->where('status', 'active')->count())->toBe(6);

    @unlink($valores);
});

/**
 * `--csv` Y `--legacy` NO PUEDEN VENIR LOS DOS: las cifras las trae el
 * operador o las extrae el comando, nunca las dos cosas.
 */
test('test_el_ensayo_no_acepta_el_csv_y_el_legacy_a_la_vez', function () {
    interruptores_del_corte();

    $escena = escena_del_ensayo_con_legacy();

    $codigo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--csv' => 'cifras.csv',
        '--legacy' => true,
        '--legacy-store' => 1,
        '--by' => $escena['user_id'],
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        // Y EL MOTIVO: las dos opciones, con nombre.
        ->and($salida)->toContain('--csv')
        ->and($salida)->toContain('--legacy')
        // Y NADA HA ESCRITO: ni una fila, ni un producto.
        ->and(DB::table('opening_balances')->count())->toBe(0)
        ->and(DB::table('products')->count())->toBe(0);

    // Y LO MISMO CON EL CATALOGO: con `--legacy` el catalogo se extrae del
    // legacy, y no hay dos fuentes para lo mismo.
    $codigoDelCatalogo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--catalogue' => 'catalogo/',
        '--legacy' => true,
        '--legacy-store' => 1,
        '--by' => $escena['user_id'],
    ]);

    expect($codigoDelCatalogo)->toBe(1)
        ->and(Artisan::output())->toContain('--catalogue')
        ->and(DB::table('products')->count())->toBe(0);
});

/**
 * SIN `--legacy` EL ENSAYO ES EL DE ANTES: el CSV es obligatorio.
 */
test('test_sin_legacy_el_ensayo_sigue_exigiendo_el_csv', function () {
    interruptores_del_corte();

    $escena = escena_del_ensayo_con_legacy();

    $codigo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--by' => $escena['user_id'],
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('FICHERO de cifras');
});

/**
 * LA EXTRACCION ESCRIBE FICHEROS, NO DATOS: sin `--confirm` no se ha escrito
 * nada EN LA BASE DE DATOS, y la extraccion (que es la entrada) SI se ha hecho.
 */
test('test_el_ensayo_sin_confirm_no_escribe_nada_en_la_base_de_datos', function () {
    interruptores_del_corte();

    $escena = escena_del_ensayo_con_legacy();
    $valores = valores_certificados_del_stock();

    $codigo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--legacy' => true,
        '--legacy-store' => 1,
        '--as-of' => '2026-12-01',
        '--stock-values' => $valores,
        '--by' => $escena['user_id'],
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        // Y EL MENSAJE DICE QUE NO SE HA ESCRITO NADA EN LA BASE DE DATOS.
        ->and($salida)->toContain('SIN --confirm')
        ->and($salida)->toContain('NADA EN LA BASE DE DATOS')
        // Y LA EXTRACCION SI QUE SE HA HECHO: sus ficheros son la ENTRADA.
        ->and($salida)->toContain('EXTRACCION del legacy')
        // Y EN LA BASE DE DATOS NO HAY NADA: ni un saldo, ni un producto.
        ->and(DB::table('opening_balances')->count())->toBe(0)
        ->and(DB::table('products')->count())->toBe(0);

    @unlink($valores);
});

/**
 * LA EXTRACCION NO DEJA BASURA: el directorio temporal se borra al terminar.
 */
test('test_la_extraccion_del_ensayo_no_deja_basura', function () {
    interruptores_del_corte();

    $escena = escena_del_ensayo_con_legacy();
    $valores = valores_certificados_del_stock();

    Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--legacy' => true,
        '--legacy-store' => 1,
        '--as-of' => '2026-12-01',
        '--stock-values' => $valores,
        '--by' => $escena['user_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    // EL DIRECTORIO DE LA EXTRACCION NO QUEDA: los ficheros son la entrada del
    // ensayo, no un archivo que se archiva.
    expect(glob(storage_path('app/private/ensayo-del-corte/*')))->toBeEmpty();

    // Y EL COMANDO DICE DONDE ESTUVO, para que el operador lo sepa.
    expect($salida)->toContain('Ficheros de la extraccion')
        ->and($salida)->toContain('se borran al terminar');

    @unlink($valores);
});

/**
 * EL ENSAYO CON `--legacy` SE PUEDE REPETIR: la extraccion no pisa una
 * extraccion anterior, y el dia entero no duplica nada.
 */
test('test_el_ensayo_con_legacy_se_puede_repetir_sin_duplicar_nada', function () {
    interruptores_del_corte();

    $escena = escena_del_ensayo_con_legacy();
    $valores = valores_certificados_del_stock();

    $opciones = [
        '--store' => $escena['store_id'],
        '--legacy' => true,
        '--legacy-store' => 1,
        '--as-of' => '2026-12-01',
        '--stock-values' => $valores,
        '--by' => $escena['user_id'],
        '--confirm' => true,
    ];

    $primero = Artisan::call('ops:cutover-dry-run', $opciones);
    $salidaDelPrimero = Artisan::output();

    $segundo = Artisan::call('ops:cutover-dry-run', $opciones);
    $salidaDelSegundo = Artisan::output();

    expect($primero)->toBe(0)
        ->and($segundo)->toBe(0)
        ->and($salidaDelPrimero)->toContain('el corte puede hacerse')
        ->and($salidaDelSegundo)->toContain('el corte puede hacerse')
        // Y NO HAY NADA DUPLICADO: ni un saldo mas, ni un lote mas, ni un
        // producto mas.
        ->and(DB::table('opening_balances')->where('store_id', $escena['store_id'])->count())->toBe(11)
        ->and(DB::table('inventory_lots')->where('store_id', $escena['store_id'])
            ->where('origin', 'opening')->count())->toBe(5)
        ->and(DB::table('products')->where('code', '84719278')->count())->toBe(1);

    @unlink($valores);
});

/**
 * EL VALOR DEL STOCK LO CERTIFICA LA DIRECCION FINANCIERA: sin el fichero, la
 * extraccion no sale, y el veredicto NO es "el corte puede hacerse".
 */
test('test_el_ensayo_con_legacy_sin_los_valores_del_stock_no_puede_hacerse', function () {
    interruptores_del_corte();

    $escena = escena_del_ensayo_con_legacy();

    $codigo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--legacy' => true,
        '--legacy-store' => 1,
        '--as-of' => '2026-12-01',
        '--by' => $escena['user_id'],
        '--confirm' => true,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        // Y NO dice que el corte puede hacerse.
        ->and($salida)->not->toContain('el corte puede hacerse')
        // Y DICE que falta, y DE QUE producto.
        ->and($salida)->toContain('84719278')
        ->and($salida)->toContain('valor')
        // Y NO HA ESCRITO NADA: un valor de cero seria certificar un cero.
        ->and(DB::table('opening_balances')->count())->toBe(0);

    // Y EL CODIGO DE SALIDA SIGUE SIENDO EL VEREDICTO, SIN `--confirm` TAMBIEN:
    // una extraccion que no sale es un corte que no se puede hacer.
    $codigoSinConfirm = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--legacy' => true,
        '--legacy-store' => 1,
        '--as-of' => '2026-12-01',
        '--by' => $escena['user_id'],
    ]);

    expect($codigoSinConfirm)->toBe(1)
        ->and(Artisan::output())->toContain('NADA EN LA BASE DE DATOS');
});

/**
 * `--legacy` NECESITA LA TIENDA DEL LEGACY: son dos espacios de
 * identificadores, y la tienda del legacy no se deduce de la del v2.
 */
test('test_el_ensayo_con_legacy_necesita_la_tienda_del_legacy', function () {
    interruptores_del_corte();

    $escena = escena_del_ensayo_con_legacy();

    $codigo = Artisan::call('ops:cutover-dry-run', [
        '--store' => $escena['store_id'],
        '--legacy' => true,
        '--by' => $escena['user_id'],
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('--legacy-store')
        ->and(DB::table('opening_balances')->count())->toBe(0);
});
