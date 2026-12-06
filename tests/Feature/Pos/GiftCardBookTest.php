<?php

use App\Domain\GiftCard\GiftCardPaymentInput;
use App\Domain\GiftCard\GiftCardSellInput;
use App\Domain\GiftCard\GiftCardService;
use App\Domain\GiftCard\GiftCardTopUpInput;
use App\Support\Pos\PosContext;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;

/**
 * El LIBRO de la tarjeta de regalo: su verdad, su pasivo y su dinero.
 *
 * Reglas que fija (y que el BORDE no puede decidir):
 *
 *  - EL SALDO DE LA TARJETA ES LA SUMA DE SUS MOVIMIENTOS: `gift_cards.balance`
 *    es un CACHE, y el libro (`gift_card_ledger_entries`) es la verdad.
 *  - EL SIGNO VA EN EL IMPORTE: la emision y la recarga CONCEDEN valor (en
 *    positivo), y el gasto y la cancelacion lo EXIGEN (en negativo).
 *  - VENDER UNA TARJETA ES UNA VENTA: el DEBE del asiento es de la caja, y el
 *    HABER es del pasivo de las tarjetas (lo que la tienda concede).
 *  - LA PROMOCION (lo concedido menos lo pagado) es un GASTO de marketing, y
 *    NO un descuento: el pasivo cuadra con el efectivo mas el gasto.
 *  - UNA TARJETA NO SE BORRA: se cancela, y el destino de su saldo queda
 *    escrito en el libro y en el asiento.
 */

/**
 * El CONTEXTO de la tienda: su plan de cuentas y su fecha de negocio.
 *
 * @param  array<string, int>  $escenario
 */
function pos_libro_contexto(array $escenario): array
{
    // La caja del dia ABIERTA: vender una tarjeta mete dinero en el cajon, y
    // una caja que no esta abierta no tiene un saldo que mover.
    PosFixture::usuario((int) $escenario['store_id']);

    $contexto = new PosContext(DB::connection(), null);

    return [
        'storeId' => (int) $escenario['store_id'],
        'businessDate' => $contexto->businessDateOf((int) $escenario['store_id']),
        'issuedAt' => $contexto->issuedAt(),
        'accounts' => $contexto->accounts(),
    ];
}

/**
 * El LIBRO de una tarjeta, en orden.
 *
 * @return list<array<string, mixed>>
 */
function pos_libro_movimientos(int $cardId): array
{
    return DB::table('gift_card_ledger_entries')
        ->where('gift_card_id', $cardId)
        ->orderBy('id')
        ->get()
        ->map(static fn ($movimiento): array => [
            'type' => (string) $movimiento->type,
            'amount' => (string) $movimiento->amount,
            'paid_amount' => (string) $movimiento->paid_amount,
            'promotion_amount' => (string) $movimiento->promotion_amount,
            'balance_after' => (string) $movimiento->balance_after,
        ])
        ->all();
}

/**
 * El SALDO de una cuenta: los debitos menos los creditos.
 */
function pos_libro_saldo(string $cuenta): string
{
    $movimientos = DB::table('ledger_lines')
        ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
        ->where('ledger_lines.account_code', $cuenta)
        ->selectRaw('COALESCE(SUM(ledger_lines.debit), 0) as debe, COALESCE(SUM(ledger_lines.credit), 0) as haber')
        ->first();

    return bcsub((string) $movimientos->debe, (string) $movimientos->haber, 4);
}

/**
 * EL SALDO DE LA TARJETA SE DERIVA DE SU LIBRO, y el cache lo sigue.
 */
test('test_el_saldo_de_la_tarjeta_es_la_suma_de_sus_movimientos_y_el_cache_lo_sigue', function () {
    $escenario = PosFixture::escenario();
    $contexto = pos_libro_contexto($escenario);
    $tarjetas = new GiftCardService(DB::connection());

    $emitida = $tarjetas->sell(new GiftCardSellInput(
        storeId: $contexto['storeId'],
        customerId: null,
        paidAmount: '80.0000',
        grantedAmount: '100.0000',
        expiresAt: null,
        businessDate: $contexto['businessDate'],
        issuedAt: $contexto['issuedAt'],
        accounts: $contexto['accounts'],
    ));

    // 1. EL LIBRO: la emision concede el valor, con su saldo derivado.
    expect(pos_libro_movimientos((int) $emitida['id']))->toBe([
        [
            'type' => 'issued',
            'amount' => '100.0000',
            'paid_amount' => '80.0000',
            'promotion_amount' => '20.0000',
            'balance_after' => '100.0000',
        ],
    ]);

    // 2. LA RECARGA: mas valor, y el saldo derivado sube.
    $tarjetas->topUp(new GiftCardTopUpInput(
        storeId: $contexto['storeId'],
        cardNo: $emitida['card_no'],
        paidAmount: '50.0000',
        grantedAmount: '50.0000',
        businessDate: $contexto['businessDate'],
        issuedAt: $contexto['issuedAt'],
        accounts: $contexto['accounts'],
    ));

    // 3. EL GASTO: el saldo baja, y el signo lo pone el tipo.
    $tarjetas->apply(new GiftCardPaymentInput(
        storeId: $contexto['storeId'],
        cardNo: $emitida['card_no'],
        amount: '58.0000',
        businessDate: $contexto['businessDate'],
    ));

    expect(pos_libro_movimientos((int) $emitida['id']))->toBe([
        [
            'type' => 'issued',
            'amount' => '100.0000',
            'paid_amount' => '80.0000',
            'promotion_amount' => '20.0000',
            'balance_after' => '100.0000',
        ],
        [
            'type' => 'topup',
            'amount' => '50.0000',
            'paid_amount' => '50.0000',
            'promotion_amount' => '0.0000',
            'balance_after' => '150.0000',
        ],
        [
            'type' => 'spent',
            'amount' => '-58.0000',
            'paid_amount' => '0.0000',
            'promotion_amount' => '0.0000',
            'balance_after' => '92.0000',
        ],
    ]);

    // 4. Y EL CACHE: el saldo derivado, y lo pagado.
    expect((string) DB::table('gift_cards')->where('id', (int) $emitida['id'])->value('balance'))->toBe('92.0000')
        ->and((string) DB::table('gift_cards')->where('id', (int) $emitida['id'])->value('value'))->toBe('130.0000')
        ->and($tarjetas->balance((int) $emitida['id']))->toBe('92.0000')
        ->and($tarjetas->paid((int) $emitida['id']))->toBe('130.0000');
});

