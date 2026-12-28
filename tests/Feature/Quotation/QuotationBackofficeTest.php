<?php

use App\Domain\Auth\Enums\Permission;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\CreditFixture;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;

/**
 * F3-37 — el BACKOFFICE de las cotizaciones: la lista y la ficha.
 *
 * Reglas que fija:
 *
 *  - UNA COTIZACION QUE NO SE VE, NO EXISTE: hay una LISTA con su estado, su
 *    fecha, su cliente y su importe, y una FICHA con sus lineas, sus totales,
 *    sus impuestos, su caducidad y si se vendio.
 *  - LOS ESTADOS SON LOS QUE YA TIENE: emitida, convertida en venta,
 *    caducada (derivada: es una fecha, no un estado) y cancelada.
 *  - UNA COTIZACION EMITIDA NO SE CAMBIA: la emitida es de SOLO LECTURA, y
 *    si hay que corregirla se cancela y se emite otra.
 *  - CADA USUARIO SOLO VE SU TIENDA: la pantalla respeta el AMBITO de
 *    almacenes del rol, el mismo criterio que el resto de pantallas.
 *  - EL IVA LO CALCULA EL MOTOR: el importe de la lista y el de la ficha son
 *    los del motor de impuestos, no una cuenta hecha en el borde.
 */

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 * @param  bool  $conCaja  Si la caja del dia esta abierta (hace falta para
 *                         convertir una cotizacion en venta).
 */
function backoffice_usuario(array $escenario, array $permisos, ?int $storeId = null, bool $conCaja = true): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('backoffice-de-cotizaciones-'.(++$contador), $permisos);

    // CON LA CAJA DEL DIA ABIERTA: el escenario que convierte una cotizacion
    // en venta necesita la caja, como cualquier venta.
    return $conCaja
        ? PermissionFixture::usuarioConCaja($rol, $storeId ?? $escenario['store_id'])
        : PermissionFixture::usuario($rol, $storeId ?? $escenario['store_id']);
}

/**
 * La FECHA DE VALIDEZ de una cotizacion: un dia de negocio despues del de
 * hoy.
 */
function backoffice_validez(array $escenario, int $dias = 1): string
{
    return (new DateTimeImmutable(PosFixture::businessDate($escenario['store_id'])))
        ->modify('+'.$dias.' day')
        ->format('Y-m-d');
}

/**
 * EMITE una cotizacion en la caja y devuelve su id.
 *
 * @param  list<array<string, mixed>>  $lineas
 */
function backoffice_emite(mixed $test, User $usuario, array $escenario, int $customerId, string $validUntil, ?array $lineas = null): int
{
    $lineas ??= [[
        'product_id' => $escenario['product_id'],
        'quantity' => '2',
        'unit_price' => '25.0000',
        'discount' => '0.0000',
    ]];

    $respuesta = $test->actingAs($usuario)->postJson('/caja/cotizaciones', [
        'customer_id' => $customerId,
        'valid_until' => $validUntil,
        'lines' => $lineas,
    ]);

    $respuesta->assertCreated();

    return (int) $respuesta->json('id');
}

/**
 * UNA COTIZACION QUE NO SE VE, NO EXISTE: la lista dice que esta, cuando se
 * emitio, de quien es, en que estado esta y cuanto vale.
 *
 * REGLA que fija: *la lista de cotizaciones muestra el ESTADO, la FECHA, el
 * CLIENTE y el IMPORTE*. Y el importe es el del MOTOR de impuestos (dos
 * unidades a 25 con el 16 % son 58), no una cuenta hecha en el borde.
 */
test('test_la_lista_de_cotizaciones_muestra_el_estado_la_fecha_el_cliente_y_el_importe', function () {
    $escenario = PosFixture::escenario();
    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la lista');

    $quotationId = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));

    $this->actingAs($usuario)
        ->get('/cotizaciones')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('quotations/index')
            ->where('quotations.0.id', $quotationId)
            ->where('quotations.0.reference_no', 'COT-000001')
            ->where('quotations.0.status', 'issued')
            ->where('quotations.0.expired', false)
            ->where('quotations.0.business_date', PosFixture::businessDate($escenario['store_id']))
            ->where('quotations.0.customer.id', $clienteId)
            ->where('quotations.0.customer.name', 'Cliente de la lista')
            // EL IMPORTE: el del motor de impuestos.
            ->where('quotations.0.total', '58.0000')
            ->where('quotations.0.items_count', 1)
            ->where('quotations.0.store.id', $escenario['store_id'])
            ->where('filters.status', '')
            ->where('filters.customer_id', null)
            ->etc());
});

