<?php

use App\Domain\Auth\Enums\Permission;
use App\Models\User;
use App\Support\Pos\PosContext;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;
use Tests\Support\Code39Decoder;

/**
 * EL PAPEL DEL SALDO DE LA TARJETA: el documento que el cliente se lleva y
 * que le enseña a quien la lleva cuanto vale.
 *
 * Reglas que fija (y que el BORDE no puede decidir):
 *
 *  - EL SALDO DEL PAPEL ES LA SUMA DE SU LIBRO: el papel dice lo que suman
 *    los movimientos de la tarjeta (`gift_card_ledger_entries`), y no el
 *    cache (`gift_cards.balance`), que puede desfasarse.
 *  - EL PAPEL ES UNA FOTOGRAFIA, NO UN PAPEL QUE PAGA: dice el saldo A LA
 *    FECHA DEL DIA DE LA TIENDA (el dia de la tienda, no el del servidor), y
 *    NO MUЕVE el saldo: solo lo mueve el codigo de la tarjeta.
 *  - LA TARJETA ANONIMA NO DICE DE QUIEN ES: una tarjeta sin cliente no
 *    nombra a nadie en el papel, y una tarjeta con cliente dice de quien es.
 *  - EL CAJERO PUEDE ESCANEARLA: el papel lleva el codigo en grande y con
 *    codigo de barras, y lo que sale del codigo de barras es el numero que
 *    acepta el mostrador.
 *  - EL PAPEL NO PARECE UN COMPROBANTE FISCAL: la venta de una tarjeta no
 *    emite comprobante fiscal, y el papel no lleva serie, ni numero fiscal,
 *    ni QR fiscal, ni entra en la bandeja de impresion.
 *  - EL PAPEL SE IMPRIME DESDE LA CAJA: es una vista y una ruta (como la hoja
 *    de codigos de la campana y el documento de la cotizacion), y abre con
 *    el permiso de VER las tarjetas (`gift_card.read`), sin permiso nuevo.
 *
 * El escenario es el de DEMOSTRACION del repo (`PosFixture`): la tienda
 * sembrada, su plan de cuentas (con el pasivo de las tarjetas), sus categorias
 * de gasto (con la de la promocion) y su zona horaria (la de Caracas, que no
 * es la del servidor).
 */

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * Y LA CAJA DEL DIA ABIERTA: vender una tarjeta mete dinero en el cajon, y
 * una caja que no esta abierta no tiene un saldo que mover. Y SOLO UNA: la
 * caja del dia es una por tienda y fecha de negocio, y dos personas no
 * pueden abrir la misma.
 *
 * @param  list<string>  $permisos
 */
function papel_usuario(array $escenario, array $permisos, bool $conCaja = true): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('papel-de-tarjeta-'.(++$contador), $permisos);

    return $conCaja
        ? PermissionFixture::usuarioConCaja($rol, (int) $escenario['store_id'])
        : PermissionFixture::usuario($rol, (int) $escenario['store_id']);
}

/**
 * VENDE una tarjeta por el BORDE, y devuelve lo que el servidor contesta.
 *
 * @param  array<string, int>  $escenario
 * @return array<string, mixed>
 */
function papel_vende(array $escenario, User $usuario, string $pagado = '80.0000', string $concedido = '100.0000', ?int $cliente = null): array
{
    $respuesta = test()->actingAs($usuario)->postJson('/caja/tarjetas', [
        'paid_amount' => $pagado,
        'granted_amount' => $concedido,
        'customer_id' => $cliente,
    ]);

    $respuesta->assertCreated();

    return $respuesta->json();
}

/**
 * IMPRIME el papel de una tarjeta y devuelve su HTML.
 */
function papel_imprime(User $usuario, string $cardNo): string
{
    $papel = test()->actingAs($usuario)->get('/caja/tarjetas/'.$cardNo.'/papel');

    $papel->assertOk();

    return $papel->getContent();
}

/**
 * El DATO de un campo del papel (el que dice `data-field`).
 */
function papel_dato(string $html, string $campo): ?string
{
    $dom = new DOMDocument;

    $anteriores = libxml_use_internal_errors(true);

    $dom->loadHTML($html);

    libxml_clear_errors();
    libxml_use_internal_errors($anteriores);

    $xpath = new DOMXPath($dom);

    $nodos = $xpath->query('//*[@data-field="'.$campo.'"]');

    if ($nodos === false || $nodos->length === 0) {
        return null;
    }

    $nodo = $nodos->item(0);

    if (! $nodo instanceof DOMElement) {
        return null;
    }

    return trim($nodo->textContent);
}

