<?php

use App\Domain\Exceptions\DomainException;
use App\Domain\GiftCard\GiftCardCampaignInput;
use App\Domain\GiftCard\GiftCardCampaignSellInput;
use App\Domain\GiftCard\GiftCardCampaignService;
use App\Domain\GiftCard\GiftCardSellInput;
use App\Domain\GiftCard\GiftCardService;
use App\Support\Pos\PosContext;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;

/**
 * La CAMPANA de tarjetas: el lote declarado, las tarjetas que emite y el que
 * se sigue.
 *
 * Reglas que fija (y que el BORDE no puede decidir):
 *
 *  - UNA CAMPANA ES UN LOTE DECLARADO: la tienda declara su nombre, cuantas
 *    tarjetas, el saldo que concede cada una, la caducidad y la categoria donde
 *    se carga su promocion. Y la campana EMITE las tarjetas: un codigo por
 *    tarjeta, en el libro de cada una, como `issued`.
 *  - EMITIR UNA TARJETA NO ES VENDERLA: al emitir no entra dinero y no nace
 *    ningun pasivo. La tarjeta nace con lo pagado a cero y su `value` a cero,
 *    y su estado dice que todavia no se vendio (así no se puede usar como
 *    forma de pago).
 *  - VENDER UNA TARJETA DE CAMPANA ES LA VENTA DE LA F3-34: el efectivo entra,
 *    la promocion es un gasto y el pasivo nace. Pero la promocion se carga en
 *    la categoria que DECLARA LA CAMPANA, no en la constante global.
 *  - EL LIBRO SE LEE CON SUMAS: el saldo es la suma de los importes de los
 *    movimientos, lo pagado es la suma de lo pagado y la promocion la suma de
 *    las promociones. Asi da igual si la emision y la venta son un movimiento
 *    o dos (la campana necesita dos).
 *  - LA CAMPANA SE SIGUE: cuantas se vendieron, cuanto dinero entro, cuanta
 *    promocion costo y cuantas quedan.
 *  - UNA TARJETA NO SE VENDE DOS VECES: el libro lo dice.
 */
beforeEach(function () {
    // La CAJA DEL DIA ABIERTA: vender una tarjeta de campana mete dinero en el
    // cajon, y una caja que no esta abierta no tiene un saldo que mover. Y al
    // EMITIR no hace falta: emitir no es vender.
    $this->escenario = PosFixture::escenario();
    $this->storeId = (int) $this->escenario['store_id'];

    PosFixture::usuario($this->storeId);

    $contexto = new PosContext(DB::connection(), null);

    $this->businessDate = $contexto->businessDateOf($this->storeId);
    $this->issuedAt = $contexto->issuedAt();
    $this->accounts = $contexto->accounts();
});

/**
 * La CATEGORIA de promocion de la campana: la que NO es la global.
 *
 * Y POR QUE OTRA: la regla que se comprueba es que la promocion se carga en
 * la categoria que DECLARA LA CAMPANA y no en la constante global. Con la
 * misma categoria las dos cargas se mezclarian y la prueba no probaria nada.
 */
function campana_categoria_de_promocion(): int
{
    $id = DB::table('expense_categories')
        ->where('code', 'GASTO-ADMIN')
        ->value('id');

    expect($id)->not->toBeNull();

    return (int) $id;
}

/**
 * El SALDO de una cuenta: los debitos menos los creditos.
 */
function campana_saldo(string $cuenta): string
{
    $movimientos = DB::table('ledger_lines')
        ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
        ->where('ledger_lines.account_code', $cuenta)
        ->selectRaw('COALESCE(SUM(ledger_lines.debit), 0) as debe, COALESCE(SUM(ledger_lines.credit), 0) as haber')
        ->first();

    return bcsub((string) $movimientos->debe, (string) $movimientos->haber, 4);
}

/**
 * La CAJA del dia: el saldo EN CURSO de la cuenta de efectivo.
 */
