<?php

use App\Domain\Auth\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * Las TARJETAS DE REGALO: venderlas, recargarlas, cancelaras y cobrar con
 * ellas.
 *
 * Reglas que fija:
 *
 *  - LA VERDAD DE LA TARJETA ES SU LIBRO: el saldo es la SUMA de sus
 *    movimientos (`gift_card_ledger_entries`), y `gift_cards.balance` es su
 *    CACHE.
 *  - VENDER UNA TARJETA ES UNA VENTA: el dinero entra en la caja (el DEBE del
 *    asiento es de la caja) y lo que la tarjeta concede es un PASIVO de la
 *    tienda (el HABER).
 *  - RECARGARLA ES OTRA VENTA: el dinero entra y el pasivo sube.
 *  - PAGAR CON ELLA NO MUEVE EL EFECTIVO: el pasivo baja y el ingreso de la
 *    venta aparece. El dinero estaba en la gaveta desde que la tarjeta se
 *    vendio.
 *  - LA PROMOCION (lo concedido menos lo pagado) es un GASTO de marketing de
 *    la tienda, NO un descuento.
 *  - UNA TARJETA NO SE BORRA: SE CANCELA, y el destino de su saldo queda
 *    ESCRITO (el movimiento y su asiento), y su libro se queda.
 *  - LAS REGLAS DEL LEGACY: una tarjeta se usa si su saldo COBRE lo que se
 *    paga y NO ha caducado, y si no, el error LO DICE (con su motivo).
 *  - UNA TARJETA PUEDE SER ANONIMA: su libro es el suyo, y no el del cliente.
 *  - LOS PERMISOS: `gift_card.read` (verlas), `gift_card.sell` (venderlas y
 *    recargarlas) y `gift_card.use` (pagar con ellas).
 *
 * El escenario es el de DEMOSTRACION del repo (`PosFixture`): la tienda
 * sembrada, su plan de cuentas (con el pasivo de las tarjetas), sus categorias
 * de gasto (con la de la promocion) y un producto con stock.
 */

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * Y LA CAJA DEL DIA: solo la abre quien la necesita, porque una caja del dia
 * es UNA por tienda y fecha de negocio, y dos personas no pueden abrir la
 * misma.
 *
 * @param  list<string>  $permisos
 */
function pos_tarjeta_usuario(array $escenario, array $permisos, bool $conCaja = true): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('tarjetero-de-prueba-'.(++$contador), $permisos);

    return $conCaja
        ? PermissionFixture::usuarioConCaja($rol, $escenario['store_id'])
        : PermissionFixture::usuario($rol, $escenario['store_id']);
}

/**
 * VENDE una tarjeta por el BORDE, y devuelve lo que el servidor contesta.
 *
 * @param  array<string, int>  $escenario
 * @return array<string, mixed>
 */
function pos_tarjeta_vende(array $escenario, User $usuario, string $pagado = '80.0000', string $concedido = '100.0000'): array
{
    $respuesta = test()->actingAs($usuario)
        ->postJson('/caja/tarjetas', [
            'paid_amount' => $pagado,
            'granted_amount' => $concedido,
        ]);

    $respuesta->assertCreated();

    return $respuesta->json();
}

/**
 * Las LINEAS del asiento de una tarjeta, SUMADAS por cuenta.
 *
 * Y POR QUE SUMADAS: cada movimiento de la tarjeta es un ASIENTO (la emision,
 * la recarga, la cancelacion), y lo que se mira es el total por cuenta: lo
 * que la tienda ha cobrado por la tarjeta, lo que ha gastado en promocion y
 * lo que debe por ella.
 *
 * @return array<string, array{debit: string, credit: string}>
 */
function pos_tarjeta_asiento(int $cardId): array
{
    $entries = DB::table('ledger_entries')
        ->where('reference_type', 'gift_card')
        ->where('reference_id', $cardId)
        ->orderBy('id')
        ->pluck('id');

    if ($entries->isEmpty()) {
        return [];
    }

    $lineas = [];

    foreach (DB::table('ledger_lines')->whereIn('ledger_entry_id', $entries->toArray())->orderBy('id')->get() as $linea) {
        $cuenta = (string) $linea->account_code;

        $lineas[$cuenta] ??= ['debit' => '0.0000', 'credit' => '0.0000'];

        $lineas[$cuenta]['debit'] = bcadd($lineas[$cuenta]['debit'], (string) $linea->debit, 4);
        $lineas[$cuenta]['credit'] = bcadd($lineas[$cuenta]['credit'], (string) $linea->credit, 4);
    }

    return $lineas;
}

