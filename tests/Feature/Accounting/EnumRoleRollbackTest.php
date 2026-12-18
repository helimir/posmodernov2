<?php

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Accounting\LedgerWriter;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;

/**
 * F3-54 — LA VUELTA ATRAS DE UN ROL DE ENUM: se niega si el rol tiene
 * asientos, y retira el rol de las tiendas cuando no los tiene.
 *
 * Reglas que fija:
 *
 *  - UN VALOR DE UN ENUM DE POSTGRESQL NO SE PUEDE QUITAR, y una migracion que
 *    solo anade un valor no tiene nada mas que deshacer: su `down()` no hacia
 *    NADA, y un rollback "exitoso" no cambiaba nada.
 *  - LO QUE SI SE PUEDE DESHACER ES EL ROL: y por eso la vuelta atras SE NIEGA
 *    si el rol ya tiene asientos (retirarlo dejaria movimientos huerfanos) y
 *    RETIRA el rol de las tiendas cuando no los tiene.
 *  - Y EL VALOR DEL ENUM SE QUEDA, y se dice por que.
 */

/**
 * Un ASIENTO en la cuenta de transito de la tienda: el rol tiene movimientos.
 */
function enum_traslado(int $storeId): void
{
    $roles = (new ChartOfAccounts(DB::connection()))->roles($storeId);

    (new LedgerWriter(DB::connection()))->write(
        entryType: 'inventory_transfer',
        storeId: $storeId,
        occurredAt: new DateTimeImmutable('now'),
        businessDate: new DateTimeImmutable('2026-12-01'),
        lines: [
            ['account' => $roles['inventory_in_transit'], 'debit' => '10.0000', 'credit' => '0'],
            ['account' => $roles['inventory'], 'debit' => '0', 'credit' => '10.0000'],
        ],
        referenceType: 'transfer',
        referenceId: 1,
        actorId: null,
        description: 'Traslado de prueba',
    );
}

/**
 * CON ASIENTOS: la vuelta atras SE NIEGA, y el rol sigue asignado. Un rollback
 * que deja la base a medias es peor que no tener rollback.
 */
test('test_el_down_del_rol_se_niega_si_el_rol_tiene_asientos', function () {
    $escenario = PosFixture::escenario();
    $storeId = (int) $escenario['store_id'];

    enum_traslado($storeId);

    $migracion = require database_path('migrations/2026_12_11_000001_add_inventory_in_transit_role_to_account_role_enum.php');

    expect(fn () => $migracion->down())->toThrow(RuntimeException::class);

    // Y EL ROL SIGUE ASIGNADO: no se retiro nada.
    expect(DB::table('store_accounts')->where('role', 'inventory_in_transit')->count())->toBe(1);
});

/**
 * SIN ASIENTOS: la vuelta atras RETIRA el rol de las tiendas. El valor del
 * enum se queda (PostgreSQL no lo puede quitar), pero ninguna tienda lo cumple
 * ya, que es lo que significa "esto no existe".
 */
test('test_el_down_del_rol_retira_el_rol_de_las_tiendas_cuando_no_tiene_asientos', function () {
    PosFixture::escenario();

    expect(DB::table('store_accounts')->where('role', 'inventory_in_transit')->count())->toBe(1);

    $migracion = require database_path('migrations/2026_12_11_000001_add_inventory_in_transit_role_to_account_role_enum.php');

    $migracion->down();

    expect(DB::table('store_accounts')->where('role', 'inventory_in_transit')->count())->toBe(0);
});