/**
 * LOS ESTADOS SON LOS QUE YA TIENE: la lista filtra por emitida, convertida
 * en venta, caducada y cancelada.
 *
 * REGLA que fija: *la lista filtra por los estados de la cotizacion*. Y LA
 * CADUCADA SE FILTRARA POR EL ESTADO DERIVADO: es una fecha que ya paso, no
 * un estado guardado.
 */
test('test_la_lista_de_cotizaciones_filtra_por_estado_y_por_cliente', function () {
    $escenario = PosFixture::escenario();
    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationCancel->value,
        Permission::SalesCreate->value,
    ]);

    $clienteA = CreditFixture::customer($escenario['store_id'], 'Cliente A de la lista');
    $clienteB = CreditFixture::customer($escenario['store_id'], 'Cliente B de la lista');

    $emitida = backoffice_emite($this, $usuario, $escenario, $clienteA, backoffice_validez($escenario));
    $convertida = backoffice_emite($this, $usuario, $escenario, $clienteB, backoffice_validez($escenario));
    $cancelada = backoffice_emite($this, $usuario, $escenario, $clienteA, backoffice_validez($escenario));

    // La segunda se CONVIERTE en venta: el camino de cobro de verdad.
    $this->actingAs($usuario)->postJson('/caja/cobrar', [
        'quotation_id' => $convertida,
        'payments' => [[
            'payment_method_id' => $escenario['payment_method_id'],
            'amount' => '58.0000',
        ]],
    ])->assertCreated();

    // Y la tercera se CANCELA, con su motivo.
    $this->actingAs($usuario)->postJson('/cotizaciones/'.$cancelada.'/cancelacion', [
        'reason' => 'El cliente pidio otra oferta',
    ])->assertOk();

    // 1. POR ESTADO.
    $this->actingAs($usuario)
        ->get('/cotizaciones?status=issued')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->has('quotations', 1)
            ->where('quotations.0.id', $emitida)
            ->etc());

    $this->actingAs($usuario)
        ->get('/cotizaciones?status=accepted')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->has('quotations', 1)
            ->where('quotations.0.id', $convertida)
            ->etc());

    $this->actingAs($usuario)
        ->get('/cotizaciones?status=cancelled')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->has('quotations', 1)
            ->where('quotations.0.id', $cancelada)
            ->etc());

    // 2. Y POR CLIENTE.
    $this->actingAs($usuario)
        ->get('/cotizaciones?customer_id='.$clienteA)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('filters.customer_id', $clienteA)
            ->has('quotations', 2)
            ->etc());

    // 3. Y EL FILTRO QUE NO ES DE UN ESTADO NO SE INVENTA: uno que no existe
    //    se queda sin filtrar (no se cuela una lista vacia por un typo).
    $this->actingAs($usuario)
        ->get('/cotizaciones?status=inventado')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('filters.status', '')
            ->has('quotations', 3)
            ->etc());
});

/**
 * LA CADUCIDAD SE VE: una cotizacion cuya fecha de validez ya paso sale en
 * la lista como caducada, y el filtro la encuentra.
 *
 * REGLA que fija: *la caducidad es una FECHA, no un estado*. Por eso la
 * lista la dice con una bandera y el filtro la busca por esa bandera, y no
 * por un estado guardado en la fila.
 */
test('test_una_cotizacion_caducada_se_ve_como_caducada_y_el_filtro_la_encuentra', function () {
    $escenario = PosFixture::escenario();
    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la caducidad');

    $quotationId = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));

    // Dos dias despues, la cotizacion CADUCA.
    $this->travelTo(now()->addDays(2));

    // 1. La lista la dice.
    $this->actingAs($usuario)
        ->get('/cotizaciones')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('quotations.0.id', $quotationId)
            ->where('quotations.0.status', 'issued')
            ->where('quotations.0.expired', true)
            ->etc());

    // 2. Y el filtro por `expired` la encuentra.
    $this->actingAs($usuario)
        ->get('/cotizaciones?status=expired')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->has('quotations', 1)
            ->where('quotations.0.id', $quotationId)
            ->etc());
});

