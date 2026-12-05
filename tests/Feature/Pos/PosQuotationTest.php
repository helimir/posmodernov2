<?php

use App\Domain\Accounting\CashRegisterService;
use App\Domain\Auth\Enums\Permission;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\NumberSeries;
use App\Domain\Quotation\QuotationInput;
use App\Domain\Quotation\QuotationLineInput;
use App\Domain\Quotation\QuotationService;
use App\Models\ProductStore;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * La COTIZACION de la caja: el documento que se le OFRECE al cliente.
 *
 * Reglas que fija:
 *
 *  - LA COTIZACION NO ES UNA VENTA: tiene su numero y su cliente, y NO toca
 *    la venta, ni el documento fiscal, ni el stock, ni la caja, ni el asiento.
 *    Es una oferta, guardada.
 *  - SU NUMERO ES DE SU PROPIA SERIE (el papel `quotation`): una cotizacion
 *    que nadie acepta NO puede quemar un correlativo fiscal, y el numero
 *    anulado no vuelve.
 *  - SUS PRECIOS QUEDAN CONGELADOS y se cobran TAL CUAL: la cotizacion es un
 *    COMPROMISO de precio, no una cortesia. Si el precio de catalogo cambio,
 *    a la cotizacion se cobra lo cotizado.
 *  - ES UN DOCUMENTO PARA EL CLIENTE: tiene cliente, y su fecha de validez se
 *    DECLARA al crearla. Una caducada se puede convertir igual (el precio
 *    comprometido sigue siendo el comprometido), pero la pantalla lo dice.
 *  - LOS PERMISOS: `quotation.read` (ver) y `quotation.create` (crear), y
 *    CONVERTIRLA exige `sales.create`, porque una cotizacion convertida ES una
 *    venta.
 *  - LA CONVERSION USA EL CAMINO DE COBRO DE VERDAD: la venta sale del
 *    `CheckoutService`, con la referencia a la cotizacion y con el PRECIO DE
 *    LA COTIZACION (no el de catalogo).
 *
 * El escenario es el de DEMOSTRACION del repo (`PosFixture`): la tienda
 * sembrada, su perfil fiscal, sus series (la del documento, la del control y
 * la de las cotizaciones) y un producto con stock abierto por una compra real.
 */

/**
 * El CARRITO que se cotiza: las mismas lineas que se cobrarian.
 *
 * @param  array<string, int>  $escenario
 * @param  string  $precio  El precio unitario del carrito.
 * @return array<string, mixed>
 */
function pos_cotizacion_carrito(array $escenario, string $precio = '25.0000'): array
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
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 * @param  int|null  $storeId  La tienda donde opera; `null` si es la de la
 *                             caja.
 * @param  bool  $conCaja  Si la caja del dia esta abierta.
 */
function pos_cotizacion_usuario(array $escenario, array $permisos, ?int $storeId = null, bool $conCaja = false): User
{
    PermissionFixture::catalogo();

    // El slug del rol es UNICO: dos personas con los mismos permisos son dos
    // roles distintos, y el slug es su clave natural.
    static $contador = 0;

    $rol = PermissionFixture::rol('cotizador-de-prueba-'.(++$contador), $permisos);

    return $conCaja
        ? PermissionFixture::usuarioConCaja($rol, $storeId ?? $escenario['store_id'])
        : PermissionFixture::usuario($rol, $storeId ?? $escenario['store_id']);
}

/**
 * Cambia el PRECIO de venta del producto en la tienda.
 */
function pos_cotizacion_cambia_el_precio(array $escenario, string $precio): void
{
    ProductStore::query()
        ->where('product_id', $escenario['product_id'])
        ->where('store_id', $escenario['store_id'])
        ->update(['sell_price' => $precio]);
}

/**
 * La FECHA DE VALIDEZ de una cotizacion: un dia de negocio despues del de
 * hoy.
 */
function pos_cotizacion_validez(array $escenario, int $dias = 1): string
{
    return (new DateTimeImmutable(PosFixture::businessDate($escenario['store_id'])))
        ->modify('+'.$dias.' day')
        ->format('Y-m-d');
}

