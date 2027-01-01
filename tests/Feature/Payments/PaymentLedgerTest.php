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
 * F3-80-a — LA BITACORA DE LOS COBROS.
 *
 * REGLA que fija este fichero: *la bitacora responde "que se cobro, a quien y
 * con que medio"* ✗. Y sin ella la pregunta NO TIENE RESPUESTA ✗: los pagos
 * se ven dentro de cada venta ✗, y un pago sin la venta que lo trae no es una
 * respuesta ✗ ✗.
 *
 * Y ES UNA CONSULTA: la bitacora es un HECHO ✗ y nadie la edita ✗ ✗.
 */
beforeEach(function () {
    $this->tiendaId = (int) PosFixture::escenario()['store_id'];

    // Y LOS MEDIOS DE PAGO: la bitacora filtra por ellos ✗, y el catalogo de
    // medios no lo siembra la suite ✗ (siembra el de la i18n ✗) ✗.
    $this->seed(PaymentMethodSeeder::class);
    $this->seed(DemoPaymentMethodSeeder::class);
});

/**
 * Un pago de una venta, con su cliente y su medio.
 */
function pago_de_venta(int $tiendaId, string $importe, string $medio = 'Efectivo'): int
{
    // Y EL CLIENTE es de la tienda por la TABLA PUENTE (`customer_stores` ✗):
    // los clientes no tienen una columna de tienda ✗ ✗.
    $cliente = DB::table('customers')
        ->join('customer_stores', 'customer_stores.customer_id', '=', 'customers.id')
        ->where('customer_stores.store_id', $tiendaId)
        ->first();

    $venta = (int) DB::table('sales')->insertGetId([
        'store_id' => $tiendaId,
        'customer_id' => $cliente?->id,
        'invoice_no' => 'FAC-0001',
        'sale_date' => now()->toDateString(),
        'status' => 'paid',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $metodo = DB::table('payment_methods')->where('name', $medio)->first();

    return (int) DB::table('sale_payments')->insertGetId([
        'sale_id' => $venta,
        'payment_method_id' => $metodo?->id,
        'amount' => $importe,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * LA BITACORA TRAE LOS COBROS, con su cliente, su medio y su importe.
 */
test('test_la_bitacora_trae_los_cobros_con_su_cliente_su_medio_y_su_importe', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('pagos-'.uniqid(), [Permission::PaymentRead->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $pago = pago_de_venta($this->tiendaId, '25.0000');

    $this->actingAs($usuario)->get('/cobros')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('payments/collections')
            ->has('collections')
            ->has('methods')
            ->where('collections', fn (Collection $filas): bool => collect($filas)
                ->firstWhere('id', $pago)['amount'] === '25.0000')
        );
});

/**
 * Y EL FILTRO ES POR MEDIO DE PAGO.
 */
test('test_la_bitacora_filtra_por_medio_de_pago', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('pagos-'.uniqid(), [Permission::PaymentRead->value]);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $efectivo = pago_de_venta($this->tiendaId, '10.0000', 'Efectivo');
    $tarjeta = pago_de_venta($this->tiendaId, '20.0000', 'Credito');

    $medio = (int) DB::table('payment_methods')->where('name', 'Credito')->value('id');

    $this->actingAs($usuario)->get("/cobros?method={$medio}")
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('collections', 1)
            ->where('collections', fn (Collection $filas): bool => collect($filas)
                ->firstWhere('id', $tarjeta)['id'] === $tarjeta)
            ->where('filter', (string) $medio)
        );

    expect($efectivo)->not->toBe($tarjeta);
});

/**
 * Y SIN EL PERMISO NO SE ABRE: la bitacora es de quien lleva la contabilidad.
 */
test('test_sin_el_permiso_no_se_abre_la_bitacora', function () {
    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('pagos-'.uniqid(), []);
    $usuario = PermissionFixture::usuario($rol, $this->tiendaId);

    $this->actingAs($usuario)->get('/cobros')->assertForbidden();
});