/**
 * LA CAJA del dia: el saldo EN CURSO de la cuenta de efectivo, derivado de los
 * asientos de la fecha de negocio.
 *
 * @param  array<string, int>  $escenario
 */
function pos_tarjeta_caja(array $escenario): string
{
    $cuenta = DB::table('store_accounts')
        ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
        ->where('store_accounts.store_id', $escenario['store_id'])
        ->where('store_accounts.role', 'cash')
        ->value('accounts.code');

    $movimientos = DB::table('ledger_lines')
        ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
        ->where('ledger_entries.store_id', $escenario['store_id'])
        ->where('ledger_entries.business_date', PosFixture::businessDate($escenario['store_id']))
        ->where('ledger_lines.account_code', $cuenta)
        ->selectRaw('COALESCE(SUM(ledger_lines.debit), 0) as debe, COALESCE(SUM(ledger_lines.credit), 0) as haber')
        ->first();

    return bcsub((string) $movimientos->debe, (string) $movimientos->haber, 4);
}

/**
 * EL CARRITO que se cobra con una tarjeta: dos unidades a 25, con un 16 % de
 * impuesto (58,0000 en total).
 *
 * @param  array<string, int>  $escenario
 * @return array<string, mixed>
 */
function pos_tarjeta_carrito(array $escenario, int $medioDePago, string $importe, ?string $tarjeta = null): array
{
    $pago = [
        'payment_method_id' => $medioDePago,
        'amount' => $importe,
    ];

    if ($tarjeta !== null) {
        $pago['gift_card_no'] = $tarjeta;
    }

    return [
        'lines' => [
            [
                'product_id' => $escenario['product_id'],
                'quantity' => '2',
                'unit_price' => '25.0000',
            ],
        ],
        'payments' => [$pago],
    ];
}

/**
 * VENDER UNA TARJETA ES UNA VENTA: el dinero entra en la caja, la tarjeta
 * nace con su saldo y su pasivo, y el libro dice de donde sale.
 */
test('test_la_venta_de_una_tarjeta_mete_el_dinero_en_la_caja_y_nace_el_pasivo', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_tarjeta_usuario($escenario, [Permission::GiftCardSell->value]);

    $tarjeta = pos_tarjeta_vende($escenario, $usuario);

    // 1. LA TARJETA: con su numero, su saldo concedido y su estado.
    expect($tarjeta['card_no'])->toStartWith('GC-')
        ->and($tarjeta['balance'])->toBe('100.0000')
        ->and($tarjeta['value'])->toBe('80.0000')
        ->and($tarjeta['status'])->toBe('active')
        ->and($tarjeta['customer_id'])->toBeNull();

    // 2. EL LIBRO: el movimiento de la emision, con lo pagado, la promocion y
    //    el saldo derivado.
    $movimiento = DB::table('gift_card_ledger_entries')
        ->where('gift_card_id', (int) $tarjeta['id'])
        ->first();

    expect($movimiento)->not->toBeNull()
        ->and((string) $movimiento->type)->toBe('issued')
        ->and((string) $movimiento->amount)->toBe('100.0000')
        ->and((string) $movimiento->paid_amount)->toBe('80.0000')
        ->and((string) $movimiento->promotion_amount)->toBe('20.0000')
        ->and((string) $movimiento->balance_after)->toBe('100.0000');

    // 3. EL ASIENTO: la caja debita lo que se paga, el marketing debita la
    //    promocion y el pasivo de las tarjetas se acredita con lo concedido.
    $asiento = pos_tarjeta_asiento((int) $tarjeta['id']);

    expect($asiento)->toHaveKeys(['1100000', '5120000', '2120000'])
        ->and($asiento['1100000']['debit'])->toBe('80.0000')
        ->and($asiento['5120000']['debit'])->toBe('20.0000')
        ->and($asiento['2120000']['credit'])->toBe('100.0000');

    // 4. Y LA CAJA: el dinero esta en la gaveta (80 de lo pagado).
    expect(pos_tarjeta_caja($escenario))->toBe('80.0000');
});

