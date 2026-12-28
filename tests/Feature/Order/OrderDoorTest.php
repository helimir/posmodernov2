<?php

use App\Domain\Auth\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-67-d — LA PUERTA del pedido: se recibe, se confirma, se cancela y se
 * cobra.
 *
 * REGLA que fija: *cada escritura del pedido es un ACTO, y cada acto tiene su
 * permiso* (ADR-0007).
 *
 * Y LAS CUATRO REGLAS DE ESTE TEST:
 *
 *  - RECIBIR un pedido exige `order.create`, CONFIRMARLO exige `order.confirm` y
 *    CANCELARLO exige `order.cancel`: quien recibe el pedido no es quien lo
 *    confirma, ni quien lo cancela.
 *  - FACTURAR un pedido NO es un permiso del pedido: es COBRAR, y por eso
 *    exige `sales.create` (la caja). Un pedido convertido ES una venta.
 *  - LA CONVERSION USA EL CAMINO DE COBRO DE VERDAD: la venta sale del
 *    `CheckoutService`, con el PRECIO PEDIDO (no el de catalogo) y con las
 *    lineas del pedido (no las que manda el navegador).
 *  - LO QUE SE ESCRIBE QUEDA ANOTADO: en la fila (quien lo hizo) y en la
 *    auditoria de negocio.
 */

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 */
function pedido_de_prueba_usuario(array $escenario, array $permisos, bool $conCaja = false): User
{
    PermissionFixture::catalogo();

    // El slug del rol es UNICO: dos personas con los mismos permisos son dos
    // roles distintos, y el slug es su clave natural.
    static $contador = 0;

    $rol = PermissionFixture::rol('pedido-de-prueba-'.(++$contador), $permisos);

    return $conCaja
        ? PermissionFixture::usuarioConCaja($rol, $escenario['store_id'])
        : PermissionFixture::usuario($rol, $escenario['store_id']);
}

/**
 * LAS LINEAS de un pedido: un producto del catalogo, a su precio.
 *
 * @param  array<string, int>  $escenario
 * @return array<string, mixed>
 */
function pedido_de_prueba_lineas(array $escenario, string $precio = '25.0000'): array
{
    return [
        'lines' => [
            [
                'product_id' => $escenario['product_id'],
                'quantity' => '2',
                'unit_price' => $precio,
                'discount' => '0.0000',
            ],
        ],
    ];
}

/**
 * RECIBIR UN PEDIDO EXIGE SU PERMISO, Y EL PEDIDO QUEDA CON SU NUMERO.
 *
 * REGLA que fija: *recibir un pedido NO es vender*. Lo que se escribe es el
 * pedido y sus lineas: no hay venta, ni documento fiscal, ni asiento.
 */
test('test_recibir_un_pedido_exige_su_permiso_y_el_pedido_queda_con_su_numero', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');

    // 1. SIN PERMISO NO SE RECIBE.
    $sinPermiso = pedido_de_prueba_usuario($escenario, [Permission::OrderRead->value]);

    $this->actingAs($sinPermiso)->postJson('/pedidos', array_merge(
        ['customer_id' => $clienteId],
        pedido_de_prueba_lineas($escenario),
    ))->assertForbidden();

    expect(DB::table('orders')->count())->toBe(0);

    // 2. CON PERMISO, SI: el pedido se registra con el numero de SU serie.
    $conPermiso = pedido_de_prueba_usuario($escenario, [Permission::OrderCreate->value]);

    $respuesta = $this->actingAs($conPermiso)->postJson('/pedidos', array_merge(
        ['customer_id' => $clienteId],
        pedido_de_prueba_lineas($escenario),
    ));

    $respuesta->assertCreated()
        ->assertJsonPath('status', 'placed')
        ->assertJsonPath('items', 1);

    expect((string) $respuesta->json('reference_no'))->toStartWith('PED-');

    // 3. Y LA TRAZA: quien lo recibio, y la auditoria de lo que paso.
    $pedido = DB::table('orders')->first();

    expect((int) $pedido->created_by)->toBe((int) $conPermiso->id)
        ->and(DB::table('audit_logs')
            ->where('action', 'order.created')
            ->where('entity_id', (int) $pedido->id)
            ->count())->toBe(1);

    // 4. Y NO ES UNA VENTA: ni venta, ni documento fiscal, ni asiento.
    expect(DB::table('sales')->count())->toBe(0)
        ->and(DB::table('fiscal_documents')->count())->toBe(0)
        ->and(DB::table('ledger_entries')->count())->toBe(0);
});

/**
 * CONFIRMAR Y CANCELAR EXIGEN SU PERMISO, Y SON ACTOS DISTINTOS.
 *
 * REGLA que fija: *quien recibe el pedido NO lo confirma ni lo cancela*. Y la
 * cancelacion necesita MOTIVO: un compromiso cerrado sin motivo es un
 * compromiso que nadie sabe por que se cerro.
 */