/**
 * LA CADUCIDAD SE MIDE CON EL DIA DE LA TIENDA EN CADA CONSULTA: el reloj no
 * se queda congelado en la primera pantalla que se abrio.
 *
 * REGLA que fija este test: *la caducidad se calcula en CADA peticion, con el
 * dia de la tienda de AHORA*. Si la pantalla se consulta antes de que la
 * oferta caduca y se vuelve a consultar despues, la segunda vez tiene que
 * decir que CADUCA.
 *
 * Y POR QUE ESTE TEST ES EL QUE IMPORTA: el enrutador GUARDA la instancia
 * del controlador entre peticiones (una pantalla abierta, un mostrador con
 * dos pestanas), y un caducidad cacheada en el controlador se queda con el
 * reloj viejo: la lista seguiria diciendo que la oferta esta vigente cuando
 * ya no lo esta. Un reloj congelado en un objeto vivo es un defecto
 * silencioso, y un verde que sale del orden de las pruebas no es un verde.
 */
test('test_la_caducidad_se_mide_con_el_dia_de_la_tienda_en_cada_consulta', function () {
    $escenario = PosFixture::escenario();
    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del reloj');

    $quotationId = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));

    // 1. La PRIMERA consulta: la oferta esta VIGENTE.
    $this->actingAs($usuario)
        ->get('/cotizaciones')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('quotations.0.id', $quotationId)
            ->where('quotations.0.expired', false)
            ->etc());

    // 2. Pasan dos dias.
    $this->travelTo(now()->addDays(2));

    // 3. Y LA MISMA PANTALLA, consultada otra vez, la dice CADUCADA: el reloj
    //    es el de la TIENDA, y se lee en cada peticion.
    $this->actingAs($usuario)
        ->get('/cotizaciones')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('quotations.0.id', $quotationId)
            ->where('quotations.0.expired', true)
            ->etc());
});

/**
 * LA FICHA DE LA COTIZACION: sus lineas, sus totales, sus impuestos, su
 * caducidad y si se vendio.
 *
 * REGLA que fija: *la ficha enseña el desglose del motor*. El subtotal, el
 * impuesto y el total son los del motor de impuestos sobre las lineas
 * COTIZADAS, y el impuesto de cada linea tambien.
 */
test('test_la_ficha_de_una_cotizacion_enseña_sus_lineas_sus_totales_sus_impuestos_y_su_caducidad', function () {
    $escenario = PosFixture::escenario();
    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la ficha');

    $quotationId = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario, 7));

    $this->actingAs($usuario)
        ->get('/cotizaciones/'.$quotationId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('quotations/show')
            ->where('quotation.id', $quotationId)
            ->where('quotation.reference_no', 'COT-000001')
            ->where('quotation.status', 'issued')
            ->where('quotation.expired', false)
            ->where('quotation.valid_until', backoffice_validez($escenario, 7))
            ->where('quotation.customer.name', 'Cliente de la ficha')
            ->where('quotation.sold', false)
            ->where('quotation.sale_id', null)
            // LAS LINEAS, con el precio COTIZADO.
            ->where('quotation.lines.0.product_id', $escenario['product_id'])
            ->where('quotation.lines.0.quantity', '2.0000')
            ->where('quotation.lines.0.unit_price', '25.0000')
            // Y LOS TOTALES DEL MOTOR: 2 x 25 = 50, con el 16 % son 58.
            ->where('quotation.totals.subtotal', '50.0000')
            ->where('quotation.totals.tax_total', '8.0000')
            ->where('quotation.totals.grand_total', '58.0000')
            ->where('quotation.totals.lines.0.tax_amount', '8.0000')
            ->where('quotation.totals.lines.0.line_total', '58.0000')
            ->etc());
});

/**
 * Y LA FICHA DICE SI SE VENDIO: la cotizacion convertida esta en pie, con su
 * venta.
 *
 * REGLA que fija: *la ficha enseña el VINCULO con la venta*. Sin ese enlace,
 * "esta cotizacion" y "esta venta" serian dos hechos que nadie puede juntar.
 */