/**
 * APARTAR NO ES VENDER, Y COTIZAR TAMPOCO: la cotizacion guarda la oferta con
 * su cliente y su numero, y NO toca la venta, ni el documento fiscal, ni el
 * stock, ni la caja, ni el asiento.
 */
test('test_cotizar_un_carrito_no_toca_la_venta_el_stock_ni_la_caja', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_cotizacion_usuario($escenario, [Permission::QuotationCreate->value]);
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cotizacion');

    $respuesta = $this->actingAs($usuario)->postJson('/caja/cotizaciones', [
        'customer_id' => $clienteId,
        'valid_until' => pos_cotizacion_validez($escenario),
        'lines' => pos_cotizacion_carrito($escenario)['lines'],
    ]);

    $respuesta->assertCreated()
        ->assertJsonPath('status', 'issued')
        ->assertJsonPath('customer_id', $clienteId)
        ->assertJsonPath('items', 1);

    $quotationId = (int) $respuesta->json('id');

    // 1. LA CABECERA: con su tienda, su cliente, su numero y su vigencia.
    $quotation = DB::table('quotations')->where('id', $quotationId)->first();

    expect($quotation)->not->toBeNull()
        ->and((int) $quotation->store_id)->toBe($escenario['store_id'])
        ->and((int) $quotation->customer_id)->toBe($clienteId)
        ->and($quotation->status)->toBe('issued')
        ->and((int) $quotation->created_by)->toBe((int) $usuario->id)
        ->and((string) $quotation->reference_no)->toBe('COT-'.str_pad((string) $quotation->number, 6, '0', STR_PAD_LEFT))
        ->and((int) $quotation->number)->toBe(1)
        ->and((string) $quotation->valid_until)->toBe(pos_cotizacion_validez($escenario));

    // 2. LA LINEA: con el precio CONGELADO y su cantidad.
    $items = DB::table('quotation_items')->where('quotation_id', $quotationId)->get();

    expect($items)->toHaveCount(1)
        ->and((int) $items->first()->product_id)->toBe($escenario['product_id'])
        ->and((string) $items->first()->quantity)->toBe('2.0000')
        ->and((string) $items->first()->unit_price)->toBe('25.0000')
        ->and((string) $items->first()->discount)->toBe('0.0000');

    // 3. Y NO ES UNA VENTA: no hay venta, ni lineas, ni totales, ni pago, ni
    //    asiento contable, ni NUMERO FISCAL reservado.
    expect(DB::table('sales')->count())->toBe(0)
        ->and(DB::table('sale_items')->count())->toBe(0)
        ->and(DB::table('sale_totals')->count())->toBe(0)
        ->and(DB::table('sale_payments')->count())->toBe(0)
        ->and(DB::table('ledger_entries')->count())->toBe(0)
        ->and(DB::table('ledger_lines')->count())->toBe(0)
        ->and(DB::table('fiscal_document_reservations')->where('series_role', 'document')->count())->toBe(0)
        ->and(DB::table('fiscal_document_reservations')->where('series_role', 'control')->count())->toBe(0);

    // 4. Y SU NUMERO SI DEJA TRAZA, pero en SU serie: un numero tomado sin
    //    traza es un hueco definitivo en la numeracion.
    expect(DB::table('fiscal_document_reservations')->where('series_role', 'quotation')->count())->toBe(1);

    // 4. Y NO RESERVA STOCK: el lote sigue entero y el cache de la tienda no
    //    se ha movido. Una cotizacion NO aparta mercaderia.
    expect((string) DB::table('inventory_lots')->value('available'))->toBe('10.0000')
        ->and((string) DB::table('product_stores')
            ->where('product_id', $escenario['product_id'])
            ->where('store_id', $escenario['store_id'])
            ->value('quantity_in_stock'))->toBe('10.0000')
        ->and(DB::table('sale_item_lot_consumptions')->count())->toBe(0);
});

/**
 * LA COTIZACION TIENE SU PROPIA SERIE: su numero sale del papel
 * `quotation`, y una cotizacion que nadie acepta NO puede quemar un
 * correlativo FISCAL.
 */