function campana_caja(int $storeId, string $businessDate): string
{
    $cuenta = DB::table('store_accounts')
        ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
        ->where('store_accounts.store_id', $storeId)
        ->where('store_accounts.role', 'cash')
        ->value('accounts.code');

    $movimientos = DB::table('ledger_lines')
        ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.ledger_entry_id')
        ->where('ledger_entries.store_id', $storeId)
        ->where('ledger_entries.business_date', $businessDate)
        ->where('ledger_lines.account_code', $cuenta)
        ->selectRaw('COALESCE(SUM(ledger_lines.debit), 0) as debe, COALESCE(SUM(ledger_lines.credit), 0) as haber')
        ->first();

    return bcsub((string) $movimientos->debe, (string) $movimientos->haber, 4);
}

/**
 * El PASIVO de las tarjetas de la tienda.
 */
function campana_pasivo(int $storeId): string
{
    return (string) DB::table('store_accounts')
        ->join('accounts', 'accounts.id', '=', 'store_accounts.account_id')
        ->where('store_accounts.store_id', $storeId)
        ->where('store_accounts.role', 'gift_card_liability')
        ->value('accounts.code');
}

/**
 * Los MOVIMIENTOS del libro de una tarjeta, en orden.
 *
 * @return list<array<string, string>>
 */
function campana_movimientos(int $cardId): array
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
 * UNA CAMPANA DECLARADA EMITE SUS TARJETAS: un codigo por tarjeta, en el
 * libro de cada una, como `issued`.
 */
test('test_una_campana_declarada_emite_sus_tarjetas_con_un_codigo_por_tarjeta_en_su_libro', function () {
    $servicio = new GiftCardCampaignService(DB::connection());

    $campana = $servicio->declare(new GiftCardCampaignInput(
        storeId: $this->storeId,
        name: 'Navidad 2026',
        cardCount: 100,
        grantedAmount: '100.0000',
        expiresAt: '2027-01-15',
        promotionCategoryId: campana_categoria_de_promocion(),
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
    ));

    // 1. LA CAMPANA: su nombre, cuantas tarjetas, el saldo que concede cada
    //    una, la caducidad y la categoria de su promocion.
    expect($campana['name'])->toBe('Navidad 2026')
        ->and($campana['card_count'])->toBe(100)
        ->and($campana['granted_amount'])->toBe('100.0000')
        ->and($campana['expires_at'])->toBe('2027-01-15')
        ->and($campana['promotion_category']['code'])->toBe('GASTO-ADMIN');

    // 2. LOS CODIGOS: uno por tarjeta, y NINGUNO repetido.
    $codigos = $campana['codes'];

    expect($codigos)->toHaveCount(100)
        ->and(array_unique($codigos))->toHaveCount(100)
        ->and($codigos[0])->toStartWith('GC-');

    // 3. Y EL LIBRO de cada una: su movimiento `issued`.
    $tarjetas = DB::table('gift_cards')->where('campaign_id', (int) $campana['id'])->get();

    expect($tarjetas)->toHaveCount(100);

    $movimientos = DB::table('gift_card_ledger_entries')
        ->whereIn('gift_card_id', $tarjetas->pluck('id')->all())
        ->get();

    expect($movimientos)->toHaveCount(100)
        ->and($movimientos->pluck('type')->unique()->all())->toBe(['issued']);
});

/**
 * EMITIR UNA TARJETA NO ES VENDERLA: no entra dinero, no nace ningun pasivo,
 * y la tarjeta dice que todavia no se vendio.
 */
test('test_emitir_una_tarjeta_no_es_venderla_no_entra_dinero_no_nace_pasivo_y_la_tarjeta_dice_que_no_se_vendio', function () {
    $servicio = new GiftCardCampaignService(DB::connection());

    $campana = $servicio->declare(new GiftCardCampaignInput(
        storeId: $this->storeId,
        name: 'Navidad 2026',
        cardCount: 10,
        grantedAmount: '100.0000',
        expiresAt: '2027-01-15',
        promotionCategoryId: campana_categoria_de_promocion(),
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
    ));

    // 1. LA CAJA: no se mueve. Emitir no es vender.
    expect(campana_caja($this->storeId, $this->businessDate->format('Y-m-d')))->toBe('0.0000');

    // 2. EL PASIVO: no nace.
    expect(campana_saldo(campana_pasivo($this->storeId)))->toBe('0.0000');

    // 3. Y NO HAY ASIENTO: la emision no es una venta.
    expect(DB::table('ledger_entries')->where('reference_type', 'gift_card')->count())->toBe(0);

    // 4. Y LA TARJETA: lo pagado a cero, su valor a cero, y su estado dice
    //    que todavia no se vendio.
    $tarjeta = DB::table('gift_cards')->where('campaign_id', (int) $campana['id'])->first();

    expect((string) $tarjeta->value)->toBe('0.0000')
        ->and((string) $tarjeta->balance)->toBe('0.0000')
        ->and((string) $tarjeta->status)->toBe('issued');
});

