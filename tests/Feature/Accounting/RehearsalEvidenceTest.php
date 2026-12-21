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
 * F3-60-T — LA EVIDENCIA DEL ENSAYO ES LA QUE SE ARCHIVA: la salida del
 * comando, no los ficheros.
 *
 * REGLA que fija: *la evidencia del ensayo es la SALIDA del comando*. Los
 * ficheros de la extracción son la ENTRADA del ensayo, y el comando los borra
 * siempre: archivar un fichero que el comando destruye es archivar algo que no
 * existe el día que se mire.
 *
 * Y LO QUE SE ARCHIVA SON DOS COSAS: la salida del ensayo (que dice el
 * veredicto) y el checklist en JSON (que dice las cifras, con quién se
 * certificaron y cuándo). El checklist en JSON es UN JSON y nada más: una
 * evidencia con texto mezclado no se puede archivar ni comparar.
 *
 * Y EL ENSAYO ES IDEMPOTENTE: se puede repetir, y el segundo ensayo dice lo
 * mismo sin duplicar nada.
 *
 * Y ESTA PRUEBA ES LA DEL ESPEJO: el legacy de verdad es MySQL y la CI no
 * tiene MySQL, así que el ensayo corre contra el ESPEJO (`LegacyFixture`).
 */

/**
 * La ESCENA del ensayo: el legacy (espejo), la tienda del v2 con su plan de
 * cuentas y su catálogo, y la persona que firma.
 *
 * @return array{store_id: int, user_id: int}
 */
function escena_del_ensayo_con_espejo(): array
{
    LegacyFixture::preparar();
    LegacyFixture::sembrar();

    $tienda = Store::create(['name' => 'Sucursal del Ensayo']);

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

    // El CATALOGO del negocio: los clientes y los proveedores con el
    // identificativo del legacy (que es lo que el resolutor busca), y la
    // cuenta bancaria (que el legacy trae por su NOMBRE).
    $catalogo = [
        [Customer::class, CustomerStore::class, 'customer_id', ['1' => 'JUAN DE LA VEGA', '2' => 'JOSE TORRES', '3' => 'ROBER CARLOS']],
        [Supplier::class, SupplierStore::class, 'supplier_id', ['1' => 'No Supplier', '2' => 'BAKUS']],
    ];

    foreach ($catalogo as [$modelo, $puente, $columna, $entidades]) {
        foreach ($entidades as $identificador => $nombre) {
            $entidad = $modelo::create(['name' => $nombre, 'tax_id' => $identificador]);

            $puente::create([
                $columna => $entidad->id, 'store_id' => $tienda->id,
                'balance' => '0.0000', 'due' => '0.0000', 'status' => 'active', 'sort_order' => 0,
            ]);
        }
    }

    $cuenta = BankAccount::create(['name' => 'Default Account']);

    BankAccountStore::create(['bank_account_id' => $cuenta->id, 'store_id' => $tienda->id]);

    // QUIEN FIRMA: `certified_by` es una clave foranea a `users`.
    $firma = User::create([
        'name' => 'Rosa Medina',
        'email' => 'rosa.medina@ejemplo.test',
        'password' => 'contrasena-de-prueba',
    ]);

    return ['store_id' => (int) $tienda->id, 'user_id' => (int) $firma->id];
}

/**
 * Los INTERRUPTORES del dia, como los exige el corte.
 */
function interruptores_del_ensayo(): void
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
function valores_certificados_del_ensayo(): string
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
 * EL ENSAYO CONTRA EL ESPEJO PRODUCE LA EVIDENCIA QUE LA GUIA DICE QUE SE
 * ARCHIVA: la salida del comando con su veredicto, y el checklist en JSON con
 * las cifras y con quién las firmó.
 */