/**
 * VENDER UNA TARJETA ES UNA VENTA: el dinero entra en la caja y la tienda
 * queda debiendo el valor concedido.
 */
test('test_vender_una_tarjeta_es_una_venta_el_dinero_entra_en_la_caja_y_nace_el_pasivo', function () {
    $escenario = PosFixture::escenario();
    $contexto = pos_libro_contexto($escenario);
    $tarjetas = new GiftCardService(DB::connection());

    $tarjetas->sell(new GiftCardSellInput(
        storeId: $contexto['storeId'],
        customerId: null,
        paidAmount: '80.0000',
        grantedAmount: '100.0000',
        expiresAt: null,
        businessDate: $contexto['businessDate'],
        issuedAt: $contexto['issuedAt'],
        accounts: $contexto['accounts'],
    ));

    $caja = (string) DB::table('store_accounts')
        ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
        ->where('store_accounts.store_id', $contexto['storeId'])
        ->where('store_accounts.role', 'cash')
        ->value('accounts.code');

    $pasivo = (string) DB::table('store_accounts')
        ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
        ->where('store_accounts.store_id', $contexto['storeId'])
        ->where('store_accounts.role', 'gift_card_liability')
        ->value('accounts.code');

    // 1. LA CAJA: lo que paga el cliente, y nada mas.
    expect(pos_libro_saldo($caja))->toBe('80.0000');

    // 2. EL PASAIVO: lo que la tienda concede (mas de lo que ha cobrado).
    expect(pos_libro_saldo($pasivo))->toBe('-100.0000');

    // 3. Y LA PROMOCION: un GASTO de marketing (no un descuento del ingreso).
    $marketing = (string) DB::table('expense_categories')
        ->where('code', GiftCardService::CATEGORIA_DE_PROMOCION)
        ->value('account_code');

    expect(pos_libro_saldo($marketing))->toBe('20.0000')
        ->and(pos_libro_saldo('4010000'))->toBe('0.0000');
});

/**
 * UNA TARJETA NO SE BORRA: SE CANCELA, y el destino de su saldo queda
 * ESCRITO.
 */
test('test_una_tarjeta_cancelada_no_se_borra_y_el_destino_de_su_saldo_queda_escrito', function () {
    $escenario = PosFixture::escenario();
    $contexto = pos_libro_contexto($escenario);
    $tarjetas = new GiftCardService(DB::connection());

    $emitida = $tarjetas->sell(new GiftCardSellInput(
        storeId: $contexto['storeId'],
        customerId: null,
        paidAmount: '40.0000',
        grantedAmount: '40.0000',
        expiresAt: null,
        businessDate: $contexto['businessDate'],
        issuedAt: $contexto['issuedAt'],
        accounts: $contexto['accounts'],
    ));

    $tarjetas->cancel(new App\Domain\GiftCard\GiftCardCancelInput(
        storeId: $contexto['storeId'],
        cardNo: $emitida['card_no'],
        reason: 'La tarjeta se perdio',
        businessDate: $contexto['businessDate'],
        issuedAt: $contexto['issuedAt'],
        accounts: $contexto['accounts'],
    ));

    // 1. LA TARJETA SIGUE VIVA: cancelada, con su libro.
    expect(DB::table('gift_cards')->where('id', (int) $emitida['id'])->count())->toBe(1)
        ->and((string) DB::table('gift_cards')->where('id', (int) $emitida['id'])->value('status'))->toBe('cancelled');

    // 2. EL LIBRO: el movimiento de la cancelacion, con su motivo.
    $movimientos = DB::table('gift_card_ledger_entries')
        ->where('gift_card_id', (int) $emitida['id'])
        ->orderBy('id')
        ->get();

    expect($movimientos)->toHaveCount(2)
        ->and((string) $movimientos[1]->type)->toBe('cancelled')
        ->and((string) $movimientos[1]->amount)->toBe('-40.0000')
        ->and((string) $movimientos[1]->balance_after)->toBe('0.0000')
        ->and((string) $movimientos[1]->reason)->toBe('La tarjeta se perdio');

    // 3. Y EL ASIENTO: el pasivo se extingue y aparece el ingreso de la
    //    rotura. UN solo movimiento, y las recargas NO se borran.
    $pasivo = (string) DB::table('store_accounts')
        ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
        ->where('store_accounts.store_id', $contexto['storeId'])
        ->where('store_accounts.role', 'gift_card_liability')
        ->value('accounts.code');

    expect(pos_libro_saldo($pasivo))->toBe('0.0000')
        ->and(pos_libro_saldo('4010000'))->toBe('-40.0000');
});