/**
 * VENDER UNA TARJETA DE CAMPANA ES LA VENTA DE LA F3-34: el efectivo entra, la
 * promocion es un gasto y el pasivo nace. Pero la promocion se carga en la
 * categoria que DECLARA LA CAMPANA, no en la constante global.
 */
test('test_vender_una_tarjeta_de_campana_mete_el_dinero_en_la_caja_y_carga_la_promocion_en_la_categoria_de_la_campana', function () {
    $servicio = new GiftCardCampaignService(DB::connection());

    $campana = $servicio->declare(new GiftCardCampaignInput(
        storeId: $this->storeId,
        name: 'Navidad 2026',
        cardCount: 10,
        grantedAmount: '100.0000',
        expiresAt: '2027-01-15',
        promotionCategoryId: campana_categoria_de_promocion(),
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
    ));

    $vendida = $servicio->sell(new GiftCardCampaignSellInput(
        storeId: $this->storeId,
        cardNo: $campana['codes'][0],
        paidAmount: '80.0000',
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
        accounts: $this->accounts,
    ));

    // 1. LA CAJA: lo que paga el cliente.
    expect(campana_caja($this->storeId, $this->businessDate->format('Y-m-d')))->toBe('80.0000');

    // 2. LA PROMOCION: en la cuenta que declara la CATEGORIA DE LA CAMPANA
    //    (5110000), y NO en la de la categoria global (5120000).
    expect(campana_saldo('5110000'))->toBe('20.0000')
        ->and(campana_saldo('5120000'))->toBe('0.0000');

    // 3. EL PASIVO: nace con lo que la tarjeta concede.
    expect(campana_saldo(campana_pasivo($this->storeId)))->toBe('-100.0000');

    // 4. Y EL LIBRO: el movimiento de la venta, con lo pagado y la promocion.
    expect(campana_movimientos((int) $vendida['id']))->toBe([
        [
            'type' => 'issued',
            'amount' => '0.0000',
            'paid_amount' => '0.0000',
            'promotion_amount' => '0.0000',
            'balance_after' => '0.0000',
        ],
        [
            'type' => 'sold',
            'amount' => '100.0000',
            'paid_amount' => '80.0000',
            'promotion_amount' => '20.0000',
            'balance_after' => '100.0000',
        ],
    ]);

    // 5. Y LA TARJETA: ya vendida, con su saldo y su valor.
    expect((string) $vendida['status'])->toBe('active')
        ->and((string) $vendida['value'])->toBe('80.0000')
        ->and((string) $vendida['balance'])->toBe('100.0000');
});

/**
 * UNA TARJETA NO SE VENDE DOS VECES: el libro lo dice.
 */
test('test_una_tarjeta_de_campana_no_se_vende_dos_veces', function () {
    $servicio = new GiftCardCampaignService(DB::connection());

    $campana = $servicio->declare(new GiftCardCampaignInput(
        storeId: $this->storeId,
        name: 'Navidad 2026',
        cardCount: 10,
        grantedAmount: '100.0000',
        expiresAt: '2027-01-15',
        promotionCategoryId: campana_categoria_de_promocion(),
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
    ));

    $codigo = $campana['codes'][0];

    $servicio->sell(new GiftCardCampaignSellInput(
        storeId: $this->storeId,
        cardNo: $codigo,
        paidAmount: '80.0000',
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
        accounts: $this->accounts,
    ));

    // La SEGUNDA VENTA se rechaza: la tarjeta ya tiene su movimiento de venta.
    expect(fn () => $servicio->sell(new GiftCardCampaignSellInput(
        storeId: $this->storeId,
        cardNo: $codigo,
        paidAmount: '80.0000',
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
        accounts: $this->accounts,
    )))->toThrow(DomainException::class, 'domain.gift_card.ya_vendida');

    // Y EL LIBRO TIENE UN SOLO MOVIMIENTO DE VENTA: la caja no cobro dos veces.
    $movimientos = DB::table('gift_card_ledger_entries')
        ->where('type', 'sold')
        ->whereIn('gift_card_id', DB::table('gift_cards')->where('campaign_id', (int) $campana['id'])->pluck('id')->all())
        ->count();

    expect($movimientos)->toBe(1)
        ->and(campana_caja($this->storeId, $this->businessDate->format('Y-m-d')))->toBe('80.0000');
});