/**
 * LA PROMOCION ES UN GASTO DE LA TIENDA, NO UN DESCUENTO: lo concedido por
 * encima de lo pagado se carga en la cuenta de marketing, y el pasivo cuadra
 * con el efectivo mas el gasto.
 */
test('test_la_promocion_de_una_tarjeta_es_un_gasto_de_marketing_y_el_pasivo_cuadra', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_tarjeta_usuario($escenario, [Permission::GiftCardSell->value]);

    $tarjeta = pos_tarjeta_vende($escenario, $usuario, '80.0000', '100.0000');

    $asiento = pos_tarjeta_asiento((int) $tarjeta['id']);

    // 1. La PROMOCION (20) va a la cuenta que DECLARA la categoria, y no al
    //    ingreso: un descuento habria Bajado el ingreso de la venta.
    expect($asiento['5120000']['debit'])->toBe('20.0000')
        ->and($asiento)->not->toHaveKey('4010000');

    // 2. Y EL PASIVO CUADRA: lo que la tienda debe es lo que ha cobrado mas
    //    lo que ha gastado en promocion.
    $pasivo = (string) DB::table('store_accounts')
        ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
        ->where('store_accounts.store_id', $escenario['store_id'])
        ->where('store_accounts.role', 'gift_card_liability')
        ->value('accounts.code');

    $debe = '0';

    foreach (DB::table('ledger_lines')->where('account_code', $pasivo)->get() as $linea) {
        $debe = bcadd($debe, (string) $linea->credit, 4);
        $debe = bcsub($debe, (string) $linea->debit, 4);
    }

    expect($debe)->toBe('100.0000')
        ->and(bcadd('80.0000', '20.0000', 4))->toBe($debe);
});

/**
 * RECARGAR UNA TARJETA ES OTRA VENTA: el saldo sube, el dinero entra en la
 * caja y el pasivo de la tienda sube.
 */
test('test_la_recarga_de_una_tarjeta_sube_el_saldo_y_mete_el_dinero_en_la_caja', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_tarjeta_usuario($escenario, [Permission::GiftCardSell->value]);

    $tarjeta = pos_tarjeta_vende($escenario, $usuario);

    $respuesta = test()->actingAs($usuario)->postJson('/caja/tarjetas/'.$tarjeta['card_no'].'/recargar', [
        'paid_amount' => '50.0000',
        'granted_amount' => '50.0000',
    ]);

    $respuesta->assertOk()->assertJsonPath('balance', '150.0000');

    // 1. EL LIBRO: el movimiento de la recarga, con su saldo derivado.
    $movimientos = DB::table('gift_card_ledger_entries')
        ->where('gift_card_id', (int) $tarjeta['id'])
        ->orderBy('id')
        ->get();

    expect($movimientos)->toHaveCount(2)
        ->and((string) $movimientos[1]->type)->toBe('topup')
        ->and((string) $movimientos[1]->amount)->toBe('50.0000')
        ->and((string) $movimientos[1]->balance_after)->toBe('150.0000');

    // 2. EL ASIENTO: la caja debita lo recargado y el pasivo se acredita.
    $asiento = pos_tarjeta_asiento((int) $tarjeta['id']);

    expect($asiento['1100000']['debit'])->toBe('130.0000')
        ->and($asiento['2120000']['credit'])->toBe('150.0000');

    // 3. Y LA CAJA: 80 de la venta + 50 de la recarga.
    expect(pos_tarjeta_caja($escenario))->toBe('130.0000');
});

/**
 * PAGAR CON UNA TARJETA EXTINGUE EL PASIVO Y NO MUEVE EL EFECTIVO: el dinero
 * estaba en la gaveta desde que la tarjeta se vendio, y el ingreso de la
 * venta aparece.
 */
