<?php

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Accounting\DefaultChartOfAccounts;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;

/**
 * F3-71-b1 — EL PLAN DE CUENTAS POR DEFECTO ES DEL DOMINIO.
 *
 * REGLA que fija: *el plan por defecto (el catalogo de cuentas y el plan que
 * cumple una tienda) es DATO del dominio, y no de un sembrador*.
 *
 * Y POR QUE: la tienda NUEVA que se da de alta desde la aplicacion tiene que
 * recibir el MISMO plan que la tienda de demostracion. Si el dato viviera en
 * la sembradora, el dominio dependeria de `database/seeders/` (la dependencia
 * al reves), y con dos copias dos tiendas tendrian dos planes y el cobro de
 * una fallaria donde el de la otra funciona.
 *
 * Y LO QUE EL PLAN DICE: los NUEVE roles que el sistema necesita, con su
 * codigo. Los cuatro del COBRO (la caja, la cartera, los ingresos y el
 * impuesto por pagar), el PASIVO (lo que la tienda debe), el CAPITAL (la
 * contrapartida del saldo de partida), el INVENTARIO (donde se asienta el
 * stock), el pasivo de las TARJETAS DE REGALO y la MERCADERIA EN TRANSITO.
 */

/**
 * Una tienda que NO es la de demostracion.
 */
function tienda_del_negocio(): int
{
    return (int) Store::create(['name' => 'Sucursal Norte'])->id;
}

/**
 * Una tienda que no es la de demostracion recibe el MISMO plan por defecto
 * que la de demostracion: una verdad, dos tiendas.
 */
test('test_una_tienda_que_no_es_la_de_demostracion_recibe_el_mismo_plan_por_defecto', function () {
    PosFixture::escenario();

    $tienda = tienda_del_negocio();

    (new DefaultChartOfAccounts(DB::connection()))->assignTo($tienda);

    $plan = new ChartOfAccounts(DB::connection());

    expect($plan->plan($tienda))->toBe([
        'cash' => '1100000',
        'receivable' => '1200000',
        'revenue' => '4010000',
        'tax_payable' => '2110000',
        'liability' => '2100000',
        'equity' => '3100000',
        'inventory' => '1300000',
        'gift_card_liability' => '2120000',
        'inventory_in_transit' => '1310000',
    ])->and($plan->missingRoles($tienda))->toBe([]);

    // Y EL CATALOGO es el del negocio: las cuentas son las MISMAS filas que
    // usa la tienda de demostracion (el codigo es su clave natural), y no
    // una copia por tienda.
    $codigos = DB::table('store_accounts')
        ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
        ->where('store_accounts.store_id', $tienda)
        ->orderBy('store_accounts.id')
        ->pluck('accounts.code')
        ->all();

    expect($codigos)->toContain('1100000')
        ->and(DB::table('accounts')->where('code', '1100000')->count())->toBe(1);
});

/**
 * Dar el plan dos veces NO DUPLICA ni una cuenta ni un vinculo: el rol es UNO
 * por tienda.
 */
test('test_dar_el_plan_por_defecto_dos_veces_no_duplica_cuentas_ni_vinculos', function () {
    PosFixture::escenario();

    $tienda = tienda_del_negocio();

    $catalogo = new DefaultChartOfAccounts(DB::connection());

    $catalogo->assignTo($tienda);

    $cuentas = DB::table('accounts')->count();

    $vinculos = DB::table('store_accounts')->where('store_id', $tienda)->count();

    $catalogo->assignTo($tienda);

    expect(DB::table('accounts')->count())->toBe($cuentas)
        ->and(DB::table('store_accounts')->where('store_id', $tienda)->count())->toBe($vinculos)
        ->and($vinculos)->toBe(9);
});
