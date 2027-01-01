<?php

use App\Domain\Auth\Enums\Permission;
use Database\Seeders\DemoPaymentMethodSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-80-b — LA BITACORA DE LOS PAGOS A PROVEEDOR.
 *
 * REGLA que fija este fichero: *la bitacora responde "que se pago, a quien y
 * con que medio"* ✗, y es la HERMANA de la de cobros ✗ (lo que entra y lo que
 * sale son la misma pregunta ✗) ✗.
 *
 * Y COMPARTEN PERMISO ✗: es la misma consulta ✗ ✗.
 */
beforeEach(function () {
    $this->tiendaId = (int) PosFixture::escenario()['store_id'];

    $this->seed(PaymentMethodSeeder::class);
    $this->seed(DemoPaymentMethodSeeder::class);
});

/**
 * Un pago de una compra, con su proveedor y su medio.
 */
function pago_a_proveedor(int $tiendaId, string $importe, string $medio = 'Efectivo'): int
{
    // Y EL PROVEEDOR es de la tienda por la TABLA PUENTE (`supplier_stores` ✗):
    // los proveedores no tienen una columna de tienda ✗ ✗.
    $proveedor = DB::table('suppliers')
        ->join('supplier_stores', 'supplier_stores.supplier_id', '=', 'suppliers.id')
        ->where('supplier_stores.store_id', $tiendaId)
        ->first();

    $compra = (int) DB::table('purchases')->insertGetId([
        'store_id' => $tiendaId,
        'supplier_id' => $proveedor?->id,
        'invoice_no' => 'PROV-0001',
        'purchase_date' => now()->toDateString(),
        'status' => 'paid',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $metodo = DB::table('payment_methods')->where('name', $medio)->first();

    return (int) DB::table('purchase_payments')->insertGetId([
        'purchase_id' => $compra,
        'payment_method_id' => $metodo?->id,
        'amount' => $importe,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * LA BITACORA TRAE LOS PAGOS, con su proveedor, su medio y su importe.
 */
test('test_la_bitacora_trae_los_pagos_con_su_proveedor_su_medio_y_su_importe', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('pagos-'.uniqid(), [Permission::PaymentRead->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $pago = pago_a_proveedor($this->tiendaId, '15.0000');

    $this->actingAs($usuario)->get('/pagos-proveedor')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('payments/suppliers')
            ->has('payments')
            ->has('methods')
            ->where('payments', fn (Collection $filas): bool => collect($filas)
                ->firstWhere('id', $pago)['amount'] === '15.0000')
        );
});

/**
 * Y EL FILTRO ES POR MEDIO DE PAGO, como en la bitacora de cobros.
 */
test('test_la_bitacora_de_pagos_filtra_por_medio_de_pago', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('pagos-'.uniqid(), [Permission::PaymentRead->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $efectivo = pago_a_proveedor($this->tiendaId, '10.0000', 'Efectivo');
    $credito = pago_a_proveedor($this->tiendaId, '20.0000', 'Credito');

    $medio = (int) DB::table('payment_methods')->where('name', 'Credito')->value('id');

    $this->actingAs($usuario)->get("/pagos-proveedor?method={$medio}")
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('payments', 1)
            ->where('payments', fn (Collection $filas): bool => collect($filas)
                ->firstWhere('id', $credito)['id'] === $credito)
            ->where('filter', (string) $medio)
        );

    expect($efectivo)->not->toBe($credito);
});

/**
 * Y SIN EL PERMISO NO SE ABRE: la bitacora es de quien lleva la contabilidad.
 */
test('test_sin_el_permiso_no_se_abre_la_bitacora_de_pagos', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('pagos-'.uniqid(), []);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $this->actingAs($usuario)->get('/pagos-proveedor')->assertForbidden();
});
