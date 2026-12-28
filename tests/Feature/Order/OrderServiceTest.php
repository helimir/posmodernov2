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
 * F3-67-b — el DOMINIO del pedido: se REGISTRA y se LEE.
 *
 * REGLA que fija: *el pedido es un documento COMERCIAL con estructura propia*,
 * y su numero es SUYO (ADR-0007).
 *
 * Y LAS CUATRO REGLAS DE ESTE TEST:
 *
 *  - EL PEDIDO NO ES UNA VENTA: se registra con su numero y sus lineas, y NO
 *    toca la venta, ni el documento fiscal, ni el stock, ni la caja, ni el
 *    asiento.
 *  - SU NUMERO ES DE SU PROPIA SERIE (el papel `order`): un pedido que nadie
 *    convierte no puede quemar un correlativo fiscal.
 *  - SUS PRECIOS QUEDAN CONGELADOS: el del momento de pedir, no el de catalogo.
 *  - UN PEDIDO SIN LINEAS O SIN CLIENTE NO ES UN PEDIDO: no se registra, y no
 *    deja fila.
 *
 * Y EL ESCENARIO es el de DEMOSTRACION del repo (`PosFixture`): la tienda
 * sembrada, su perfil fiscal, sus series (la del documento, la del control, la
 * de las cotizaciones y la de los pedidos) y un producto con stock abierto por
 * una compra real.
 */

/**
 * El PEDIDO REGISTRADO: con su numero, sus lineas y su precio congelado.
 *
 * @param  array<string, int>  $escenario
 * @return array<string, mixed>
 */
function pedido_de_prueba(array $escenario, int $clienteId, ?int $actorId = null, string $precio = '25.0000'): array
{
    return (new OrderService(DB::connection(), new NumberSeries(DB::connection())))->place(new OrderInput(
        storeId: $escenario['store_id'],
        customerId: $clienteId,
        seriesId: $escenario['order_series_id'],
        lines: [
            new OrderLineInput(
                productId: $escenario['product_id'],
                quantity: '2',
                unitPrice: $precio,
                discount: '0.0000',
            ),
        ],
        businessDate: '2026-12-27',
        placedAt: new DateTimeImmutable('2026-12-27 10:00:00'),
        actorId: $actorId,
        notes: 'El pedido del cliente',
    ));
}

/**
 * EL PEDIDO SE REGISTRA CON SU NUMERO Y SUS LINEAS, Y NO ES UNA VENTA.
 *
 * REGLA que fija: *registrar un pedido NO es vender*. Lo que se escribe es el
 * pedido y sus lineas: no hay venta, ni documento fiscal, ni asiento, ni cambio
 * de stock.
 */
test('test_un_pedido_se_registra_con_su_numero_y_sus_lineas_y_no_toca_la_venta', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');
    $usuario = PosFixture::usuario($escenario['store_id']);

    $stockAntes = DB::table('product_stores')
        ->where('product_id', $escenario['product_id'])
        ->value('quantity_in_stock');

    $pedido = pedido_de_prueba($escenario, $clienteId, (int) $usuario->id);

    // 1. EL NUMERO: el de SU serie (la de los pedidos), no el de la fiscal. Y
    //    el prefijo es el que ve el cliente.
    expect($pedido['reference_no'])->toStartWith('PED-')
        ->and($pedido['status'])->toBe('placed')
        ->and($pedido['customer_id'])->toBe($clienteId)
        ->and($pedido['business_date'])->toBe('2026-12-27');

    // 2. LAS LINEAS: con el PRECIO PEDIDO, congelado.
    expect($pedido['lines'])->toHaveCount(1)
        ->and($pedido['lines'][0]['product_id'])->toBe($escenario['product_id'])
        ->and($pedido['lines'][0]['quantity'])->toBe('2.0000')
        ->and($pedido['lines'][0]['unit_price'])->toBe('25.0000');

    // 3. Y LA TRAZA: quien lo pidio, y la serie de la que salio su numero.
    $fila = DB::table('orders')->where('id', $pedido['id'])->first();

    expect($fila->created_by)->toBe((int) $usuario->id)
        ->and($fila->series_id)->toBe($escenario['order_series_id'])
        ->and($fila->number)->toBe($pedido['number']);

    // 4. Y NO ES UNA VENTA: no hay venta, ni documento fiscal, ni asiento, y
    //    el stock no se ha movido.
    expect(DB::table('sales')->count())->toBe(0)
        ->and(DB::table('sale_items')->count())->toBe(0)
        ->and(DB::table('ledger_entries')->count())->toBe(0)
        ->and(DB::table('product_stores')
            ->where('product_id', $escenario['product_id'])
            ->value('quantity_in_stock'))->toBe($stockAntes);
});