/**
 * Los MOVIMIENTOS del libro que el papel enseña.
 *
 * @return list<array{tipo: string, fecha: string, importe: string, saldo: string}>
 */
function papel_movimientos(string $html): array
{
    $dom = new DOMDocument;

    $anteriores = libxml_use_internal_errors(true);

    $dom->loadHTML($html);

    libxml_clear_errors();
    libxml_use_internal_errors($anteriores);

    $xpath = new DOMXPath($dom);

    $movimientos = [];

    foreach ($xpath->query('//*[@data-movement]') as $nodo) {
        if (! $nodo instanceof DOMElement) {
            continue;
        }

        $movimientos[] = [
            'tipo' => $nodo->getAttribute('data-movement'),
            'fecha' => $nodo->getAttribute('data-movement-date'),
            'importe' => $nodo->getAttribute('data-movement-amount'),
            'saldo' => $nodo->getAttribute('data-movement-balance'),
        ];
    }

    return $movimientos;
}

/**
 * EL SALDO DEL PAPEL ES LA SUMA DE SU LIBRO: el papel dice lo que suman los
 * movimientos, y no el cache (que puede desfasarse).
 */
test('test_el_papel_de_la_tarjeta_dice_el_saldo_que_es_la_suma_de_su_libro', function () {
    $escenario = PosFixture::escenario();
    $usuario = papel_usuario($escenario, [
        Permission::GiftCardRead->value,
        Permission::GiftCardSell->value,
    ]);

    $tarjeta = papel_vende($escenario, $usuario);

    // Un movimiento escrito FUERA del servicio (una correccion del dato): el
    // CACHE se queda en 100 y el LIBRO ya dice 110.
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

    expect((string) DB::table('gift_cards')->where('id', (int) $tarjeta['id'])->value('balance'))->toBe('100.0000');

    $html = papel_imprime($usuario, (string) $tarjeta['card_no']);

    // 1. EL SALDO: el del LIBRO (110), no el del cache (100).
    expect(papel_dato($html, 'balance'))->toBe('110.0000');

    // 2. Y LO DEMAS: lo concedido (110, que es lo que la tarjeta ha
    //    concedido en su vida), lo pagado y la promocion.
    expect(papel_dato($html, 'granted'))->toBe('110.0000')
        ->and(papel_dato($html, 'paid'))->toBe('90.0000')
        ->and(papel_dato($html, 'promotion'))->toBe('20.0000');
});

/**
 * EL PAPEL ES UNA FOTOGRAFIA: dice el saldo a la fecha del DIA DE LA TIENDA
 * (la de Caracas, que no es la del servidor) y no mueve el saldo.
 */