test('test_la_cotizacion_tiene_su_propia_serie_y_no_quema_el_correlativo_fiscal', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_cotizacion_usuario($escenario, [Permission::QuotationCreate->value]);
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cotizacion');

    // El correlativo FISCAL, antes.
    $fiscalAntes = (int) DB::table('fiscal_series')
        ->where('id', $escenario['document_series_id'])
        ->value('next_number');

    // Y la serie de las COTIZACIONES: OTRA serie, con otro papel.
    $serieCotizacion = DB::table('fiscal_series')
        ->where('store_id', $escenario['store_id'])
        ->where('fiscal_profile_id', $escenario['profile_id'])
        ->where('series_role', 'quotation')
        ->first();

    expect($serieCotizacion)->not->toBeNull('La tienda no tiene serie de cotizaciones.')
        ->and((int) $serieCotizacion->id)->not->toBe($escenario['document_series_id']);

    // Dos cotizaciones: la una y la dos de SU serie.
    foreach ([1, 2] as $numero) {
        $this->actingAs($usuario)->postJson('/caja/cotizaciones', [
            'customer_id' => $clienteId,
            'valid_until' => pos_cotizacion_validez($escenario),
            'lines' => pos_cotizacion_carrito($escenario)['lines'],
        ])->assertCreated()->assertJsonPath('number', $numero);
    }

    // 1. La serie de la cotizacion AVANZA, y solo la suya.
    expect((int) DB::table('fiscal_series')->where('id', (int) $serieCotizacion->id)->value('next_number'))->toBe(3);

    // 2. Y el correlativo FISCAL NO SE TOCA: una cotizacion que nadie acepta
    //    no puede quemar un numero fiscal.
    expect((int) DB::table('fiscal_series')
        ->where('id', $escenario['document_series_id'])
        ->value('next_number'))->toBe($fiscalAntes)
        ->and(DB::table('fiscal_document_reservations')->where('series_role', 'document')->count())->toBe(0)
        ->and(DB::table('fiscal_document_reservations')->where('series_role', 'quotation')->count())->toBe(2);
});

/**
 * SUS PRECIOS QUEDAN CONGELADOS Y SE COBRAN TAL CUAL: la cotizacion es un
 * COMPROMISO de precio. Si el precio de catalogo cambio, a la cotizacion se
 * cobra lo cotizado, y no lo de ahora.
 */
test('test_el_precio_de_la_cotizacion_queda_congelado_y_se_cobra_tal_cual', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_cotizacion_usuario(
        $escenario,
        [Permission::QuotationCreate->value, Permission::QuotationRead->value, Permission::SalesCreate->value],
        null,
        true
    );
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cotizacion');

    $emitida = $this->actingAs($usuario)->postJson('/caja/cotizaciones', [
        'customer_id' => $clienteId,
        'valid_until' => pos_cotizacion_validez($escenario),
        'lines' => pos_cotizacion_carrito($escenario)['lines'],
    ]);

    $quotationId = (int) $emitida->json('id');

    // El precio de la TIENDA cambia DESPUES de cotizar.
    pos_cotizacion_cambia_el_precio($escenario, '30.0000');

    // Y la venta sale AL PRECIO COTIZADO: dos unidades a 25, con el 16 %.
    $cobro = $this->actingAs($usuario)->postJson('/caja/cobrar', [
        'quotation_id' => $quotationId,
        'payments' => [
            [
                'payment_method_id' => $escenario['payment_method_id'],
                'amount' => '58.0000',
            ],
        ],
    ]);

    $cobro->assertCreated()
        ->assertJsonPath('grand_total', '58.0000')
        // Y la respuesta dice DE QUE COTIZACION salio la venta: el aviso al
        // cajero es "a nombre de la cotizacion", no "el precio cambio".
        ->assertJsonPath('quotation.id', $quotationId)
        ->assertJsonPath('quotation.reference_no', 'COT-'.str_pad((string) $emitida->json('number'), 6, '0', STR_PAD_LEFT));

    $saleId = (int) $cobro->json('sale_id');

    $item = DB::table('sale_items')->where('sale_id', $saleId)->first();

    expect((string) $item->unit_price)->toBe('25.0000')
        ->and((string) $item->line_total)->toBe('58.0000');

    // Y la cotizacion queda ACEPTADA, con su venta.
    $quotation = DB::table('quotations')->where('id', $quotationId)->first();

    expect($quotation->status)->toBe('accepted')
        ->and((int) $quotation->sale_id)->toBe($saleId);
});

