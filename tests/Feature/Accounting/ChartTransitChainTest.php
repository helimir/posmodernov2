<?php

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Accounting\Enums\AccountRole;
use App\Domain\Accounting\Enums\AccountType;
use App\Models\Account;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PosFixture;

/**
 * F3-52 — LA CADENA DE TRANSITO EN LA CONFIGURACION: el plan de cuentas AVISA
 * cuando dos tiendas no usan la MISMA cuenta de transito.
 *
 * Reglas que fija:
 *
 *  - EL "EN CAMINO" DE LA CADENA SOLO NETEA A CERO si todas las tiendas usan la
 *    MISMA cuenta de transito. Con dos cuentas distintas, cada libro local esta
 *    bien, pero el en camino queda PARTIDO entre dos cuentas y ninguna cierra.
 *  - ES CONFIGURACION, NO UN DEFECTO: el hecho no se bloquea, se AVISA. El
 *    aviso vive donde se configura (el plan de cuentas), no solo en el informe
 *    del transito (F3-48), que lo explica cuando ya ha pasado.
 *  - Y LA REGLA VIVE EN EL DOMINIO: la pantalla no deduce si la cadena esta
 *    partida, lo dice `ChartOfAccounts::transitChain()`.
 */

/**
 * Una TIENDA con SU cuenta de transito (la que se le pase).
 */
function transito_tienda(string $nombre, string $codigo): int
{
    $tienda = Store::create(['name' => $nombre]);

    $chart = new ChartOfAccounts(DB::connection());

    $cuenta = $chart->create($codigo, 'Mercaderia en transito de '.$nombre, AccountType::Asset);

    $chart->assign((int) $tienda->id, $cuenta, AccountRole::InventoryInTransit);

    return (int) $tienda->id;
}

/**
 * DOS TIENDAS CON CUENTAS DE TRANSITO DISTINTAS: la cadena esta PARTIDA, y el
 * plan de cuentas lo dice con las dos cuentas.
 */
test('test_el_plan_de_cuentas_avisa_cuando_dos_tiendas_usan_cuentas_de_transito_distintas', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuario($escenario['store_id']);

    // LA OTRA TIENDA, con OTRA cuenta de transito.
    transito_tienda('Tienda de la otra cuenta', '1320000');

    $this->actingAs($usuario)
        ->get('/contabilidad/cuentas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('accounting/accounts')
            ->where('transit_chain.split', true)
            // Y DICE LAS DOS: la de la tienda de demostracion y la de la otra.
            ->where('transit_chain.accounts', fn ($cuentas): bool => collect($cuentas)->pluck('code')->sort()->values()->all() === ['1310000', '1320000'])
            ->etc());
});

/**
 * DOS TIENDAS CON LA MISMA CUENTA DE TRANSITO: la cadena netea, y el plan NO
 * avisa. Un aviso que aparece cuando no hay nada que avisar es un aviso que
 * nadie lee.
 */
test('test_el_plan_de_cuentas_no_avisa_cuando_la_cadena_usa_la_misma_cuenta_de_transito', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuario($escenario['store_id']);

    $otra = Store::create(['name' => 'Tienda de la misma cuenta']);

    $cuenta = Account::query()->where('code', '1310000')->firstOrFail();

    (new ChartOfAccounts(DB::connection()))->assign((int) $otra->id, (int) $cuenta->id, AccountRole::InventoryInTransit);

    $this->actingAs($usuario)
        ->get('/contabilidad/cuentas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('accounting/accounts')
            ->where('transit_chain.split', false)
            ->etc());
});