/**
 * EL LIBRO SE LEE CON SUMAS: el saldo es la suma de los importes de los
 * movimientos, lo pagado es la suma de lo pagado y la promocion la suma de las
 * promociones. Asi da igual si la emision y la venta son un movimiento o dos.
 */
test('test_el_libro_se_lee_con_sumas_y_una_tarjeta_de_campana_da_las_mismas_sumas_que_una_vendida_en_el_mostrador', function () {
    // 1. LA TARJETA DEL MOSTRADOR (la de la F3-34): la emision y la venta son
    //    UN movimiento.
    $mostrador = new GiftCardService(DB::connection());

    $directa = $mostrador->sell(new GiftCardSellInput(
        storeId: $this->storeId,
        customerId: null,
        paidAmount: '80.0000',
        grantedAmount: '100.0000',
        expiresAt: null,
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
        accounts: $this->accounts,
    ));

    // 2. LA TARJETA DE CAMPANA: la emision y la venta son DOS movimientos.
    $servicio = new GiftCardCampaignService(DB::connection());

    $campana = $servicio->declare(new GiftCardCampaignInput(
        storeId: $this->storeId,
        name: 'Navidad 2026',
        cardCount: 10,
        grantedAmount: '100.0000',
        expiresAt: '2027-01-15',
        promotionCategoryId: campana_categoria_de_promocion(),
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
    ));

    $deCampana = $servicio->sell(new GiftCardCampaignSellInput(
        storeId: $this->storeId,
        cardNo: $campana['codes'][0],
        paidAmount: '80.0000',
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
        accounts: $this->accounts,
    ));

    // 3. LA SUMA de cada libro.
    $suma = static function (int $cardId): array {
        $movimientos = DB::table('gift_card_ledger_entries')->where('gift_card_id', $cardId)->get();

        $saldo = '0.0000';
        $pagado = '0.0000';
        $promocion = '0.0000';

        foreach ($movimientos as $movimiento) {
            $saldo = bcadd($saldo, (string) $movimiento->amount, 4);
            $pagado = bcadd($pagado, (string) $movimiento->paid_amount, 4);
            $promocion = bcadd($promocion, (string) $movimiento->promotion_amount, 4);
        }

        return ['saldo' => $saldo, 'pagado' => $pagado, 'promocion' => $promocion];
    };

    // 4. Y LAS SUMAS SON LAS MISMAS: un movimiento o dos, lo mismo.
    expect(campana_movimientos((int) $directa['id']))->toHaveCount(1)
        ->and(campana_movimientos((int) $deCampana['id']))->toHaveCount(2)
        ->and($suma((int) $deCampana['id']))->toBe($suma((int) $directa['id']))
        ->and($suma((int) $directa['id']))->toBe([
            'saldo' => '100.0000',
            'pagado' => '80.0000',
            'promocion' => '20.0000',
        ]);
});

/**
 * LA CAMPANA SE SIGUE: cuantas se vendieron, cuanto dinero entro, cuanta
 * promocion costo y cuantas quedan.
 */