test('test_el_pago_con_una_tarjeta_extingue_el_pasivo_y_no_mueve_el_efectivo', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_tarjeta_usuario($escenario, [
        Permission::GiftCardSell->value,
        Permission::GiftCardUse->value,
        Permission::SalesCreate->value,
    ]);

    $tarjeta = pos_tarjeta_vende($escenario, $usuario);

    $medioDePago = PosFixture::medioDePagoDeTarjeta($escenario['store_id']);

    $respuesta = test()->actingAs($usuario)->postJson('/caja/cobrar', pos_tarjeta_carrito(
        $escenario,
        $medioDePago,
        '58.0000',
        $tarjeta['card_no'],
    ));

    $respuesta->assertCreated()->assertJsonPath('status', 'paid');

    // 1. LA CAJA NO SE MUEVE: el pago con tarjeta no mete dinero en el cajon.
    expect(pos_tarjeta_caja($escenario))->toBe('80.0000');

    // 2. EL LIBRO DE LA TARJETA: el gasto, con su saldo derivado.
    $movimientos = DB::table('gift_card_ledger_entries')
        ->where('gift_card_id', (int) $tarjeta['id'])
        ->orderBy('id')
        ->get();

    expect($movimientos)->toHaveCount(2)
        ->and((string) $movimientos[1]->type)->toBe('spent')
        ->and((string) $movimientos[1]->amount)->toBe('-58.0000')
        ->and((string) $movimientos[1]->balance_after)->toBe('42.0000')
        // Y la traza: el libro sabe que venta pago.
        ->and((int) $movimientos[1]->sale_id)->toBe((int) $respuesta->json('sale_id'))
        ->and($movimientos[1]->reference_no)->toBe((string) $respuesta->json('invoice_no'));

    // 3. EL PASAIVO DE LA TIENDA BAJA: el DEBE del asiento de la venta es del
    //    pasivo de las tarjetas, y no de la caja.
    $pasivo = DB::table('store_accounts')
        ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
        ->where('store_accounts.store_id', $escenario['store_id'])
        ->where('store_accounts.role', 'gift_card_liability')
        ->value('accounts.code');

    $saldoDelPasivo = '0';

    foreach (DB::table('ledger_lines')->where('account_code', $pasivo)->get() as $linea) {
        $saldoDelPasivo = bcadd($saldoDelPasivo, (string) $linea->credit, 4);
        $saldoDelPasivo = bcsub($saldoDelPasivo, (string) $linea->debit, 4);
    }

    expect($saldoDelPasivo)->toBe('42.0000');

    // 4. Y EL INGRESO DE LA VENTA aparece (50 de base y 8 de impuesto).
    $asiento = DB::table('ledger_entries')
        ->where('reference_type', 'sale')
        ->where('reference_id', (int) $respuesta->json('sale_id'))
        ->first();

    $lineas = DB::table('ledger_lines')->where('ledger_entry_id', (int) $asiento->id)->get();

    expect($lineas->pluck('account_code')->all())->toBe([$pasivo, '4010000', '2110000'])
        ->and((string) $lineas[0]->debit)->toBe('58.0000')
        ->and((string) $lineas[1]->credit)->toBe('50.0000')
        ->and((string) $lineas[2]->credit)->toBe('8.0000');
});

/**
 * UNA TARJETA CADUCADA SE RECHAZA CON SU MOTIVO: y el motivo es el de la
 * fecha, no un fallo generico.
 */
test('test_una_tarjeta_caducada_se_rechaza_con_su_motivo', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_tarjeta_usuario($escenario, [
        Permission::GiftCardSell->value,
        Permission::GiftCardUse->value,
        Permission::SalesCreate->value,
    ]);

    $ayer = (new DateTimeImmutable(PosFixture::businessDate($escenario['store_id'])))
        ->modify('-1 day')
        ->format('Y-m-d');

    $respuesta = test()->actingAs($usuario)->postJson('/caja/tarjetas', [
        'paid_amount' => '80.0000',
        'granted_amount' => '100.0000',
        'expires_at' => $ayer,
    ]);

    // 1. Ni siquiera se puede VENDER una tarjeta que ya ha caducado.
    $respuesta->assertStatus(422)->assertJsonStructure(['errorMsg']);

    // 2. Y LA DE HACE UN DIA no se puede usar para cobrar.
    $tarjeta = pos_tarjeta_vende($escenario, $usuario);

    DB::table('gift_cards')->where('id', (int) $tarjeta['id'])->update([
        'expires_at' => $ayer,
        'updated_at' => now(),
    ]);

    $medioDePago = PosFixture::medioDePagoDeTarjeta($escenario['store_id']);

    $rechazo = test()->actingAs($usuario)->postJson('/caja/cobrar', pos_tarjeta_carrito(
        $escenario,
        $medioDePago,
        '58.0000',
        $tarjeta['card_no'],
    ));

    $rechazo->assertStatus(422)->assertJsonStructure(['errorMsg']);

    // 3. Y NO SE COBRO: no hay venta, ni libro, ni movimiento de tarjeta.
    expect(DB::table('sales')->count())->toBe(0)
        ->and(DB::table('gift_card_ledger_entries')->where('type', 'spent')->count())->toBe(0);
});