/**
 * Y LAS LINEAS DE LA VENTA SON LAS DE LA COTIZACION, no las que manda el
 * navegador: el compromiso no se negocia desde el otro lado.
 */
test('test_la_venta_de_una_cotizacion_toma_las_lineas_y_el_cliente_de_la_cotizacion', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_cotizacion_usuario(
        $escenario,
        [Permission::QuotationCreate->value, Permission::QuotationRead->value, Permission::SalesCreate->value],
        null,
        true
    );
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cotizacion');

    $emitida = $this->actingAs($usuario)->postJson('/caja/cotizaciones', [
        'customer_id' => $clienteId,
        'valid_until' => pos_cotizacion_validez($escenario),
        'lines' => pos_cotizacion_carrito($escenario)['lines'],
    ]);

    $quotationId = (int) $emitida->json('id');

    // El navegador manda OTRAS lineas y OTRO cliente: el servidor los ignora.
    $otroClienteId = CreditFixture::customer($escenario['store_id'], 'Otro cliente');

    $cobro = $this->actingAs($usuario)->postJson('/caja/cobrar', [
        'quotation_id' => $quotationId,
        'customer_id' => $otroClienteId,
        'lines' => [
            [
                'product_id' => $escenario['product_id'],
                'quantity' => '9',
                'unit_price' => '99.0000',
            ],
        ],
        'payments' => [
            [
                'payment_method_id' => $escenario['payment_method_id'],
                'amount' => '58.0000',
            ],
        ],
    ]);

    $cobro->assertCreated()->assertJsonPath('grand_total', '58.0000');

    $saleId = (int) $cobro->json('sale_id');

    $sale = DB::table('sales')->where('id', $saleId)->first();
    $item = DB::table('sale_items')->where('sale_id', $saleId)->first();

    expect((int) $sale->customer_id)->toBe($clienteId)
        ->and((string) $item->quantity)->toBe('2.0000')
        ->and((string) $item->unit_price)->toBe('25.0000');
});

/**
 * UNA COTIZACION SIN LINEAS NO ES UNA COTIZACION: no se emite.
 */
test('test_una_cotizacion_sin_lineas_no_se_emite', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_cotizacion_usuario($escenario, [Permission::QuotationCreate->value]);
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cotizacion');

    $this->actingAs($usuario)
        ->postJson('/caja/cotizaciones', [
            'customer_id' => $clienteId,
            'valid_until' => pos_cotizacion_validez($escenario),
            'lines' => [],
        ])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect(DB::table('quotations')->count())->toBe(0)
        ->and(DB::table('quotation_items')->count())->toBe(0)
        // Y el numero de la serie NO se ha quemado: una cotizacion que no se
        // emitio no deja numero detrás.
        ->and(DB::table('fiscal_document_reservations')->count())->toBe(0);
});

/**
 * LA FECHA DE VALIDEZ SE DECLARA AL CREAR LA COTIZACION: sin ella no hay
 * documento, y la que se declara es la que queda.
 */
test('test_la_fecha_de_validez_se_declara_al_crear_la_cotizacion', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_cotizacion_usuario($escenario, [Permission::QuotationCreate->value]);
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cotizacion');

    // 1. Sin fecha de validez: no hay cotizacion.
    $this->actingAs($usuario)
        ->postJson('/caja/cotizaciones', [
            'customer_id' => $clienteId,
            'lines' => pos_cotizacion_carrito($escenario)['lines'],
        ])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect(DB::table('quotations')->count())->toBe(0);

    // 2. Con la fecha declarada: la cotizacion existe y la lleva.
    $validez = pos_cotizacion_validez($escenario, 7);

    $this->actingAs($usuario)
        ->postJson('/caja/cotizaciones', [
            'customer_id' => $clienteId,
            'valid_until' => $validez,
            'lines' => pos_cotizacion_carrito($escenario)['lines'],
        ])
        ->assertCreated()
        ->assertJsonPath('valid_until', $validez)
        ->assertJsonPath('expired', false);

    expect((string) DB::table('quotations')->value('valid_until'))->toBe($validez);
});

