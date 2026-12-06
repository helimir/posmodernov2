<?php

use App\Domain\Auth\Enums\Permission;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * El COBRO con una TARJETA DE REGALO: el pasivo que se convierte en ingreso.
 *
 * Reglas que fija:
 *
 *  - EL SALDO DE UNA TARJETA ES UN PASIVO, NO EFECTIVO: pagar con una tarjeta
 *    NO mete dinero en la caja. El DEBE del asiento de la venta es del pasivo
 *    de las tarjetas, y el cajon no se mueve.
 *  - EL LIBRO DE LA TARJETA ES SUYO: el gasto se escribe en
 *    `gift_card_ledger_entries`, y NO en el libro del cliente. El saldo de una
 *    tarjeta no es el credito de su titular.
 *  - UNA TARJETA NO DA CAMBIO: un pago con tarjeta que excede lo que queda del
 *    total NO se cobra, y el error lo dice.
 *  - LA VENTA ESTA COBRADA: el pago con tarjeta salda la venta (el estado es
 *    `paid`), porque lo que se debe al cliente se paga con el valor de la
 *    tarjeta.
 */

/**
 * Una PERSONA con los permisos del mostrador y la caja del dia ABIERTA.
 *
 * @param  list<string>  $permisos
 */
function pos_checkout_tarjeta_usuario(array $escenario, array $permisos)
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('cobrador-de-tarjetas-'.(++$contador), $permisos);

    return PermissionFixture::usuarioConCaja($rol, $escenario['store_id']);
}

/**
 * La cuenta del PASIVO de las tarjetas de la tienda.
 *
 * @param  array<string, int>  $escenario
 */
function pos_checkout_tarjeta_pasivo(array $escenario): string
{
    return (string) DB::table('store_accounts')
        ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
        ->where('store_accounts.store_id', $escenario['store_id'])
        ->where('store_accounts.role', 'gift_card_liability')
        ->value('accounts.code');
}

/**
 * EL COBRO CON UNA TARJETA: el DEBE del asiento es del pasivo de las
 * tarjetas, y la caja no se mueve.
 */
test('test_el_cobro_con_una_tarjeta_deja_la_caja_intacta_y_el_pasivo_baja', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_checkout_tarjeta_usuario($escenario, [
        Permission::GiftCardSell->value,
        Permission::GiftCardUse->value,
        Permission::SalesCreate->value,
    ]);

    // La tarjeta: 100 de valor concedido por 80 pagados.
    $tarjeta = test()->actingAs($usuario)->postJson('/caja/tarjetas', [
        'paid_amount' => '80.0000',
        'granted_amount' => '100.0000',
    ])->assertCreated()->json();

    $medioDePago = PosFixture::medioDePagoDeTarjeta($escenario['store_id']);

    $respuesta = test()->actingAs($usuario)->postJson('/caja/cobrar', [
        'lines' => [
            [
                'product_id' => $escenario['product_id'],
                'quantity' => '2',
                'unit_price' => '25.0000',
            ],
        ],
        'payments' => [
            [
                'payment_method_id' => $medioDePago,
                'amount' => '58.0000',
                'gift_card_no' => $tarjeta['card_no'],
            ],
        ],
    ]);

    $respuesta->assertCreated()->assertJsonPath('status', 'paid');

    // 1. EL ASIENTO DE LA VENTA: el DEBE es del pasivo de las tarjetas (no
    //    de la caja), y el ingreso y el impuesto se acreditan.
    $asiento = DB::table('ledger_entries')
        ->where('reference_type', 'sale')
        ->where('reference_id', (int) $respuesta->json('sale_id'))
        ->first();

    $lineas = DB::table('ledger_lines')->where('ledger_entry_id', (int) $asiento->id)->orderBy('id')->get();

    $pasivo = pos_checkout_tarjeta_pasivo($escenario);

    expect($lineas->pluck('account_code')->all())->toBe([$pasivo, '4010000', '2110000'])
        ->and((string) $lineas[0]->debit)->toBe('58.0000')
        ->and((string) $lineas[1]->credit)->toBe('50.0000')
        ->and((string) $lineas[2]->credit)->toBe('8.0000');

    // 2. LA CAJA: no se ha movido. El dinero de la tarjeta estaba en la
    //    gaveta desde que la tarjeta se vendio.
    $movimientos = DB::table('ledger_lines')
        ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
        ->where('ledger_entries.store_id', $escenario['store_id'])
        ->where('ledger_lines.account_code', '1100000')
        ->selectRaw('COALESCE(SUM(ledger_lines.debit), 0) as debe, COALESCE(SUM(ledger_lines.credit), 0) as haber')
        ->first();

    expect(bcsub((string) $movimientos->debe, (string) $movimientos->haber, 4))->toBe('80.0000');
});

/**
 * EL LIBRO DE LA TARJETA ES SUYO: el gasto se escribe en el libro de la
 * tarjeta, y el del cliente no se toca.
 */