/**
 * UN PEDIDO SIN LINEAS O SIN CLIENTE NO ES UN PEDIDO.
 *
 * REGLA que fija: *un pedido sin lineas, o sin cliente, no se registra*. Son
 * dos hechos distintos, y cada uno tiene su motivo: nadie pide nada, o el
 * pedido no es de nadie.
 */
test('test_un_pedido_sin_lineas_o_sin_cliente_no_se_registra', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');

    $servicio = new OrderService(DB::connection(), new NumberSeries(DB::connection()));

    // 1. SIN LINEAS.
    try {
        $servicio->place(new OrderInput(
            storeId: $escenario['store_id'],
            customerId: $clienteId,
            seriesId: $escenario['order_series_id'],
            lines: [],
            businessDate: '2026-12-27',
            placedAt: new DateTimeImmutable('2026-12-27 10:00:00'),
        ));

        expect(false)->toBeTrue('Un pedido sin lineas se registro.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::ORDER_SIN_LINEAS);
    }

    // 2. SIN CLIENTE.
    try {
        $servicio->place(new OrderInput(
            storeId: $escenario['store_id'],
            customerId: null,
            seriesId: $escenario['order_series_id'],
            lines: [new OrderLineInput(productId: $escenario['product_id'], quantity: '1', unitPrice: '25.0000')],
            businessDate: '2026-12-27',
            placedAt: new DateTimeImmutable('2026-12-27 10:00:00'),
        ));

        expect(false)->toBeTrue('Un pedido sin cliente se registro.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::ORDER_SIN_CLIENTE);
    }

    // 3. Y NO SE ESCRIBIO NADA: un pedido que no es un pedido no deja fila.
    expect(DB::table('orders')->count())->toBe(0);
});

/**
 * EL PEDIDO SE LEE CON SUS LINEAS, Y DE OTRA TIENDA NO EXISTE.
 *
 * REGLA que fija: *un pedido que no se ve, no existe*. Y el que se ve es el
 * de la TIENDA: un pedido de otra tienda no se puede leer.
 */
test('test_el_pedido_se_lee_con_sus_lineas_y_de_otra_tienda_no_existe', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido');

    $pedido = pedido_de_prueba($escenario, $clienteId);

    $servicio = new OrderService(DB::connection(), new NumberSeries(DB::connection()));

    // 1. LEERLO: con sus lineas y con su precio.
    $leido = $servicio->read($pedido['id'], $escenario['store_id']);

    expect($leido['reference_no'])->toBe($pedido['reference_no'])
        ->and($leido['lines'])->toHaveCount(1)
        ->and($leido['lines'][0]['unit_price'])->toBe('25.0000');

    // 2. Y DE OTRA TIENDA NO EXISTE: la tienda es parte de la identidad.
    $otraTienda = (int) DB::table('stores')->where('id', '!=', $escenario['store_id'])->value('id');

    try {
        $servicio->read($pedido['id'], $otraTienda);

        expect(false)->toBeTrue('Un pedido de otra tienda se leyo.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::ORDER_INEXISTENTE);
    }
});