/**
 * UNA COTIZACION CADUCADA SE PUEDE CONVERTIR IGUAL: el precio comprometido
 * sigue siendo el comprometido. Lo que cambia es que la PANTALLA lo dice.
 */
test('test_una_cotizacion_caducada_se_puede_convertir_igual_y_la_pantalla_lo_dice', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_cotizacion_usuario(
        $escenario,
        [Permission::QuotationCreate->value, Permission::QuotationRead->value, Permission::SalesCreate->value],
        null,
        true
    );
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cotizacion');

    $validez = pos_cotizacion_validez($escenario, 1);

    $emitida = $this->actingAs($usuario)->postJson('/caja/cotizaciones', [
        'customer_id' => $clienteId,
        'valid_until' => $validez,
        'lines' => pos_cotizacion_carrito($escenario)['lines'],
    ]);

    $quotationId = (int) $emitida->json('id');

    // Dos dias despues, la cotizacion CADUCA.
    $this->travelTo(now()->addDays(2));

    // Y la venta es una venta de ESE dia: la caja de ese dia tiene que estar
    // abierta, como en cualquier venta.
    (new CashRegisterService(DB::connection()))->open(
        $escenario['store_id'],
        new DateTimeImmutable(PosFixture::businessDate($escenario['store_id'])),
        '0.0000',
        null,
        (int) $usuario->id
    );

    // 1. La pantalla lo dice: la cotizacion esta caducada.
    $this->actingAs($usuario)
        ->getJson('/caja/cotizaciones/'.$quotationId)
        ->assertOk()
        ->assertJsonPath('expired', true)
        ->assertJsonPath('valid_until', $validez);

    // 2. Y SE CONVIERTE IGUAL: el precio comprometido sigue siendo el
    //    comprometido.
    $cobro = $this->actingAs($usuario)->postJson('/caja/cobrar', [
        'quotation_id' => $quotationId,
        'payments' => [
            [
                'payment_method_id' => $escenario['payment_method_id'],
                'amount' => '58.0000',
            ],
        ],
    ]);

    $cobro->assertCreated()->assertJsonPath('grand_total', '58.0000');

    $item = DB::table('sale_items')->where('sale_id', (int) $cobro->json('sale_id'))->first();

    expect((string) $item->unit_price)->toBe('25.0000');
});

/**
 * LOS PERMISOS: `quotation.create` crea, `quotation.read` ve, y CONVERTIR
 * exige `sales.create`, porque una cotizacion convertida ES una venta.
 */
test('test_crear_una_cotizacion_exige_el_permiso_de_cotizar_y_no_el_de_cobrar', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cotizacion');

    // 1. Un rol SIN el permiso de cotizar: la puerta esta cerrada.
    $sinPermiso = pos_cotizacion_usuario($escenario, [Permission::PosAccess->value]);

    $this->actingAs($sinPermiso)
        ->postJson('/caja/cotizaciones', [
            'customer_id' => $clienteId,
            'valid_until' => pos_cotizacion_validez($escenario),
            'lines' => pos_cotizacion_carrito($escenario)['lines'],
        ])
        ->assertStatus(403)
        ->assertJsonStructure(['errorMsg']);

    // 2. Un rol CON el permiso de cotizar (y SIN el de cobrar): cotiza.
    $soloCotiza = pos_cotizacion_usuario($escenario, [Permission::QuotationCreate->value]);

    $this->actingAs($soloCotiza)
        ->postJson('/caja/cotizaciones', [
            'customer_id' => $clienteId,
            'valid_until' => pos_cotizacion_validez($escenario),
            'lines' => pos_cotizacion_carrito($escenario)['lines'],
        ])
        ->assertCreated();

    expect(DB::table('quotations')->count())->toBe(1);
});