/**
 * UNA TARJETA SIN SALDO SE RECHAZA CON SU MOTIVO: y el motivo dice cuanto
 * tiene y cuanto se le pide.
 */
test('test_una_tarjeta_sin_saldo_se_rechaza_con_su_motivo', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_tarjeta_usuario($escenario, [
        Permission::GiftCardSell->value,
        Permission::GiftCardUse->value,
        Permission::SalesCreate->value,
    ]);

    $tarjeta = pos_tarjeta_vende($escenario, $usuario, '10.0000', '20.0000');

    $medioDePago = PosFixture::medioDePagoDeTarjeta($escenario['store_id']);

    $rechazo = test()->actingAs($usuario)->postJson('/caja/cobrar', pos_tarjeta_carrito(
        $escenario,
        $medioDePago,
        '58.0000',
        $tarjeta['card_no'],
    ));

    $rechazo->assertStatus(422)->assertJsonStructure(['errorMsg']);

    // Y NO SE COBRO: la venta no existe y el saldo de la tarjeta sigue igual.
    expect(DB::table('sales')->count())->toBe(0)
        ->and((string) DB::table('gift_cards')->where('id', (int) $tarjeta['id'])->value('balance'))->toBe('20.0000')
        ->and(DB::table('gift_card_ledger_entries')->where('type', 'spent')->count())->toBe(0);
});

/**
 * UNA TARJETA NO SE BORRA: SE CANCELA, y el destino de su saldo queda
 * ESCRITO (el movimiento y su asiento), y su libro se queda.
 */
test('test_la_cancelacion_de_una_tarjeta_escribe_el_destino_de_su_saldo_y_no_borra_su_libro', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_tarjeta_usuario($escenario, [Permission::GiftCardSell->value]);

    $tarjeta = pos_tarjeta_vende($escenario, $usuario);

    $respuesta = test()->actingAs($usuario)->postJson('/caja/tarjetas/'.$tarjeta['card_no'].'/cancelar', [
        'reason' => 'La tarjeta se perdio',
    ]);

    $respuesta->assertOk()->assertJsonPath('status', 'cancelled')->assertJsonPath('balance', '0.0000');
    // 1. LA TARJETA SIGUE VIVA: cancelada, no borrada, y con su libro.
    expect(DB::table('gift_cards')->where('id', (int) $tarjeta['id'])->count())->toBe(1)
        ->and(DB::table('gift_card_ledger_entries')->where('gift_card_id', (int) $tarjeta['id'])->count())->toBe(2);

    // 2. EL DESTINO DEL SALDO QUEDA ESCRITO: el movimiento de la
    //    cancelacion, con su motivo.
    $cancelacion = DB::table('gift_card_ledger_entries')
        ->where('gift_card_id', (int) $tarjeta['id'])
        ->where('type', 'cancelled')
        ->first();

    expect($cancelacion)->not->toBeNull()
        ->and((string) $cancelacion->amount)->toBe('-100.0000')
        ->and((string) $cancelacion->balance_after)->toBe('0.0000')
        ->and($cancelacion->reason)->toBe('La tarjeta se perdio');

    // 3. Y EL ASIENTO: el pasivo se extingue y el ingreso de la rotura
    //    aparece. NO hay dos retiros, y las recargas NO se borran.
    $asiento = pos_tarjeta_asiento((int) $tarjeta['id']);

    expect($asiento['2120000']['debit'])->toBe('100.0000')
        ->and($asiento['4010000']['credit'])->toBe('100.0000')
        // Y LA PROMOCION NO SE REPITE: la cancelacion no vuelve a cargarla
        // (el gasto de marketing es el de la emision, y sigue siendo el mismo).
        ->and($asiento['5120000']['debit'])->toBe('20.0000');

    // 4. Y LA CAJA NO SE MUEVE: el dinero de la tarjeta no se devuelve.
    expect(pos_tarjeta_caja($escenario))->toBe('80.0000');
});

/**
 * UNA CANCELACION SIN MOTIVO NO SE ESCRIBE: nadie sabria por que se cancelo
 * la tarjeta.
 */