test('test_el_ensayo_contra_el_espejo_produce_la_evidencia_que_la_guia_dice_que_se_archiva', function () {
    interruptores_del_ensayo();

    $escena = escena_del_ensayo_con_espejo();
    $valores = valores_certificados_del_ensayo();

    $opciones = [
        '--store' => $escena['store_id'],
        '--legacy' => true,
        '--legacy-store' => 1,
        '--as-of' => '2026-12-01',
        '--stock-values' => $valores,
        '--by' => $escena['user_id'],
        '--confirm' => true,
    ];

    // 1. LA SALIDA DEL ENSAYO: el veredicto, y el codigo de salida que ES el
    //    veredicto.
    $codigo = Artisan::call('ops:cutover-dry-run', $opciones);
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        ->and($salida)->toContain('VEREDICTO: el corte puede hacerse')
        ->and($salida)->toContain('EXTRACCION del legacy')
        // Y LA BASE DE DATOS DEL ENSAYO: la que dice contra que base se
        // escribio, para que nadie confunda un ensayo con el dia de verdad.
        ->and($salida)->toContain('Base de datos:');

    // 2. LA EVIDENCIA DEL CHECKLIST: UN JSON y nada mas (una evidencia con
    //    texto mezclado no se puede archivar ni comparar).
    $codigoDelChecklist = Artisan::call('ops:opening-balances-checklist', ['--json' => true]);

    expect($codigoDelChecklist)->toBe(0);

    $evidencia = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

    expect($evidencia)->toBeArray()
        ->and($evidencia['certified'])->toBeTrue()
        // Y las cifras: las cuatro familias del legacy, todas certificadas.
        ->and($evidencia['summary']['balances'])->toBe(11)
        ->and($evidencia['summary']['certified'])->toBe(11)
        ->and($evidencia['summary']['pending'])->toBe(0)
        ->and($evidencia['summary']['missing'])->toBe(0)
        // Y QUIEN FIRMO Y CUANDO: eso es lo que se firma.
        ->and($evidencia['stores'][0]['families'][0]['balances'][0]['certified_by'])->toBe('Rosa Medina')
        ->and($evidencia['stores'][0]['families'][0]['balances'][0]['certified_at'])->not->toBeNull()
        // Y la FECHA DE NEGOCIO del corte, que es la que viajan las cifras.
        ->and($evidencia['stores'][0]['families'][0]['balances'][0]['as_of'])->toBe('2026-12-01');

    // 3. Y LA GUIA ENSEÑA LA FORMA DE LA EVIDENCIA, y la forma es ESTA: las
    //    claves que la guia enseña son las que el comando produce. Una guia
    //    que enseña una forma que el comando no tiene es una guia que miente
    //    sobre lo que se archiva.
    $guia = (string) file_get_contents(base_path('docs/guia-del-ensayo.md'));

    expect($guia)->toContain('ops:opening-balances-checklist')
        ->and($guia)->toContain('--json');

    foreach (['generated_at', 'summary', 'stores', 'certified', 'demo_excluded', 'balances', 'pending', 'missing'] as $clave) {
        $laProduce = array_key_exists($clave, $evidencia) || array_key_exists($clave, $evidencia['summary']);

        expect($laProduce)->toBeTrue("El comando no produce la clave '{$clave}'.")
            ->and(str_contains($guia, '"'.$clave.'"'))->toBeTrue(
                "La guia no enseña la clave '{$clave}' de la evidencia."
            );
    }

    // 4. Y LO QUE NO SE ARCHIVA: los ficheros de la extraccion NO quedan (son
    //    la entrada del ensayo, no un archivo).
    expect(glob(storage_path('app/private/ensayo-del-corte/*')))->toBeEmpty();

    // 5. Y EL ENSAYO SE PUEDE REPETIR: el segundo dice lo mismo y no duplica
    //    nada. Un ensayo que no se puede repetir no se puede corregir.
    $segundo = Artisan::call('ops:cutover-dry-run', $opciones);
    $salidaDelSegundo = Artisan::output();

    expect($segundo)->toBe(0)
        ->and($salidaDelSegundo)->toContain('VEREDICTO: el corte puede hacerse')
        ->and(DB::table('opening_balances')->where('store_id', $escena['store_id'])->count())->toBe(11)
        ->and(DB::table('inventory_lots')->where('store_id', $escena['store_id'])
            ->where('origin', 'opening')->count())->toBe(5);

    @unlink($valores);
});