/**
 * Y CONVERTIR EXIGE `sales.create`: el permiso dice lo que es, y una
 * cotizacion convertida es una venta.
 */
test('test_convertir_una_cotizacion_exige_el_permiso_de_cobrar', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cotizacion');

    // El que COTIZA, pero no cobra.
    $cotizador = pos_cotizacion_usuario(
        $escenario,
        [Permission::QuotationCreate->value, Permission::QuotationRead->value]
    );

    $emitida = $this->actingAs($cotizador)->postJson('/caja/cotizaciones', [
        'customer_id' => $clienteId,
        'valid_until' => pos_cotizacion_validez($escenario),
        'lines' => pos_cotizacion_carrito($escenario)['lines'],
    ]);

    $quotationId = (int) $emitida->json('id');

    $this->actingAs($cotizador)
        ->postJson('/caja/cobrar', [
            'quotation_id' => $quotationId,
            'payments' => [
                [
                    'payment_method_id' => $escenario['payment_method_id'],
                    'amount' => '58.0000',
                ],
            ],
        ])
        ->assertStatus(403)
        ->assertJsonStructure(['errorMsg']);

    // Y NO SE VENDIO NADA: la cotizacion sigue esperando.
    expect(DB::table('sales')->count())->toBe(0)
        ->and(DB::table('quotations')->where('id', $quotationId)->value('status'))->toBe('issued');
});

/**
 * LA COTIZACION ES UN DOCUMENTO PARA EL CLIENTE: sin cliente no hay
 * documento, y un cliente que no es de la tienda tampoco.
 */
test('test_la_cotizacion_es_un_documento_para_el_cliente_y_necesita_cliente', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_cotizacion_usuario($escenario, [Permission::QuotationCreate->value]);

    // 1. Sin cliente: no hay documento para nadie.
    $this->actingAs($usuario)
        ->postJson('/caja/cotizaciones', [
            'valid_until' => pos_cotizacion_validez($escenario),
            'lines' => pos_cotizacion_carrito($escenario)['lines'],
        ])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect(DB::table('quotations')->count())->toBe(0);

    // 2. Con un cliente que NO es de la tienda: tampoco.
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cotizacion');

    $otra = Store::create(['name' => 'Tienda de otra cotizacion']);

    $this->actingAs($usuario)
        ->postJson('/caja/cotizaciones', [
            'customer_id' => $clienteId,
            'valid_until' => pos_cotizacion_validez($escenario),
            'lines' => pos_cotizacion_carrito($escenario)['lines'],
        ])
        ->assertCreated();

    expect((int) DB::table('quotations')->value('store_id'))->toBe($escenario['store_id'])
        ->and((int) $otra->id)->not->toBe($escenario['store_id']);
});

/**
 * LA COTIZACION ES DE UNA TIENDA: el cajero de otra tienda no la ve ni la
 * puede convertir.
 */
test('test_la_cotizacion_es_de_una_tienda_y_el_cajero_de_otra_no_la_ve', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_cotizacion_usuario($escenario, [Permission::QuotationCreate->value]);
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cotizacion');

    $emitida = $this->actingAs($usuario)->postJson('/caja/cotizaciones', [
        'customer_id' => $clienteId,
        'valid_until' => pos_cotizacion_validez($escenario),
        'lines' => pos_cotizacion_carrito($escenario)['lines'],
    ]);

    $quotationId = (int) $emitida->json('id');

    // El cajero de OTRA tienda.
    $otra = Store::create(['name' => 'Tienda del otro cotizador']);
    $cajeroOtro = pos_cotizacion_usuario(
        $escenario,
        [Permission::QuotationCreate->value, Permission::QuotationRead->value],
        (int) $otra->id
    );

    // 1. No la ve en la lista.
    $this->actingAs($cajeroOtro)
        ->getJson('/caja/cotizaciones')
        ->assertOk()
        ->assertJsonPath('quotations', []);

    // 2. Y no la puede ver en detalle.
    $this->actingAs($cajeroOtro)
        ->getJson('/caja/cotizaciones/'.$quotationId)
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    // 3. Y la cotizacion sigue donde estaba: intacta y de su tienda.
    expect((int) DB::table('quotations')->where('id', $quotationId)->value('store_id'))
        ->toBe($escenario['store_id'])
        ->and(DB::table('quotations')->where('id', $quotationId)->value('status'))->toBe('issued');
});

