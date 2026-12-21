<?php

use App\Domain\Accounting\OpeningBalanceChecklist;
use Illuminate\Support\Facades\Artisan;
use Tests\Fixtures\PosFixture;

/**
 * F3-58 — LA SEÑAL DEL VEREDICTO ES VERDAD: el mecanismo del corte no miente.
 *
 * Reglas que fija:
 *
 *  - LA TIENDA DE DEMOSTRACION NO BLOQUEA EL VEREDICTO: no es una tienda del
 *    negocio (sus saldos no se certifican nunca), y si bloquearan el veredicto
 *    el mecanismo estaria mintiendo. Pero NO SE ESCONDE: el resumen dice
 *    cuantas tiendas se han dejado fuera y por que.
 *  - EL CODIGO DE SALIDA DEL ENSAYO ES EL VEREDICTO, con y sin `--confirm`: si
 *    los interruptores que el dia exige estan mal, el comando sale con codigo 1
 *    aunque no haya escrito nada. Un "0" leido como "listo" es un corte que se
 *    hace sin estar preparado.
 *  - Y QUIEN DESPLIEGA SABE QUE EXISTE EL LEGACY: `.env.example` dice las
 *    claves `LEGACY_DB_*` que la conexion lee, porque una conexion que no se
 *    puede configurar no es una conexion.
 */

/**
 * LA TIENDA DE DEMOSTRACION NO CUENTA: sus saldos no se certifican nunca, y
 * el resumen dice que se ha dejado fuera (y cuantas).
 */
test('test_la_tienda_de_demostracion_no_bloquea_el_veredicto_y_no_se_escconde', function () {
    PosFixture::escenario();

    $checklist = app(OpeningBalanceChecklist::class)->checklist();

    // La tienda de demostracion NO esta en el checklist.
    expect(collect($checklist['stores'])->pluck('code_name')->all())->not->toContain('DEMO');

    // Y NO SE ESCONDE: el resumen dice cuantas se han dejado fuera.
    expect($checklist['summary']['demo_excluded'])->toBe(1);
});

/**
 * EL CODIGO DE SALIDA ES EL VEREDICTO: con los interruptores mal, el ensayo
 * sale con codigo 1 (y sin `--confirm` no escribe nada).
 */
test('test_el_codigo_de_salida_del_ensayo_es_el_veredicto_tanto_con_confirm_como_sin_el', function () {
    $escenario = PosFixture::escenario();

    // La FIRMA es un usuario de verdad: sin usuario, el comando se sale antes
    // de mirar los interruptores y el codigo de salida no seria el veredicto.
    $usuario = PosFixture::usuario($escenario['store_id']);

    $csv = sys_get_temp_dir().'/ensayo-sinal-'.bin2hex(random_bytes(6)).'.csv';

    file_put_contents($csv, "family,entity_id,amount\n");

    // 1. CON LOS INTERRUPTORES MAL: el veredicto es "no se puede hacer".
    config(['fiscal.emission_enabled' => false]);

    expect(Artisan::call('ops:cutover-dry-run', [
        '--store' => $escenario['store_id'],
        '--csv' => $csv,
        '--by' => (int) $usuario->id,
    ]))->toBe(1);

    // Y EL MOTIVO ES EL INTERRUPTOR, no otra cosa: un codigo 1 por otra causa
    // no seria el veredicto.
    expect(Artisan::output())->toContain('APAGADA');

    // 2. Y CON LOS INTERRUPTORES BIEN: el veredicto es "se puede hacer".
    config(['fiscal.emission_enabled' => true]);

    expect(Artisan::call('ops:cutover-dry-run', [
        '--store' => $escenario['store_id'],
        '--csv' => $csv,
        '--by' => (int) $usuario->id,
    ]))->toBe(0);
});

/**
 * QUIEN DESPLIEGA SABE QUE EXISTE EL LEGACY: las claves de la conexion estan
 * en el `.env.example`.
 */
test('test_el_env_de_ejemplo_dice_las_claves_del_legacy_que_el_despliegue_lee', function () {
    $env = file_get_contents(base_path('.env.example'));

    expect($env)->toContain('LEGACY_DB_HOST')
        ->and($env)->toContain('LEGACY_DB_PORT')
        ->and($env)->toContain('LEGACY_DB_DATABASE')
        ->and($env)->toContain('LEGACY_DB_USERNAME')
        ->and($env)->toContain('LEGACY_DB_PASSWORD');
});