test('test_la_ficha_de_una_cotizacion_dice_si_se_vendio', function () {
    $escenario = PosFixture::escenario();
    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::SalesCreate->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la venta');

    $quotationId = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));

    $cobro = $this->actingAs($usuario)->postJson('/caja/cobrar', [
        'quotation_id' => $quotationId,
        'payments' => [[
            'payment_method_id' => $escenario['payment_method_id'],
            'amount' => '58.0000',
        ]],
    ])->assertCreated();

    $saleId = (int) $cobro->json('sale_id');

    $this->actingAs($usuario)
        ->get('/cotizaciones/'.$quotationId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('quotation.status', 'accepted')
            ->where('quotation.sold', true)
            ->where('quotation.sale_id', $saleId)
            ->where('quotation.sale_reference_no', $cobro->json('invoice_no'))
            ->etc());
});

/**
 * UNA COTIZACION EMITIDA NO SE CAMBIA: la emitida es de SOLO LECTURA.
 *
 * REGLA que fija: *la unica escritura del backoffice es la CANCELACION*. Un
 * hecho corregido es OTRO hecho: si hay que corregir la oferta, se cancela y
 * se emite otra.
 */
test('test_una_cotizacion_emitida_no_se_puede_editar', function () {
    $escenario = PosFixture::escenario();
    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de solo lectura');

    $quotationId = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));

    $antes = DB::table('quotations')->where('id', $quotationId)->first();

    // 1. NO hay ruta que la edite: ni PUT, ni PATCH, ni POST.
    $this->actingAs($usuario)->putJson('/cotizaciones/'.$quotationId, [
        'notes' => 'Una nota que no deberia existir',
    ])->assertStatus(405);

    $this->actingAs($usuario)->patchJson('/cotizaciones/'.$quotationId, [
        'notes' => 'Una nota que no deberia existir',
    ])->assertStatus(405);

    // 2. Y la fila sigue como estaba: ni la nota, ni el precio, ni el estado.
    $despues = DB::table('quotations')->where('id', $quotationId)->first();

    expect((string) $despues->notes)->toBe((string) $antes->notes)
        ->and((string) $despues->status)->toBe('issued')
        ->and((string) $despues->valid_until)->toBe((string) $antes->valid_until);

    $linea = DB::table('quotation_items')->where('quotation_id', $quotationId)->first();

    expect((string) $linea->unit_price)->toBe('25.0000')
        ->and((string) $linea->quantity)->toBe('2.0000');
});

/**
 * LA CANCELACION MARCA LA COTIZACION Y NO DEVUELVE SU NUMERO.
 *
 * REGLA que fija: *una cotizacion cancelada se MARCA, no se borra*. Y su
 * numero NO vuelve al correlativo: el numero emitido no vuelve (ADR-0001).
 */
test('test_cancelar_una_cotizacion_la_marca_y_no_devuelve_el_numero', function () {
    $escenario = PosFixture::escenario();
    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationCancel->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la cancelacion');

    $quotationId = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));

    $correlativoAntes = (int) DB::table('fiscal_series')
        ->where('id', $escenario['quotation_series_id'])
        ->value('next_number');

    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$quotationId.'/cancelacion', [
            'reason' => 'El cliente se fue con otra oferta',
        ])
        ->assertOk()
        ->assertJsonPath('id', $quotationId)
        ->assertJsonPath('status', 'cancelled')
        ->assertJsonPath('reason', 'El cliente se fue con otra oferta');

    $cotizacion = DB::table('quotations')->where('id', $quotationId)->first();

    expect((string) $cotizacion->status)->toBe('cancelled')
        ->and((string) $cotizacion->cancel_reason)->toBe('El cliente se fue con otra oferta')
        ->and($cotizacion->cancelled_at)->not->toBeNull()
        // Y el NUMERO NO VUELVE: la serie sigue en su sitio.
        ->and((int) DB::table('fiscal_series')
            ->where('id', $escenario['quotation_series_id'])
            ->value('next_number'))->toBe($correlativoAntes)
        // Y LAS LINEAS SIGUEN: la oferta existe, cancelada.
        ->and(DB::table('quotation_items')->where('quotation_id', $quotationId)->count())->toBe(1);
});

/**
 * UNA CANCELACION SIN MOTIVO NO ES UNA CANCELACION: nadie sabria por que se
 * cancelo.
 *
 * REGLA que fija: *el motivo es OBLIGATORIO*. Y una cotizacion ya aceptada o
 * ya cancelada no se cancela dos veces.
 */