test('test_el_cobro_con_una_tarjeta_escribe_en_el_libro_de_la_tarjeta_y_no_en_el_del_cliente', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_checkout_tarjeta_usuario($escenario, [
        Permission::GiftCardSell->value,
        Permission::GiftCardUse->value,
        Permission::SalesCreate->value,
    ]);

    $tarjeta = test()->actingAs($usuario)->postJson('/caja/tarjetas', [
        'paid_amount' => '80.0000',
        'granted_amount' => '100.0000',
    ])->assertCreated()->json();

    $medioDePago = PosFixture::medioDePagoDeTarjeta($escenario['store_id']);

    $respuesta = test()->actingAs($usuario)->postJson('/caja/cobrar', [
        'lines' => [
            [
                'product_id' => $escenario['product_id'],
                'quantity' => '2',
                'unit_price' => '25.0000',
            ],
        ],
        'payments' => [
            [
                'payment_method_id' => $medioDePago,
                'amount' => '58.0000',
                'gift_card_no' => $tarjeta['card_no'],
            ],
        ],
    ])->assertCreated();

    // 1. EL LIBRO DE LA TARJETA: el movimiento del gasto, con su saldo
    //    derivado y la traza de la venta.
    $movimiento = DB::table('gift_card_ledger_entries')
        ->where('gift_card_id', (int) $tarjeta['id'])
        ->where('type', 'spent')
        ->first();

    expect($movimiento)->not->toBeNull()
        ->and((string) $movimiento->amount)->toBe('-58.0000')
        ->and((string) $movimiento->balance_after)->toBe('42.0000')
        ->and((int) $movimiento->sale_id)->toBe((int) $respuesta->json('sale_id'));

    // 2. Y EL LIBRO DEL CLIENTE: no existe, porque la venta no tiene cliente.
    //    El saldo de una tarjeta NO es el credito de su titular.
    expect(DB::table('customer_ledger_entries')->count())->toBe(0);

    // 3. Y EL CACHE de la tarjeta es el saldo derivado.
    expect((string) DB::table('gift_cards')->where('id', (int) $tarjeta['id'])->value('balance'))->toBe('42.0000');
});

/**
 * UNA TARJETA NO DA CAMBIO: un pago con tarjeta que excede lo que queda del
 * total NO se cobra, y la venta no se escribe.
 */
test('test_el_cobro_con_una_tarjeta_que_excede_el_total_no_se_cobra', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_checkout_tarjeta_usuario($escenario, [
        Permission::GiftCardSell->value,
        Permission::GiftCardUse->value,
        Permission::SalesCreate->value,
    ]);

    $tarjeta = test()->actingAs($usuario)->postJson('/caja/tarjetas', [
        'paid_amount' => '80.0000',
        'granted_amount' => '100.0000',
    ])->assertCreated()->json();

    $medioDePago = PosFixture::medioDePagoDeTarjeta($escenario['store_id']);

    $rechazo = test()->actingAs($usuario)->postJson('/caja/cobrar', [
        'lines' => [
            [
                'product_id' => $escenario['product_id'],
                'quantity' => '2',
                'unit_price' => '25.0000',
            ],
        ],
        'payments' => [
            [
                'payment_method_id' => $medioDePago,
                'amount' => '100.0000',
                'gift_card_no' => $tarjeta['card_no'],
            ],
        ],
    ]);

    $rechazo->assertStatus(422)->assertJsonStructure(['errorMsg']);

    // Y NO SE COBRO: no hay venta, ni gasto en la tarjeta, ni numero quemado.
    expect(DB::table('sales')->count())->toBe(0)
        ->and(DB::table('gift_card_ledger_entries')->where('type', 'spent')->count())->toBe(0)
        ->and((string) DB::table('gift_cards')->where('id', (int) $tarjeta['id'])->value('balance'))->toBe('100.0000');
});

/**
 * UN PAGO CON TARJETA SIN NUMERO no se cobra: el numero de la tarjeta es su
 * credencial.
 */
test('test_un_pago_con_tarjeta_sin_numero_no_se_cobra', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_checkout_tarjeta_usuario($escenario, [
        Permission::GiftCardUse->value,
        Permission::SalesCreate->value,
    ]);

    $medioDePago = PosFixture::medioDePagoDeTarjeta($escenario['store_id']);

    test()->actingAs($usuario)->postJson('/caja/cobrar', [
        'lines' => [
            [
                'product_id' => $escenario['product_id'],
                'quantity' => '2',
                'unit_price' => '25.0000',
            ],
        ],
        'payments' => [
            [
                'payment_method_id' => $medioDePago,
                'amount' => '58.0000',
            ],
        ],
    ])->assertStatus(422)->assertJsonStructure(['errorMsg']);

    expect(DB::table('sales')->count())->toBe(0);
});