test('test_el_papel_dice_el_saldo_a_la_fecha_del_dia_de_la_tienda_y_no_lo_mueve', function () {
    // EL RELOJ: las tres de la manana del servidor (UTC) son las once de la
    // noche del dia ANTERIOR en Caracas. El dia de la tienda y el del servidor
    // NO son el mismo dia, y por eso el papel dice el de la tienda.
    //
    // Y EL RELOJ SE MUEVE ANTES DE ABRIR LA CAJA: la caja del dia es la del
    // dia de la tienda, y si se abriera antes de mover el reloj, la caja
    // seria de otro dia y la venta se rechazaria.
    $this->travelTo(now()->setDate(2026, 12, 9)->setTime(3, 0, 0));

    $escenario = PosFixture::escenario();

    $diaDeLaTienda = (new PosContext(DB::connection(), null))
        ->businessDateOf((int) $escenario['store_id'])
        ->format('Y-m-d');

    expect($diaDeLaTienda)->toBe('2026-12-08')
        ->and(now()->format('Y-m-d'))->toBe('2026-12-09');

    $usuario = papel_usuario($escenario, [
        Permission::GiftCardRead->value,
        Permission::GiftCardSell->value,
    ]);

    $tarjeta = papel_vende($escenario, $usuario);

    // Un movimiento de MAÑANA (el dia del servidor): el papel es del dia de
    // la tienda, y ese movimiento todavia no ha pasado.
    DB::table('gift_card_ledger_entries')->insert([
        'gift_card_id' => (int) $tarjeta['id'],
        'store_id' => $escenario['store_id'],
        'type' => 'topup',
        'amount' => '50.0000',
        'paid_amount' => '50.0000',
        'promotion_amount' => '0.0000',
        'balance_after' => '150.0000',
        'entry_date' => '2026-12-09',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $antes = DB::table('gift_card_ledger_entries')->where('gift_card_id', (int) $tarjeta['id'])->count();

    $html = papel_imprime($usuario, (string) $tarjeta['card_no']);

    // 1. EL PAPEL DICE LA FECHA DEL DIA DE LA TIENDA, no la del servidor.
    expect(papel_dato($html, 'as_of'))->toBe('2026-12-08');

    // 2. Y EL SALDO ES EL DE ESE DIA: los 100 de la venta, y no los 150 que
    //    sumaria el libro entero.
    expect(papel_dato($html, 'balance'))->toBe('100.0000');

    // 3. Y EL PAPEL NO MUЕVE EL SALDO: el libro sigue con los mismos
    //    movimientos y el cache sigue igual.
    expect(DB::table('gift_card_ledger_entries')->where('gift_card_id', (int) $tarjeta['id'])->count())->toBe($antes)
        ->and((string) DB::table('gift_cards')->where('id', (int) $tarjeta['id'])->value('balance'))->toBe('100.0000');
});

/**
 * LA TARJETA ANONIMA NO DICE DE QUIEN ES: el papel no nombra a nadie, porque
 * la tienda no lo sabe.
 */
test('test_el_papel_de_una_tarjeta_anonima_no_nombra_a_nadie', function () {
    $escenario = PosFixture::escenario();
    $usuario = papel_usuario($escenario, [
        Permission::GiftCardRead->value,
        Permission::GiftCardSell->value,
    ]);

    $tarjeta = papel_vende($escenario, $usuario);

    $html = papel_imprime($usuario, (string) $tarjeta['card_no']);

    // 1. NO HAY CAMPO DE CLIENTE: el papel no tiene ni la fila.
    expect(papel_dato($html, 'customer'))->toBeNull();

    // 2. Y EL NOMBRE DEL CLIENTE NO APARECE POR NINGUN SITIO del papel.
    $cliente = PermissionFixture::cliente((int) $escenario['store_id']);

    expect($tarjeta['customer_id'])->toBeNull()
        ->and($html)->not->toContain((string) $cliente->name);
});

/**
 * LA TARJETA CON CLIENTE DICE DE QUIEN ES: el papel lo nombra, que es lo que
 * el cliente necesita para reconocerla.
 */
test('test_el_papel_de_una_tarjeta_con_cliente_dice_de_quien_es', function () {
    $escenario = PosFixture::escenario();
    $usuario = papel_usuario($escenario, [
        Permission::GiftCardRead->value,
        Permission::GiftCardSell->value,
    ]);

    $cliente = PermissionFixture::cliente((int) $escenario['store_id']);

    $tarjeta = papel_vende($escenario, $usuario, '80.0000', '100.0000', (int) $cliente->id);

    $html = papel_imprime($usuario, (string) $tarjeta['card_no']);

    expect(papel_dato($html, 'customer'))->toBe((string) $cliente->name);
});

/**
 * UNA TARJETA CADUCADA CONSERVA SU SALDO: el papel lo dice (que ha caducado
 * Y cuanto tiene), porque el saldo no se mueve solo.
 */
test('test_el_papel_de_una_tarjeta_caducada_lo_dice_y_conserva_su_saldo', function () {
    $escenario = PosFixture::escenario();
    $usuario = papel_usuario($escenario, [
        Permission::GiftCardRead->value,
        Permission::GiftCardSell->value,
    ]);

    $tarjeta = papel_vende($escenario, $usuario);

    // La tarjeta CADUCA: la caducidad es una fecha, y una fecha anterior al
    // dia de la tienda.
    $ayer = (new DateTimeImmutable(PosFixture::businessDate($escenario['store_id'])))
        ->modify('-1 day')
        ->format('Y-m-d');

    DB::table('gift_cards')->where('id', (int) $tarjeta['id'])->update([
        'expires_at' => $ayer,
        'updated_at' => now(),
    ]);

    $html = papel_imprime($usuario, (string) $tarjeta['card_no']);

    // 1. EL PAPEL DICE QUE HA CADUCADO.
    expect(papel_dato($html, 'expired'))->not->toBeNull();

    // 2. Y DICE LA CADUCIDAD.
    expect(papel_dato($html, 'expires_at'))->toBe($ayer);

    // 3. Y EL SALDO SIGUE ESTANDO: una tarjeta caducada conserva su saldo
    //    hasta que alguien la cancela.
    expect(papel_dato($html, 'balance'))->toBe('100.0000');
});

/**
 * EL PAPEL NO PARECE UN COMPROBANTE FISCAL: la venta de una tarjeta no emite
 * comprobante, y el papel no lleva serie, ni numero de control, ni QR, ni
 * entra en la bandeja de impresion.
 */
test('test_el_papel_de_la_tarjeta_no_es_un_comprobante_fiscal', function () {
    $escenario = PosFixture::escenario();
    $usuario = papel_usuario($escenario, [
        Permission::GiftCardRead->value,
        Permission::GiftCardSell->value,
    ]);

    $tarjeta = papel_vende($escenario, $usuario);

    $html = papel_imprime($usuario, (string) $tarjeta['card_no']);

    // 1. EL PAPEL NO LLEVA NUMERO FISCAL, ni serie, ni QR.
    expect(papel_dato($html, 'control_number'))->toBeNull()
        ->and(papel_dato($html, 'fiscal_series'))->toBeNull()
        ->and(papel_dato($html, 'qr'))->toBeNull()
        ->and($html)->not->toContain('Control number')
        ->and($html)->not->toContain('data-qr-content');

    // 2. Y LA VENTA DE LA TARJETA NO EMITIO NINGUN COMPROBANTE FISCAL.
    expect(DB::table('fiscal_documents')->count())->toBe(0);

    // 3. Y EL PAPEL NO ENTRA EN LA BANDEJA DE IMPRESION: es un papel del
    //    navegador, como la hoja de codigos de la campana.
    expect(DB::table('print_jobs')->count())->toBe(0);
});

/**
 * EL CAJERO PUEDE ESCANEARLA: el papel lleva el codigo en grande y con
 * codigo de barras, y lo que sale del codigo de barras es el numero de la
 * tarjeta.
 */
test('test_el_papel_lleva_el_codigo_en_grande_y_con_codigo_de_barras', function () {
    $escenario = PosFixture::escenario();
    $usuario = papel_usuario($escenario, [
        Permission::GiftCardRead->value,
        Permission::GiftCardSell->value,
    ]);

    $tarjeta = papel_vende($escenario, $usuario);

    $html = papel_imprime($usuario, (string) $tarjeta['card_no']);

    // 1. EL CODIGO, EN GRANDE.
    expect(papel_dato($html, 'card_no'))->toBe((string) $tarjeta['card_no']);

    // 2. Y CON CODIGO DE BARRAS: el SVG del papel, que se DECODIFICA.
    $dom = new DOMDocument;

    $anteriores = libxml_use_internal_errors(true);

    $dom->loadHTML($html);

    libxml_clear_errors();
    libxml_use_internal_errors($anteriores);

    $xpath = new DOMXPath($dom);

    $barcodes = $xpath->query('//svg[@class="barcode"]');

    expect($barcodes)->toHaveCount(1);

    $svg = $dom->saveXML($barcodes->item(0));

    expect(Code39Decoder::decode((string) $svg))->toBe((string) $tarjeta['card_no']);
});

/**
 * EL LIBRO EN EL PAPEL: el papel enseña los movimientos de la tarjeta con
 * sus fechas, que es la verdad de la tarjeta.
 */
test('test_el_papel_enseña_los_movimientos_del_libro_con_sus_fechas', function () {
    $escenario = PosFixture::escenario();
    $usuario = papel_usuario($escenario, [
        Permission::GiftCardRead->value,
        Permission::GiftCardSell->value,
    ]);

    $tarjeta = papel_vende($escenario, $usuario);

    test()->actingAs($usuario)->postJson('/caja/tarjetas/'.$tarjeta['card_no'].'/recargar', [
        'paid_amount' => '50.0000',
        'granted_amount' => '50.0000',
    ])->assertOk();

    $html = papel_imprime($usuario, (string) $tarjeta['card_no']);

    $movimientos = papel_movimientos($html);

    expect($movimientos)->toHaveCount(2)
        ->and($movimientos[0]['tipo'])->toBe('issued')
        ->and($movimientos[0]['importe'])->toBe('100.0000')
        ->and($movimientos[0]['saldo'])->toBe('100.0000')
        ->and($movimientos[0]['fecha'])->toBe(PosFixture::businessDate($escenario['store_id']))
        ->and($movimientos[1]['tipo'])->toBe('topup')
        ->and($movimientos[1]['importe'])->toBe('50.0000')
        ->and($movimientos[1]['saldo'])->toBe('150.0000');
});

/**
 * EL ESCANER VA COMO TECLADO: el numero que sale del codigo de barras es el
 * que el mostrador acepta, y con el se cobra.
 */
test('test_el_numero_escaneado_es_el_que_acepta_el_mostrador', function () {
    $escenario = PosFixture::escenario();
    $usuario = papel_usuario($escenario, [
        Permission::GiftCardRead->value,
        Permission::GiftCardSell->value,
        Permission::GiftCardUse->value,
        Permission::SalesCreate->value,
    ]);

    $tarjeta = papel_vende($escenario, $usuario, '80.0000', '100.0000');

    $html = papel_imprime($usuario, (string) $tarjeta['card_no']);

    $dom = new DOMDocument;

    $anteriores = libxml_use_internal_errors(true);

    $dom->loadHTML($html);

    libxml_clear_errors();
    libxml_use_internal_errors($anteriores);

    $xpath = new DOMXPath($dom);

    $svg = $dom->saveXML($xpath->query('//svg[@class="barcode"]')->item(0));

    $escaneado = Code39Decoder::decode((string) $svg);

    // 1. LO QUE DICE EL CODIGO DE BARRAS es el numero de la tarjeta.
    expect($escaneado)->toBe((string) $tarjeta['card_no']);

    // 2. Y EL MOSTRADOR LO ACEPTA: se cobra una venta con el numero
    //    escaneado, y la tarjeta baja su saldo.
    $medioDePago = PosFixture::medioDePagoDeTarjeta($escenario['store_id']);

    $cobro = test()->actingAs($usuario)->postJson('/caja/cobrar', [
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
                'gift_card_no' => $escaneado,
            ],
        ],
    ]);

    $cobro->assertCreated()->assertJsonPath('status', 'paid');

    // 3. Y LA TARJETA BAJO: el gasto esta en su libro.
    $gasto = DB::table('gift_card_ledger_entries')
        ->where('gift_card_id', (int) $tarjeta['id'])
        ->where('type', 'spent')
        ->first();

    expect($gasto)->not->toBeNull()
        ->and((string) $gasto->amount)->toBe('-58.0000')
        ->and((string) $gasto->balance_after)->toBe('42.0000');
});

