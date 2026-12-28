<?php

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\NumberSeries;
use App\Domain\Order\OrderInput;
use App\Domain\Order\OrderLineInput;
use App\Domain\Order\OrderService;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-67-c — la MAQUINA DE ESTADOS del pedido: confirmar, cancelar y facturar.
 *
 * REGLA que fija: *el pedido tiene su PROPIA maquina de estados* (ADR-0007), y
 * el estado DICE lo que se puede hacer.
 *
 * Y LAS CUATRO REGLAS DE ESTE TEST:
 *
 *  - CONFIRMAR ES UN ACTO, Y EL QUE LO HACE QUEDA ANOTADO: solo el pedido
 *    RECIBIDO se confirma, y confirmar dos veces no es confirmar.
 *  - CANCELAR ES UN ACTO, Y NECESITA MOTIVO: un compromiso cerrado sin motivo
 *    es un compromiso que nadie sabe por que se cerro.
 *  - NO SE BORRA UN HECHO: un pedido cancelado se MARCA, y su fila sigue ahi.
 *  - SOLO EL CONFIRMADO SE FACTURA: la conversion es lo que convierte el
 *    pedido en una VENTA, y el `sale_id` dice cual.
 */

/**
 * El PEDIDO REGISTRADO: el punto de partida de todas las transiciones.
 *
 * @param  array<string, int>  $escenario
 * @return array<string, mixed>
 */
function pedido_vivo(array $escenario, int $clienteId, ?int $actorId = null): array
{
    return (new OrderService(DB::connection(), new NumberSeries(DB::connection())))->place(new OrderInput(
        storeId: $escenario['store_id'],
        customerId: $clienteId,
        seriesId: $escenario['order_series_id'],
        lines: [
            new OrderLineInput(
                productId: $escenario['product_id'],
                quantity: '2',
                unitPrice: '25.0000',
                discount: '0.0000',
            ),
        ],
        businessDate: '2026-12-27',
        placedAt: new DateTimeImmutable('2026-12-27 10:00:00'),
        actorId: $actorId,
    ));
}

/**
 * EL PEDIDO SE CONFIRMA UNA SOLA VEZ, Y QUIEN LO CONFIRMA QUEDA ANOTADO.
 *
 * REGLA que fija: *confirmar un pedido es un ACTO, y el que lo hace queda
 * anotado*. Un pedido se recibe (`placed`), el negocio se lo compro
 * (`confirmed`), y desde ahi se puede facturar.
 */
test('test_el_pedido_se_confirma_una_sola_vez_y_quien_lo_confirma_queda_anotado', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');
    $quienConfirma = PosFixture::usuario($escenario['store_id']);

    $pedido = pedido_vivo($escenario, $clienteId);

    $servicio = new OrderService(DB::connection(), new NumberSeries(DB::connection()));

    $servicio->confirm($pedido['id'], $escenario['store_id'], (int) $quienConfirma->id);

    $fila = DB::table('orders')->where('id', $pedido['id'])->first();

    expect($fila->status)->toBe('confirmed')
        ->and((int) $fila->confirmed_by)->toBe((int) $quienConfirma->id)
        ->and($fila->confirmed_at)->not->toBeNull();

    // Y CONFIRMAR DOS VECES NO ES CONFIRMAR: el segundo intento falla, y la
    // fila no cambia.
    try {
        $servicio->confirm($pedido['id'], $escenario['store_id'], (int) $quienConfirma->id);

        expect(false)->toBeTrue('Un pedido ya confirmado se confirmo otra vez.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::ORDER_YA_CONFIRMADO);
    }

    expect(DB::table('orders')->where('id', $pedido['id'])->value('status'))->toBe('confirmed');
});

/**
 * UN PEDIDO SE CANCELA CON SU MOTIVO, Y NO SE BORRA.
 *
 * REGLA que fija: *un pedido cancelado se MARCA, no se borra*. Y el motivo es
 * OBLIGATORIO: un compromiso cerrado sin motivo es un compromiso que nadie
 * sabe por que se cerro.
 */