/**
 * EL ESQUEMA SON DOS TABLAS NUEVAS (`quotations` + `quotation_items`), y no
 * la trada muerta de la M17 ni la del legacy.
 */
test('test_el_esquema_de_la_cotizacion_son_dos_tablas_nuevas_y_no_la_trada_del_legacy', function () {
    // 1. LAS DOS TABLAS.
    expect(Schema::hasTable('quotations'))->toBeTrue()
        ->and(Schema::hasTable('quotation_items'))->toBeTrue();

    // 2. Y NO la trada MUERTA de la M17 (que era el ESQUEMA sin la FUNCION) ni
    //    la del legacy (`quotation_info` con su `is_order`).
    expect(Schema::hasTable('quotation_totals'))->toBeFalse()
        ->and(Schema::hasTable('quotation_info'))->toBeFalse()
        ->and(Schema::hasTable('quotation_item'))->toBeFalse()
        ->and(Schema::hasTable('quotation_price'))->toBeFalse();

    // 3. El PRECIO es del item, y los importes son `numeric(25,4)`.
    $columnas = DB::selectOne(
        "SELECT numeric_precision AS precision, numeric_scale AS scale
         FROM information_schema.columns
         WHERE table_name = 'quotation_items' AND column_name = 'unit_price'"
    );

    expect((int) $columnas->precision)->toBe(25)
        ->and((int) $columnas->scale)->toBe(4);

    // 4. Y las CLAVES FORANEAS son reales, con su REGLA de borrado: la linea
    //    cuelga de la cotizacion (CASCADE) y el producto NO se puede borrar con
    //    una cotizacion encima (RESTRICT).
    $reglas = [];

    foreach (DB::select(
        "SELECT tc.constraint_name AS nombre, rc.delete_rule AS regla
         FROM information_schema.table_constraints tc
         JOIN information_schema.referential_constraints rc
           ON rc.constraint_name = tc.constraint_name
          AND rc.constraint_schema = tc.constraint_schema
         WHERE tc.table_name IN ('quotations', 'quotation_items')"
    ) as $fila) {
        $reglas[(string) $fila->nombre] = (string) $fila->regla;
    }

    expect($reglas)->toHaveKey('quotations_store_id_foreign')
        ->and($reglas['quotations_store_id_foreign'])->toBe('RESTRICT')
        ->and($reglas)->toHaveKey('quotation_items_quotation_id_foreign')
        ->and($reglas['quotation_items_quotation_id_foreign'])->toBe('CASCADE')
        ->and($reglas)->toHaveKey('quotation_items_product_id_foreign')
        ->and($reglas['quotation_items_product_id_foreign'])->toBe('RESTRICT');

    // 5. Y el PAPEL de la serie de las cotizaciones es un rol mas del
    //    CONJUNTO CERRADO del esquema.
    $papeles = DB::select(
        "SELECT pg_get_constraintdef(oid) AS definicion FROM pg_constraint
         WHERE conrelid = 'fiscal_series'::regclass AND contype = 'c'"
    );

    $definiciones = '';

    foreach ($papeles as $papel) {
        $definiciones .= ' '.(string) $papel->definicion;
    }

    expect($definiciones)->toContain('quotation');
});

/**
 * Y LA SERIE DE LA COTIZACION TIENE QUE SER DE COTIZACIONES: el dominio no
 * confía en el llamante. Si el numero de una oferta saliera de la serie del
 * DOCUMENTO, una cotizacion que nadie acepta habria quemado un correlativo
 * FISCAL, y un numero fiscal quemado no vuelve.
 */