test('test_confirmar_y_cancelar_exigen_su_permiso_y_son_actos_distintos', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');

    $receptor = pedido_de_prueba_usuario($escenario, [Permission::OrderCreate->value]);

    $pedido = $this->actingAs($receptor)->postJson('/pedidos', array_merge(
        ['customer_id' => $clienteId],
        pedido_de_prueba_lineas($escenario),
    ));

    $orderId = (int) $pedido->json('id');

    // 1. EL RECEPTOR NO CONFIRMA: su permiso es otro.
    $this->actingAs($receptor)->postJson('/pedidos/'.$orderId.'/confirmacion')->assertForbidden();

    expect(DB::table('orders')->where('id', $orderId)->value('status'))->toBe('placed');

    // 2. QUIEN CONFIRMA, CONFIRMA: y el pedido queda confirmado, con quien lo
    //    confirmo.
    $supervisor = pedido_de_prueba_usuario($escenario, [Permission::OrderConfirm->value]);

    $this->actingAs($supervisor)->postJson('/pedidos/'.$orderId.'/confirmacion')
        ->assertOk()
        ->assertJsonPath('status', 'confirmed');

    $fila = DB::table('orders')->where('id', $orderId)->first();

    expect($fila->status)->toBe('confirmed')
        ->and((int) $fila->confirmed_by)->toBe((int) $supervisor->id);

    // 3. Y CANCELAR ES OTRO ACTO: con su permiso, y con su motivo.
    $otro = pedido_de_prueba_usuario($escenario, [Permission::OrderCancel->value]);

    $this->actingAs($otro)->postJson('/pedidos/'.$orderId.'/cancelacion')->assertStatus(422);

    $this->actingAs($otro)->postJson('/pedidos/'.$orderId.'/cancelacion', [
        'reason' => 'El cliente ya no lo quiere',
    ])->assertOk()->assertJsonPath('status', 'cancelled');

    // 4. Y NO SE BORRA: la fila sigue ahi, con su motivo y con quien lo
    //    cancelo.
    $cancelado = DB::table('orders')->where('id', $orderId)->first();

    expect($cancelado->cancel_reason)->toBe('El cliente ya no lo quiere')
        ->and((int) $cancelado->cancelled_by)->toBe((int) $otro->id);
});

/**
 * LA CAJA COBRA UN PEDIDO CONFIRMADO, CON SU PRECIO PEDIDO.
 *
 * REGLA que fija: *la conversion a factura FUNCIONA*. Un pedido confirmado se
 * convierte en una VENTA por el camino de cobro de verdad (`CheckoutService`),
 * con las lineas y el precio del pedido, y el pedido queda COBRADO con su
 * venta.
 */
test('test_la_caja_cobra_un_pedido_confirmado_con_su_precio_pedido', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');

    $cajero = pedido_de_prueba_usuario(
        $escenario,
        [Permission::OrderCreate->value, Permission::OrderConfirm->value, Permission::SalesCreate->value],
        true
    );

    $pedido = $this->actingAs($cajero)->postJson('/pedidos', array_merge(
        ['customer_id' => $clienteId],
        pedido_de_prueba_lineas($escenario),
    ));

    $orderId = (int) $pedido->json('id');

    $this->actingAs($cajero)->postJson('/pedidos/'.$orderId.'/confirmacion')->assertOk();

    // Y LA VENTA sale del pedido: las lineas y el precio son los del PEDIDO, y
    // el navegador no manda ninguno de los dos.
    $cobro = $this->actingAs($cajero)->postJson('/caja/cobrar', [
        'order_id' => $orderId,
        'payments' => [
            [
                'payment_method_id' => $escenario['payment_method_id'],
                'amount' => '58.0000',
            ],
        ],
    ]);

    $cobro->assertCreated()
        ->assertJsonPath('grand_total', '58.0000')
        ->assertJsonPath('order.id', $orderId);

    $saleId = (int) $cobro->json('sale_id');

    $item = DB::table('sale_items')->where('sale_id', $saleId)->first();

    expect((string) $item->unit_price)->toBe('25.0000')
        ->and((string) $item->line_total)->toBe('58.0000');

    // Y EL PEDIDO QUEDA COBRADO, con su venta y con quien lo cobro.
    $fila = DB::table('orders')->where('id', $orderId)->first();

    expect($fila->status)->toBe('converted')
        ->and((int) $fila->sale_id)->toBe($saleId)
        ->and((int) $fila->converted_by)->toBe((int) $cajero->id);
});

/**
 * UN PEDIDO SIN CONFIRMAR NO SE COBRA.
 *
 * REGLA que fija: *solo el CONFIRMADO se cobra*. Un pedido recibido es una
 * intencion, y una intencion no se cobra.
 */
test('test_un_pedido_sin_confirmar_no_se_cobra', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');

    $cajero = pedido_de_prueba_usuario(
        $escenario,
        [Permission::OrderCreate->value, Permission::SalesCreate->value],
        true
    );

    $pedido = $this->actingAs($cajero)->postJson('/pedidos', array_merge(
        ['customer_id' => $clienteId],
        pedido_de_prueba_lineas($escenario),
    ));

    $orderId = (int) $pedido->json('id');

    $cobro = $this->actingAs($cajero)->postJson('/caja/cobrar', [
        'order_id' => $orderId,
        'payments' => [
            [
                'payment_method_id' => $escenario['payment_method_id'],
                'amount' => '58.0000',
            ],
        ],
    ]);

    $cobro->assertStatus(422);

    // Y NO HAY VENTA: una intencion no se cobra.
    expect(DB::table('sales')->count())->toBe(0)
        ->and(DB::table('orders')->where('id', $orderId)->value('status'))->toBe('placed');
});