test('test_la_campana_se_sigue_cuantas_se_vendieron_cuanto_dinero_entro_cuanta_promocion_costo_y_cuantas_quedan', function () {
    $servicio = new GiftCardCampaignService(DB::connection());

    $campana = $servicio->declare(new GiftCardCampaignInput(
        storeId: $this->storeId,
        name: 'Navidad 2026',
        cardCount: 100,
        grantedAmount: '100.0000',
        expiresAt: '2027-01-15',
        promotionCategoryId: campana_categoria_de_promocion(),
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
    ));

    // 1. UNA VENTA: la campana ya tiene una tarjeta vendida.
    $servicio->sell(new GiftCardCampaignSellInput(
        storeId: $this->storeId,
        cardNo: $campana['codes'][0],
        paidAmount: '80.0000',
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
        accounts: $this->accounts,
    ));

    $seguimiento = $servicio->progress((int) $campana['id']);

    // 2. CUANTAS SE VENDIERON, CUANTO DINERO ENTRO, CUANTA PROMOCION COSTO Y
    //    CUANTAS QUEDAN.
    expect($seguimiento['cards'])->toBe(100)
        ->and($seguimiento['sold'])->toBe(1)
        ->and($seguimiento['pending'])->toBe(99)
        ->and($seguimiento['money_in'])->toBe('80.0000')
        ->and($seguimiento['promotion'])->toBe('20.0000');
});

/**
 * LO QUE LA CAMPANA DECLARA SE CUMPLE: el saldo concedido es positivo, la
 * caducidad es posterior al dia de la TIENDA, y la categoria de la promocion
 * tiene que existir y decir donde se carga.
 */
test('test_lo_que_la_campana_declara_se_cumple_o_el_dominio_lo_dice', function () {
    $servicio = new GiftCardCampaignService(DB::connection());

    $ayer = $this->businessDate->modify('-1 day')->format('Y-m-d');

    // 1. EL SALDO CONCEDIDO TIENE QUE SER POSITIVO.
    expect(fn () => $servicio->declare(new GiftCardCampaignInput(
        storeId: $this->storeId,
        name: 'Navidad 2026',
        cardCount: 10,
        grantedAmount: '0.0000',
        expiresAt: '2027-01-15',
        promotionCategoryId: campana_categoria_de_promocion(),
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
    )))->toThrow(DomainException::class, 'domain.gift_card.campana_saldo_no_positivo');

    // 2. LA CADUCIDAD ES POSTERIOR AL DIA DE LA TIENDA (no al del servidor).
    expect(fn () => $servicio->declare(new GiftCardCampaignInput(
        storeId: $this->storeId,
        name: 'Navidad 2026',
        cardCount: 10,
        grantedAmount: '100.0000',
        expiresAt: $ayer,
        promotionCategoryId: campana_categoria_de_promocion(),
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
    )))->toThrow(DomainException::class, 'domain.gift_card.campana_caducidad_invalida');

    // 3. LA CATEGORIA DE LA PROMOCION TIENE QUE EXISTIR Y DECIR DONDE SE
    //    CARGA: si no la hay, el dominio lo dice.
    expect(fn () => $servicio->declare(new GiftCardCampaignInput(
        storeId: $this->storeId,
        name: 'Navidad 2026',
        cardCount: 10,
        grantedAmount: '100.0000',
        expiresAt: '2027-01-15',
        promotionCategoryId: 999999,
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
    )))->toThrow(DomainException::class, 'domain.gift_card.campana_categoria_invalida');

    // 4. Y UNA CAMPANA SIN NOMBRE NO ES UNA CAMPANA.
    expect(fn () => $servicio->declare(new GiftCardCampaignInput(
        storeId: $this->storeId,
        name: '   ',
        cardCount: 10,
        grantedAmount: '100.0000',
        expiresAt: '2027-01-15',
        promotionCategoryId: campana_categoria_de_promocion(),
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
    )))->toThrow(DomainException::class, 'domain.gift_card.campana_sin_nombre');

    // 5. Y UNA CAMPANA SIN TARJETAS NO ES UN LOTE.
    expect(fn () => $servicio->declare(new GiftCardCampaignInput(
        storeId: $this->storeId,
        name: 'Navidad 2026',
        cardCount: 0,
        grantedAmount: '100.0000',
        expiresAt: '2027-01-15',
        promotionCategoryId: campana_categoria_de_promocion(),
        businessDate: $this->businessDate,
        issuedAt: $this->issuedAt,
    )))->toThrow(DomainException::class, 'domain.gift_card.campana_sin_tarjetas');
});