test('test_cancelar_una_cotizacion_exige_motivo_y_no_se_cancela_dos_veces', function () {
    $escenario = PosFixture::escenario();
    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationCancel->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del motivo');

    $quotationId = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));

    // 1. SIN MOTIVO: no hay cancelacion.
    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$quotationId.'/cancelacion', [])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect((string) DB::table('quotations')->where('id', $quotationId)->value('status'))->toBe('issued');

    // 2. CON MOTIVO: se cancela.
    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$quotationId.'/cancelacion', [
            'reason' => 'El precio cambio',
        ])
        ->assertOk();

    // 3. Y NO SE CANCELA DOS VECES: la segunda dice que ya esta cancelada.
    $this->actingAs($usuario)
        ->postJson('/cotizaciones/'.$quotationId.'/cancelacion', [
            'reason' => 'Otra vez',
        ])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect((string) DB::table('quotations')->where('id', $quotationId)->value('status'))->toBe('cancelled');
});

/**
 * UNA COTIZACION CANCELADA NO SE CONVIERTE EN VENTA: una oferta cerrada no
 * se cobra.
 *
 * REGLA que fija: *la cancelacion es TERMINAL*. El cobro se rechaza y NO se
 * escribe ninguna venta.
 */
test('test_una_cotizacion_cancelada_no_se_puede_convertir_en_venta', function () {
    $escenario = PosFixture::escenario();
    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationCancel->value,
        Permission::SalesCreate->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la oferta cerrada');

    $quotationId = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));

    $this->actingAs($usuario)->postJson('/cotizaciones/'.$quotationId.'/cancelacion', [
        'reason' => 'La oferta ya no vale',
    ])->assertOk();

    $this->actingAs($usuario)->postJson('/caja/cobrar', [
        'quotation_id' => $quotationId,
        'payments' => [[
            'payment_method_id' => $escenario['payment_method_id'],
            'amount' => '58.0000',
        ]],
    ])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    // Y NO HAY VENTA: la oferta cerrada no cobro nada.
    expect(DB::table('sales')->count())->toBe(0)
        ->and((string) DB::table('quotations')->where('id', $quotationId)->value('status'))->toBe('cancelled');
});

/**
 * EL BOTON DE CANCELAR SOLO APARECE DONDE TIENE SENTIDO.
 *
 * REGLA que fija: *se puede cancelar una cotizacion EMITIDA, y solo eso*. Ni
 * la que ya es una venta, ni la que ya esta cancelada. Y el permiso es la
 * ley: quien no puede cancelar no ve el boton.
 */
test('test_el_boton_de_cancelar_solo_aparece_donde_tiene_sentido', function () {
    $escenario = PosFixture::escenario();
    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationCancel->value,
        Permission::SalesCreate->value,
    ]);

    $sinPermiso = backoffice_usuario(
        $escenario,
        [Permission::QuotationRead->value],
        null,
        false
    );

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del boton');

    $emitida = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));
    $convertida = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));
    $cancelada = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));

    $this->actingAs($usuario)->postJson('/caja/cobrar', [
        'quotation_id' => $convertida,
        'payments' => [[
            'payment_method_id' => $escenario['payment_method_id'],
            'amount' => '58.0000',
        ]],
    ])->assertCreated();

    $this->actingAs($usuario)->postJson('/cotizaciones/'.$cancelada.'/cancelacion', [
        'reason' => 'Se cierra',
    ])->assertOk();

    // 1. La EMITIDA: se puede cancelar.
    $this->actingAs($usuario)
        ->get('/cotizaciones/'.$emitida)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('quotation.can_cancel', true)
            ->etc());

    // 2. La CONVERTIDA: ya es una venta, y una venta no se cancela aqui.
    $this->actingAs($usuario)
        ->get('/cotizaciones/'.$convertida)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('quotation.can_cancel', false)
            ->etc());

    // 3. La CANCELADA: tampoco.
    $this->actingAs($usuario)
        ->get('/cotizaciones/'.$cancelada)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('quotation.can_cancel', false)
            ->etc());

    // 4. Y QUIEN NO PUEDE CANCELAR NO VE EL BOTON: el permiso es la ley.
    $this->actingAs($sinPermiso)
        ->get('/cotizaciones/'.$emitida)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('quotation.can_cancel', false)
            ->etc());

    // 5. Y la puerta del servidor tambien: sin permiso, un 403.
    $this->actingAs($sinPermiso)
        ->postJson('/cotizaciones/'.$emitida.'/cancelacion', ['reason' => 'No me deja'])
        ->assertStatus(403);
});