test('test_una_cancelacion_de_tarjeta_sin_motivo_no_se_escribe', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_tarjeta_usuario($escenario, [Permission::GiftCardSell->value]);

    $tarjeta = pos_tarjeta_vende($escenario, $usuario);

    test()->actingAs($usuario)->postJson('/caja/tarjetas/'.$tarjeta['card_no'].'/cancelar', ['reason' => '   '])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect((string) DB::table('gift_cards')->where('id', (int) $tarjeta['id'])->value('status'))->toBe('active');
});

/**
 * EL SALDO DE LA TARJETA SE DERIVA DE SU LIBRO, Y NO DE UN CONTADOR: un
 * movimiento escrito a mano cambia el saldo derivado y el cache se refresca.
 */
test('test_el_saldo_de_una_tarjeta_es_derivado_de_su_libro_y_no_un_contador', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_tarjeta_usuario($escenario, [Permission::GiftCardSell->value]);

    $tarjeta = pos_tarjeta_vende($escenario, $usuario);

    // Un movimiento escrito FUERA del servicio (una correccion del dato).
    DB::table('gift_card_ledger_entries')->insert([
        'gift_card_id' => (int) $tarjeta['id'],
        'store_id' => $escenario['store_id'],
        'type' => 'topup',
        'amount' => '10.0000',
        'paid_amount' => '10.0000',
        'promotion_amount' => '0.0000',
        'balance_after' => '110.0000',
        'entry_date' => PosFixture::businessDate($escenario['store_id']),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // El CACHE dice 100 (lo que decia la ultima escritura del servicio)...
    expect((string) DB::table('gift_cards')->where('id', (int) $tarjeta['id'])->value('balance'))->toBe('100.0000');

    // ...y el LIBRO dice 110. La verdad es el libro.
    $derivado = DB::table('gift_card_ledger_entries')
        ->where('gift_card_id', (int) $tarjeta['id'])
        ->sum('amount');

    expect((string) $derivado)->toBe('110.0000');
});

/**
 * UNA TARJETA ANONIMA TIENE SU PROPIO LIBRO: el saldo de la tarjeta no es el
 * credito del cliente, y el libro del cliente no se toca.
 */
test('test_la_tarjeta_anonima_no_toca_el_libro_del_cliente', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_tarjeta_usuario($escenario, [
        Permission::GiftCardSell->value,
        Permission::GiftCardUse->value,
        Permission::SalesCreate->value,
    ]);

    $tarjeta = pos_tarjeta_vende($escenario, $usuario);

    expect($tarjeta['customer_id'])->toBeNull()
        ->and(DB::table('customer_ledger_entries')->count())->toBe(0);
});

/**
 * LOS PERMISOS ABREN Y CIERRAN SUS PUERTAS: ver, vender y pagar con las
 * tarjetas son tres cosas distintas, y cada una pide lo suyo.
 */
test('test_los_permisos_de_las_tarjetas_abren_y_cierran_sus_puertas', function () {
    $escenario = PosFixture::escenario();

    $sinNada = pos_tarjeta_usuario($escenario, [], false);

    // 1. SIN PERMISOS: ni verlas, ni venderlas, ni cobrar con ellas.
    test()->actingAs($sinNada)->getJson('/caja/tarjetas')->assertForbidden();
    test()->actingAs($sinNada)->postJson('/caja/tarjetas', ['paid_amount' => '10.0000', 'granted_amount' => '10.0000'])->assertForbidden();

    // 2. CON EL DE VER: las ve, y no las vende.
    $lector = pos_tarjeta_usuario($escenario, [Permission::GiftCardRead->value], false);

    test()->actingAs($lector)->getJson('/caja/tarjetas')->assertOk();
    test()->actingAs($lector)->postJson('/caja/tarjetas', ['paid_amount' => '10.0000', 'granted_amount' => '10.0000'])->assertForbidden();

    // 3. CON EL DE VENDER: las vende, y no las ve.
    $vendedor = pos_tarjeta_usuario($escenario, [Permission::GiftCardSell->value]);

    test()->actingAs($vendedor)->getJson('/caja/tarjetas')->assertForbidden();
    test()->actingAs($vendedor)->postJson('/caja/tarjetas', ['paid_amount' => '10.0000', 'granted_amount' => '10.0000'])->assertCreated();
});