test('test_un_pedido_se_cancela_con_su_motivo_y_no_se_borra', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');
    $quienCancela = PosFixture::usuario($escenario['store_id']);

    $pedido = pedido_vivo($escenario, $clienteId);

    $servicio = new OrderService(DB::connection(), new NumberSeries(DB::connection()));

    // 1. SIN MOTIVO NO SE CANCELA.
    try {
        $servicio->cancel($pedido['id'], $escenario['store_id'], '   ', (int) $quienCancela->id);

        expect(false)->toBeTrue('Un pedido se cancelo sin motivo.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::ORDER_CANCELACION_SIN_MOTIVO);
    }

    expect(DB::table('orders')->where('id', $pedido['id'])->value('status'))->toBe('placed');

    // 2. CON MOTIVO, SI: el pedido se cancela, con su motivo y con quien lo
    //    cancelo.
    $servicio->cancel($pedido['id'], $escenario['store_id'], 'El cliente ya no lo quiere', (int) $quienCancela->id);

    $fila = DB::table('orders')->where('id', $pedido['id'])->first();

    expect($fila->status)->toBe('cancelled')
        ->and($fila->cancel_reason)->toBe('El cliente ya no lo quiere')
        ->and((int) $fila->cancelled_by)->toBe((int) $quienCancela->id)
        ->and($fila->cancelled_at)->not->toBeNull();

    // 3. Y LA FILA SIGUE AHI: un hecho no se borra.
    expect(DB::table('orders')->where('id', $pedido['id'])->count())->toBe(1);

    // 4. Y UN PEDIDO CANCELADO NO SE CONFIRMA: un pedido cerrado esta cerrado.
    try {
        $servicio->confirm($pedido['id'], $escenario['store_id'], (int) $quienCancela->id);

        expect(false)->toBeTrue('Un pedido cancelado se confirmo.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::ORDER_NO_CONFIRMABLE);
    }
});

/**
 * LA LISTA MUESTRA LOS PEDIDOS DE LA TIENDA, Y TAMBIEN LOS CANCELADOS.
 *
 * REGLA que fija: *un pedido cancelado tambien se ve*. Un hecho que no se
 * puede consultar no se puede defender.
 */
test('test_la_lista_muestra_los_pedidos_de_la_tienda_y_tambien_los_cancelados', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');

    $servicio = new OrderService(DB::connection(), new NumberSeries(DB::connection()));

    $pedido = pedido_vivo($escenario, $clienteId);

    $servicio->cancel($pedido['id'], $escenario['store_id'], 'El cliente lo cancelo', null);

    $lista = $servicio->orders($escenario['store_id']);

    expect($lista)->toHaveCount(1)
        ->and($lista[0]['reference_no'])->toBe($pedido['reference_no'])
        ->and($lista[0]['status'])->toBe('cancelled')
        ->and($lista[0]['items'])->toBe(1);

    // Y DE OTRA TIENDA NO HAY PEDIDOS: la tienda es parte de la identidad.
    $otraTienda = (int) DB::table('stores')->where('id', '!=', $escenario['store_id'])->value('id');

    expect($servicio->orders($otraTienda))->toBe([]);
});

/**
 * SOLO EL PEDIDO CONFIRMADO SE FACTURA, Y LA FACTURA SE SABE.
 *
 * REGLA que fija: *la conversion a factura FUNCIONA*: un pedido confirmado se
 * convierte en una venta, y el pedido guarda con que venta se cobro. Y un
 * pedido que no esta confirmado NO se factura: una intencion no se cobra.
 */
test('test_solo_el_pedido_confirmado_se_factura_y_la_factura_se_sabe', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');
    $quienCobra = PosFixture::usuario($escenario['store_id']);

    $servicio = new OrderService(DB::connection(), new NumberSeries(DB::connection()));

    // 1. UN PEDIDO SIN CONFIRMAR NO SE FACTURA.
    $recibido = pedido_vivo($escenario, $clienteId);

    try {
        $servicio->convertible($recibido['id'], $escenario['store_id']);

        expect(false)->toBeTrue('Un pedido sin confirmar se pudo cobrar.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::ORDER_NO_CONVERTIBLE);
    }

    // 2. CONFIRMADO, SI: se puede cobrar, con SUS lineas y SU precio.
    $confirmado = pedido_vivo($escenario, $clienteId);

    $servicio->confirm($confirmado['id'], $escenario['store_id'], (int) $quienCobra->id);

    $cobrable = $servicio->convertible($confirmado['id'], $escenario['store_id']);

    expect($cobrable['lines'])->toHaveCount(1)
        ->and($cobrable['lines'][0]['unit_price'])->toBe('25.0000')
        ->and($cobrable['customer_id'])->toBe($clienteId);

    // 3. Y LA VENTA QUE SALIO DE EL: el pedido la guarda, y con ella se puede
    //    juntar "este pedido" y "esta venta".
    $saleId = (int) DB::table('sales')->insertGetId([
        'store_id' => $escenario['store_id'],
        'customer_id' => $clienteId,
        'invoice_no' => 'VENTA-DEL-PEDIDO',
        'sale_date' => '2026-12-27',
        'status' => 'paid',
        'created_by' => (int) $quienCobra->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $servicio->complete($confirmado['id'], $escenario['store_id'], $saleId, (int) $quienCobra->id);

    $fila = DB::table('orders')->where('id', $confirmado['id'])->first();

    expect($fila->status)->toBe('converted')
        ->and((int) $fila->sale_id)->toBe($saleId)
        ->and((int) $fila->converted_by)->toBe((int) $quienCobra->id)
        ->and($fila->converted_at)->not->toBeNull();

    // 4. Y UN PEDIDO YA FACTURADO NO SE FACTURA OTRA VEZ.
    try {
        $servicio->convertible($confirmado['id'], $escenario['store_id']);

        expect(false)->toBeTrue('Un pedido ya facturado se pudo cobrar otra vez.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::ORDER_YA_CONVERTIDO);
    }
});