/**
 * EL PAPEL SE ABRE CON EL PERMISO DE VER LAS TARJETAS: es un permiso que ya
 * existe (`gift_card.read`), y no uno nuevo.
 */
test('test_el_papel_se_abre_con_el_permiso_de_ver_las_tarjetas_y_no_uno_nuevo', function () {
    $escenario = PosFixture::escenario();

    $vendedor = papel_usuario($escenario, [Permission::GiftCardSell->value]);

    $tarjeta = papel_vende($escenario, $vendedor);

    // 1. SIN EL PERMISO DE VER: ni el papel ni el 404 lo delatan.
    $sinNada = papel_usuario($escenario, [], false);

    test()->actingAs($sinNada)->get('/caja/tarjetas/'.$tarjeta['card_no'].'/papel')->assertForbidden();

    // 2. CON EL DE VER: el papel sale.
    $lector = papel_usuario($escenario, [Permission::GiftCardRead->value], false);

    test()->actingAs($lector)->get('/caja/tarjetas/'.$tarjeta['card_no'].'/papel')->assertOk();
});

/**
 * LA TARJETA DE OTRA TIENDA NO EXISTE: es un 404, no se le dice que existe.
 */
test('test_el_papel_de_una_tarjeta_que_no_existe_no_existe', function () {
    $escenario = PosFixture::escenario();
    $usuario = papel_usuario($escenario, [Permission::GiftCardRead->value]);

    test()->actingAs($usuario)->get('/caja/tarjetas/GC-NOEXISTE9999/papel')->assertNotFound();
});