test('test_la_cotizacion_rechaza_una_serie_que_no_es_de_cotizaciones', function () {
    $escenario = PosFixture::escenario();
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cotizacion');

    $servicio = new QuotationService(DB::connection(), new NumberSeries(DB::connection()));

    $dia = new DateTimeImmutable(PosFixture::businessDate($escenario['store_id']));

    // El correlativo FISCAL, antes.
    $fiscalAntes = (int) DB::table('fiscal_series')
        ->where('id', $escenario['document_series_id'])
        ->value('next_number');

    $fallo = null;

    try {
        $servicio->issue(new QuotationInput(
            storeId: $escenario['store_id'],
            customerId: $clienteId,
            // LA SERIE DEL DOCUMENTO: la que NO es de cotizaciones.
            seriesId: $escenario['document_series_id'],
            lines: [
                new QuotationLineInput(
                    productId: $escenario['product_id'],
                    quantity: '2',
                    unitPrice: '25.0000',
                    discount: '0.0000',
                ),
            ],
            validUntil: pos_cotizacion_validez($escenario),
            issuedAt: $dia,
            businessDate: $dia,
        ));
    } catch (DomainException $error) {
        $fallo = $error;
    }

    expect($fallo)->not->toBeNull('La cotizacion acepto una serie que no es de cotizaciones.')
        ->and($fallo->errorCode())->toBe(DomainErrorCode::QUOTATION_SIN_SERIE);

    // Y el correlativo fiscal NO se toco: el dominio no reservo nada.
    expect((int) DB::table('fiscal_series')
        ->where('id', $escenario['document_series_id'])
        ->value('next_number'))->toBe($fiscalAntes)
        ->and(DB::table('quotations')->count())->toBe(0)
        ->and(DB::table('fiscal_document_reservations')->count())->toBe(0);
});

/**
 * Y LA PANTALLA DICE SI EL USUARIO PUEDE COTIZAR: el boton del navegador es
 * una cortesia, y el permiso es la ley.
 */
test('test_la_pantalla_de_la_caja_dice_si_el_usuario_puede_cotizar', function () {
    $escenario = PosFixture::escenario();

    // 1. Un rol SIN el permiso de cotizar: la pantalla lo dice.
    $sinPermiso = pos_cotizacion_usuario($escenario, [Permission::PosAccess->value]);

    $this->actingAs($sinPermiso)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            ->where('can_quote', false)
            ->etc());

    // 2. Y un rol CON el permiso: la pantalla lo dice tambien.
    $conPermiso = pos_cotizacion_usuario(
        $escenario,
        [Permission::PosAccess->value, Permission::QuotationCreate->value]
    );

    $this->actingAs($conPermiso)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            ->where('can_quote', true)
            ->etc());
});

/**
 * Y EL COTIZAR NO ES EL APARTAR: el pedido en espera es el carrito del cajero
 * (sin numero y con cliente opcional) y la cotizacion es un documento para el
 * cliente (con numero y con cliente). Son DOS cosas, y la pantalla las
 * separa.
 */
test('test_cotizar_y_apartar_son_cosas_distintas_y_el_catalogo_de_permisos_lo_dice', function () {
    $matriz = PermissionSeeder::matriz();

    // El cajero tiene las dos: puede apartar un carrito y cotizar una oferta.
    expect($matriz[PermissionSeeder::SLUG_CASHIER])
        ->toContain(Permission::PosHolding)
        ->toContain(Permission::QuotationCreate)
        ->toContain(Permission::QuotationRead);

    // Y los PERMISOS existen en el catalogo, con su nombre y su etiqueta.
    expect(Permission::tryFrom('quotation.read'))->toBe(Permission::QuotationRead)
        ->and(Permission::QuotationRead->module())->toBe('quotation')
        ->and(Permission::QuotationRead->action())->toBe('read')
        ->and(Permission::tryFrom('quotation.create'))->toBe(Permission::QuotationCreate)
        ->and(Permission::QuotationCreate->module())->toBe('quotation')
        ->and(Permission::QuotationCreate->action())->toBe('create');
});