/**
 * CADA USUARIO SOLO VE SU TIENDA: la pantalla respeta el ambito de
 * almacenes del rol.
 *
 * REGLA que fija: *una cotizacion de otra tienda NO EXISTE para quien
 * pregunta*. Y el alcance es el del ROL, el mismo que el de las ventas.
 */
test('test_la_pantalla_de_cotizaciones_respeta_el_ambito_de_almacenes', function () {
    $escenario = PosFixture::escenario();

    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del ambito');

    $quotationId = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));

    // El CONTADOR de otra tienda: su ambito es OTRA tienda.
    $otra = Store::create(['name' => 'Tienda del otro ambito']);

    PermissionFixture::catalogo();

    $rol = PermissionFixture::rol('contador-de-otro-ambito', [
        Permission::QuotationRead->value,
    ]);

    PermissionFixture::ambito($rol, [(int) $otra->id]);

    $contador = PermissionFixture::usuario($rol, (int) $otra->id);

    // 1. No la ve en la lista.
    $this->actingAs($contador)
        ->get('/cotizaciones')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('quotations', [])
            ->etc());

    // 2. Y su ficha es un 404: no se le dice que existe.
    $this->actingAs($contador)
        ->get('/cotizaciones/'.$quotationId)
        ->assertNotFound();

    // 3. Y la cotizacion sigue donde estaba, intacta.
    expect((int) DB::table('quotations')->where('id', $quotationId)->value('store_id'))
        ->toBe($escenario['store_id'])
        ->and((string) DB::table('quotations')->where('id', $quotationId)->value('status'))->toBe('issued');
});

/**
 * Y LA LISTA DICE LA TIENDA DE CADA COTIZACION: el ambito del rol puede
 * abarcar mas de una tienda, y sin la columna la lista no se puede leer.
 */
test('test_la_lista_de_cotizaciones_dice_la_tienda_de_cada_una', function () {
    $escenario = PosFixture::escenario();

    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente de la tienda');

    backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));

    $nombre = (string) DB::table('stores')->where('id', $escenario['store_id'])->value('name');

    $this->actingAs($usuario)
        ->get('/cotizaciones')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('quotations.0.store.name', $nombre)
            ->etc());
});

/**
 * LA FICHA DICE QUE HIZO EL TRANSPORTE CON EL CORREO.
 *
 * REGLA que fija: *el mostrador ensena el ACUSE*. El acuse existe (F3-77) y
 * dice si el transporte acepto el correo: sin que la pantalla lo ensene, el
 * correo se perdio en silencio y nadie lo nota. Y lo que dice es lo que el
 * TRANSPORTE sabe (`sent` es que lo acepto), nunca que el cliente lo leyo.
 */
test('test_la_ficha_de_una_cotizacion_dice_que_hizo_el_transporte_con_el_correo', function () {
    $escenario = PosFixture::escenario();
    $usuario = backoffice_usuario($escenario, [
        Permission::QuotationCreate->value,
        Permission::QuotationRead->value,
        Permission::QuotationPrint->value,
    ]);

    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del correo');

    $quotationId = backoffice_emite($this, $usuario, $escenario, $clienteId, backoffice_validez($escenario));

    // 1. UNA COTIZACION A LA QUE NO SE LE MANDO UN CORREO: no hay acuse, y la
    //    pantalla no inventa uno.
    $this->actingAs($usuario)
        ->get('/cotizaciones/'.$quotationId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('quotations/show')
            ->where('delivery', null)
            ->etc());

    // 2. Y EL TRANSPORTE LO RECHAZO: el acuse lo dice, con su motivo.
    DB::table('document_deliveries')->insert([
        'document_type' => 'quotation',
        'document_id' => $quotationId,
        'channel' => 'email',
        'message_type' => 'quotation_email',
        'address' => 'cliente@correo.test',
        'status' => 'failed',
        'attempts' => 1,
        'failed_at' => now(),
        'failure_reason' => 'El transporte no acepto el envio.',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($usuario)
        ->get('/cotizaciones/'.$quotationId)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('quotations/show')
            ->where('delivery.status', 'failed')
            ->where('delivery.attempts', 1)
            ->where('delivery.address', 'cliente@correo.test')
            ->where('delivery.failure_reason', 'El transporte no acepto el envio.')
            ->where('delivery.sent_at', null)
            ->etc());
});
