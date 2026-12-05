<?php

use App\Domain\Auth\Enums\Permission;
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
 * El PEDIDO EN ESPERA de la caja: apartar, recuperar y cobrar lo recuperado.
 *
 * Reglas que fija:
 *
 *  - APARTAR NO ES VENDER: el pedido en espera guarda el carrito y su cliente,
 *    y NO toca la venta, ni el documento, ni el stock, ni la caja, ni el
 *    asiento. Es una compra a medias, guardada.
 *  - EL PRECIO QUEDA CONGELADO AL APARTAR: el precio unitario de cada linea
 *    es el del momento de apartar, y al recuperar se AVISA si el precio
 *    actual es otro. Cobrar a un precio viejo sin avisar es un problema del
 *    cajero, no del sistema.
 *  - LA TIENDA ES PARTE DE LA IDENTIDAD: un pedido en espera es de una tienda,
 *    y el cajero de otra tienda no lo ve ni lo puede recuperar.
 *  - RECUPERAR ES VOLVER A APARTAR: recuperar carga el carrito en la caja y
 *    DEJA el pedido en espera (no lo borra): sigue siendo recuperable hasta
 *    que se cobra, se descarta o caduca.
 *  - EL PERMISO ES `pos.holding`, y es un acto del mostrador, distinto de
 *    cobrar. Quien puede cobrar puede apartar: el cajero.
 *  - EL ESQUEMA SON DOS TABLAS (`pos_holdings` + `pos_holding_items`), y el
 *    precio unitario es del item.
 *
 * El escenario es el de DEMOSTRACION del repo (`PosFixture`): la tienda
 * sembrada, su perfil fiscal, sus dos series y un producto con stock abierto
 * por una compra real.
 */

/**
 * El CARrito que se aparta: las mismas lineas que se cobrarian.
 *
 * @param  array<string, int>  $escenario
 * @param  string  $precio  El precio unitario del carrito.
 * @return array<string, mixed>
 */
function pos_holding_carrito(array $escenario, string $precio = '25.0000'): array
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
 */
function pos_holding_usuario(array $escenario, array $permisos, ?int $storeId = null, bool $conCaja = false): User
{
    PermissionFixture::catalogo();

    // El slug del rol es UNICO: dos personas con los mismos permisos son dos
    // roles distintos, y el slug es su clave natural.
    static $contador = 0;

    $rol = PermissionFixture::rol('cajero-de-prueba-'.(++$contador), $permisos);

    return $conCaja
        ? PermissionFixture::usuarioConCaja($rol, $storeId ?? $escenario['store_id'])
        : PermissionFixture::usuario($rol, $storeId ?? $escenario['store_id']);
}

/**
 * Cambia el PRECIO de venta del producto en la tienda.
 */
function pos_holding_cambia_el_precio(array $escenario, string $precio): void
{
    ProductStore::query()
        ->where('product_id', $escenario['product_id'])
        ->where('store_id', $escenario['store_id'])
        ->update(['sell_price' => $precio]);
}

/**
 * APARTAR NO ES VENDER: el pedido en espera guarda el carrito y NO toca la
 * venta, ni el documento, ni el stock, ni la caja, ni el asiento.
 */
test('test_apartar_un_carrito_lo_guarda_sin_tocar_la_venta_el_stock_ni_la_caja', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_holding_usuario($escenario, [Permission::PosHolding->value]);
    $clienteId = CreditFixture::customer($escenario['store_id'], 'Cliente del pedido en espera');

    $respuesta = $this->actingAs($usuario)->postJson('/caja/apartados', [
        'customer_id' => $clienteId,
        'title' => 'Vuelvo en un momento',
        'lines' => pos_holding_carrito($escenario)['lines'],
    ]);

    $respuesta->assertCreated()
        ->assertJsonPath('status', 'held')
        ->assertJsonPath('customer_id', $clienteId)
        ->assertJsonPath('title', 'Vuelvo en un momento')
        ->assertJsonPath('items', 1);

    $holdingId = (int) $respuesta->json('id');

    // 1. LA CABECERA: con su tienda, su cliente y su estado.
    $holding = DB::table('pos_holdings')->where('id', $holdingId)->first();

    expect($holding)->not->toBeNull()
        ->and((int) $holding->store_id)->toBe($escenario['store_id'])
        ->and((int) $holding->customer_id)->toBe($clienteId)
        ->and($holding->status)->toBe('held')
        ->and((int) $holding->created_by)->toBe((int) $usuario->id)
        ->and((string) $holding->reference_no)->toBe('ESP-'.str_pad((string) $holdingId, 6, '0', STR_PAD_LEFT));

    // 2. LA LINEA: con el precio CONGELADO y su cantidad.
    $items = DB::table('pos_holding_items')->where('holding_id', $holdingId)->get();

    expect($items)->toHaveCount(1)
        ->and((int) $items->first()->product_id)->toBe($escenario['product_id'])
        ->and((string) $items->first()->quantity)->toBe('2.0000')
        ->and((string) $items->first()->unit_price)->toBe('25.0000')
        ->and((string) $items->first()->discount)->toBe('0.0000');

    // 3. Y NO ES UNA VENTA: no hay venta, ni lineas, ni totales, ni pago, ni
    //    documento reservado, ni asiento contable.
    expect(DB::table('sales')->count())->toBe(0)
        ->and(DB::table('sale_items')->count())->toBe(0)
        ->and(DB::table('sale_totals')->count())->toBe(0)
        ->and(DB::table('sale_payments')->count())->toBe(0)
        ->and(DB::table('ledger_entries')->count())->toBe(0)
        ->and(DB::table('ledger_lines')->count())->toBe(0)
        ->and(DB::table('fiscal_document_reservations')->count())->toBe(0);

    // 4. Y NO RESERVA STOCK: el lote sigue entero y el cache de la tienda no
    //    se ha movido. Un pedido en espera NO aparta mercaderia.
    expect((string) DB::table('inventory_lots')->value('available'))->toBe('10.0000')
        ->and((string) DB::table('product_stores')
            ->where('product_id', $escenario['product_id'])
            ->where('store_id', $escenario['store_id'])
            ->value('quantity_in_stock'))->toBe('10.0000')
        ->and(DB::table('sale_item_lot_consumptions')->count())->toBe(0);
});

/**
 * APARTAR NO ES VENDER: ni siquiera hace falta la caja del dia abierta. Un
 * pedido en espera no mueve dinero, asi que no hay contra que contrastar.
 */
test('test_apartar_un_carrito_no_exige_la_caja_del_dia_abierta', function () {
    $escenario = PosFixture::escenario();

    // Un usuario SIN caja del dia (el fixture no la abre).
    $usuario = pos_holding_usuario($escenario, [Permission::PosHolding->value]);

    $this->actingAs($usuario)
        ->postJson('/caja/apartados', pos_holding_carrito($escenario))
        ->assertCreated();

    expect(DB::table('pos_holdings')->count())->toBe(1);
});

/**
 * EL PRECIO QUEDA CONGELADO AL APARTAR: el precio unitario de la linea es el
 * del momento de apartar, y no el de despues.
 */
test('test_el_precio_del_pedido_en_espera_queda_congelado_al_apartar', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_holding_usuario($escenario, [Permission::PosHolding->value]);

    $respuesta = $this->actingAs($usuario)->postJson('/caja/apartados', pos_holding_carrito($escenario));

    $holdingId = (int) $respuesta->json('id');

    // El precio de la tienda cambia DESPUES de apartar.
    pos_holding_cambia_el_precio($escenario, '30.0000');

    // Y el pedido en espera conserva el suyo: el del momento de apartar.
    $item = DB::table('pos_holding_items')->where('holding_id', $holdingId)->first();

    expect((string) $item->unit_price)->toBe('25.0000');
});

/**
 * Y AL RECUPERAR SE AVISA si el precio actual es otro: el cajero tiene que
 * verlo ANTES de cobrar.
 */
test('test_al_recuperar_avisa_si_el_precio_actual_es_otro', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_holding_usuario($escenario, [Permission::PosHolding->value]);

    $respuesta = $this->actingAs($usuario)->postJson('/caja/apartados', pos_holding_carrito($escenario));

    $holdingId = (int) $respuesta->json('id');

    pos_holding_cambia_el_precio($escenario, '30.0000');

    $recuperado = $this->actingAs($usuario)->postJson('/caja/apartados/'.$holdingId.'/recuperar');

    $recuperado->assertOk()
        ->assertJsonPath('price_changed', true)
        // El precio CONGELADO es el que viaja al carrito...
        ->assertJsonPath('lines.0.unit_price', '25.0000')
        // ...y el ACTUAL viaja aparte, para que el cajero lo vea.
        ->assertJsonPath('lines.0.current_unit_price', '30.0000')
        ->assertJsonPath('lines.0.price_changed', true);
});

/**
 * Y SI EL PRECIO NO HA CAMBIADO, no hay aviso: un aviso siempre encendido es
 * un aviso que nadie lee.
 */
test('test_al_recuperar_no_avisa_si_el_precio_no_ha_cambiado', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_holding_usuario($escenario, [Permission::PosHolding->value]);

    $respuesta = $this->actingAs($usuario)->postJson('/caja/apartados', pos_holding_carrito($escenario));

    $this->actingAs($usuario)
        ->postJson('/caja/apartados/'.(int) $respuesta->json('id').'/recuperar')
        ->assertOk()
        ->assertJsonPath('price_changed', false)
        ->assertJsonPath('lines.0.price_changed', false)
        ->assertJsonPath('lines.0.current_unit_price', '25.0000');
});

/**
 * LA TIENDA ES PARTE DE LA IDENTIDAD: el cajero de otra tienda NO lo ve, y no
 * lo puede recuperar.
 */
test('test_el_pedido_en_espera_es_de_una_tienda_y_el_cajero_de_otra_no_lo_ve', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_holding_usuario($escenario, [Permission::PosHolding->value]);

    $respuesta = $this->actingAs($usuario)->postJson('/caja/apartados', pos_holding_carrito($escenario));

    $holdingId = (int) $respuesta->json('id');

    // El cajero de OTRA tienda.
    $otra = Store::create(['name' => 'Tienda del otro mostrador']);
    $cajeroOtro = pos_holding_usuario($escenario, [Permission::PosHolding->value], (int) $otra->id);

    // 1. No lo ve en la lista.
    $this->actingAs($cajeroOtro)
        ->getJson('/caja/apartados')
        ->assertOk()
        ->assertJsonPath('holdings', []);

    // 2. Y no lo puede recuperar.
    $this->actingAs($cajeroOtro)
        ->postJson('/caja/apartados/'.$holdingId.'/recuperar')
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    // 3. Y el pedido sigue donde estaba: intacto y de su tienda.
    expect((int) DB::table('pos_holdings')->where('id', $holdingId)->value('store_id'))
        ->toBe($escenario['store_id'])
        ->and(DB::table('pos_holdings')->where('id', $holdingId)->value('status'))->toBe('held');
});

/**
 * RECUPERAR ES VOLVER A APARTAR: cargar el carrito NO borra el pedido, que
 * sigue siendo recuperable, y volver a apartarlo ACTUALIZA el mismo pedido
 * (no crea un segundo).
 *
 * Y POR QUE NO SE BORRA: si el navegador se cae entre recuperar y cobrar, un
 * pedido borrado es un pedido perdido, y un pedido perdido no se puede
 * defender. Un pedido PENDIENTE es mejor que un pedido perdido: el mismo
 * criterio del ticket duplicado, al reves.
 */
test('test_recuperar_carga_el_carrito_y_deja_el_pedido_en_espera_recuperable', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_holding_usuario($escenario, [Permission::PosHolding->value]);

    $respuesta = $this->actingAs($usuario)->postJson('/caja/apartados', pos_holding_carrito($escenario));

    $holdingId = (int) $respuesta->json('id');

    // 1. Recuperar devuelve el carrito CON SUS PRECIOS CONGELADOS.
    $this->actingAs($usuario)
        ->postJson('/caja/apartados/'.$holdingId.'/recuperar')
        ->assertOk()
        ->assertJsonPath('id', $holdingId)
        ->assertJsonPath('lines.0.product_id', $escenario['product_id'])
        ->assertJsonPath('lines.0.quantity', '2.0000')
        ->assertJsonPath('lines.0.unit_price', '25.0000');

    // 2. Y el pedido NO se borra: queda en la lista, RECUPERADO.
    $this->actingAs($usuario)
        ->getJson('/caja/apartados')
        ->assertOk()
        ->assertJsonPath('holdings.0.id', $holdingId)
        ->assertJsonPath('holdings.0.status', 'resumed');

    expect(DB::table('pos_holdings')->count())->toBe(1);

    // 3. Y VOLVER A APARTAR el mismo carrito ACTUALIZA el mismo pedido: no
    //    hay dos pedidos para una sola compra a medias.
    $this->actingAs($usuario)
        ->postJson('/caja/apartados', [
            'holding_id' => $holdingId,
            'lines' => pos_holding_carrito($escenario, '30.0000')['lines'],
        ])
        ->assertCreated()
        ->assertJsonPath('id', $holdingId)
        ->assertJsonPath('status', 'held');

    expect(DB::table('pos_holdings')->count())->toBe(1)
        ->and(DB::table('pos_holding_items')->where('holding_id', $holdingId)->count())->toBe(1)
        // Y el precio se vuelve a congelar en ese momento.
        ->and((string) DB::table('pos_holding_items')->where('holding_id', $holdingId)->value('unit_price'))
        ->toBe('30.0000');
});

/**
 * COBRAR LO RECUPERADO cobra el PRECIO CONGELADO, y el pedido en espera
 * queda COBRADO (consumido por la venta).
 */
test('test_cobrar_lo_recuperado_cobra_el_precio_congelado_y_consume_el_pedido', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_holding_usuario(
        $escenario,
        [Permission::PosHolding->value, Permission::SalesCreate->value],
        null,
        true
    );

    $respuesta = $this->actingAs($usuario)->postJson('/caja/apartados', pos_holding_carrito($escenario));

    $holdingId = (int) $respuesta->json('id');

    // El precio de la tienda cambia, y el cajero recupera el pedido CON EL
    // AVISO (el precio congelado es el del carrito).
    pos_holding_cambia_el_precio($escenario, '30.0000');

    $this->actingAs($usuario)->postJson('/caja/apartados/'.$holdingId.'/recuperar')->assertOk();

    $cobro = $this->actingAs($usuario)->postJson('/caja/cobrar', [
        'holding_id' => $holdingId,
        'lines' => [
            [
                'product_id' => $escenario['product_id'],
                'quantity' => '2',
                'unit_price' => '25.0000',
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

    // 1. La venta cobra el PRECIO CONGELADO: dos unidades a 25, con el 16 %.
    $item = DB::table('sale_items')->where('sale_id', $saleId)->first();

    expect((string) $item->unit_price)->toBe('25.0000')
        ->and((string) $item->line_total)->toBe('58.0000');

    // 2. Y el pedido en espera queda COBRADO, con su venta.
    $holding = DB::table('pos_holdings')->where('id', $holdingId)->first();

    expect($holding->status)->toBe('completed')
        ->and((int) $holding->sale_id)->toBe($saleId);

    // 3. Y ya no sale en la lista de los pedidos en espera.
    $this->actingAs($usuario)
        ->getJson('/caja/apartados')
        ->assertOk()
        ->assertJsonPath('holdings', []);
});

/**
 * DESCARTAR un pedido en espera lo cierra: el cliente se lo lleva sin
 * comprar, y el pedido no se queda dando vueltas.
 */
test('test_descartar_un_pedido_en_espera_lo_cierra_y_no_lo_deja_recuperable', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_holding_usuario($escenario, [Permission::PosHolding->value]);

    $respuesta = $this->actingAs($usuario)->postJson('/caja/apartados', pos_holding_carrito($escenario));

    $holdingId = (int) $respuesta->json('id');

    $this->actingAs($usuario)
        ->postJson('/caja/apartados/'.$holdingId.'/descartar')
        ->assertOk()
        ->assertJsonPath('status', 'discarded');

    // Y no sale en la lista, ni se puede recuperar.
    $this->actingAs($usuario)
        ->getJson('/caja/apartados')
        ->assertOk()
        ->assertJsonPath('holdings', []);

    $this->actingAs($usuario)
        ->postJson('/caja/apartados/'.$holdingId.'/recuperar')
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);
});

/**
 * LA CADUCIDAD: un pedido apartado hace dias es basura. El pedido en espera
 * vive el dia en que se aparta y el dia siguiente, y a partir de ahi ya no se
 * recupera.
 */
test('test_un_pedido_en_espera_caduca_y_deja_de_poder_recuperarse', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_holding_usuario($escenario, [Permission::PosHolding->value]);

    $respuesta = $this->actingAs($usuario)->postJson('/caja/apartados', pos_holding_carrito($escenario));

    $holdingId = (int) $respuesta->json('id');

    // La caducidad es una FECHA de negocio: la del dia que se aparta mas la
    // que dice la configuracion.
    $esperado = DB::table('pos_holdings')->where('id', $holdingId)->value('expires_on');

    expect($esperado)->not->toBeNull();

    // Dos dias despues, el pedido ya no esta.
    $this->travelTo(now()->addDays(2));

    $this->actingAs($usuario)
        ->getJson('/caja/apartados')
        ->assertOk()
        ->assertJsonPath('holdings', []);

    $this->actingAs($usuario)
        ->postJson('/caja/apartados/'.$holdingId.'/recuperar')
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);
});

/**
 * EL PERMISO: `pos.holding` es un acto del mostrador, DISTINTO de cobrar. Un
 * rol que puede apartar y no puede cobrar es un rol del mostrador que no
 * cobra: por eso el permiso es el suyo.
 */
test('test_apartar_exige_el_permiso_de_apartar_y_no_el_de_cobrar', function () {
    $escenario = PosFixture::escenario();

    // 1. Un rol SIN el permiso de apartar: la puerta esta cerrada.
    $sinPermiso = pos_holding_usuario($escenario, [Permission::PosAccess->value]);

    $this->actingAs($sinPermiso)
        ->postJson('/caja/apartados', pos_holding_carrito($escenario))
        ->assertStatus(403)
        ->assertJsonStructure(['errorMsg']);

    // 2. Un rol CON el permiso de apartar (y SIN el de cobrar): aparta.
    $soloAparta = pos_holding_usuario($escenario, [Permission::PosHolding->value]);

    $this->actingAs($soloAparta)
        ->postJson('/caja/apartados', pos_holding_carrito($escenario))
        ->assertCreated();

    expect(DB::table('pos_holdings')->count())->toBe(1);
});

/**
 * Y QUIEN PUEDE COBRAR PUEDE APARTAR: el cajero tiene los dos permisos, y el
 * catalogo de permisos por defecto lo dice.
 */
test('test_quien_puede_cobrar_puede_apartar', function () {
    $matriz = PermissionSeeder::matriz();

    expect($matriz[PermissionSeeder::SLUG_CASHIER])
        ->toContain(Permission::SalesCreate)
        ->toContain(Permission::PosHolding);

    // Y el PERMISO existe en el catalogo, con su nombre y su etiqueta.
    expect(Permission::tryFrom('pos.holding'))->toBe(Permission::PosHolding)
        ->and(Permission::PosHolding->module())->toBe('pos')
        ->and(Permission::PosHolding->action())->toBe('holding');
});

/**
 * EL ESQUEMA SON DOS TABLAS, y el precio unitario es DEL ITEM: el legacy
 * tenia tres (la tercera guardaba el precio aparte), y aqui no hace falta.
 */
test('test_el_esquema_del_pedido_en_espera_son_dos_tablas_con_el_precio_en_el_item', function () {
    // 1. LAS DOS TABLAS.
    expect(Schema::hasTable('pos_holdings'))->toBeTrue()
        ->and(Schema::hasTable('pos_holding_items'))->toBeTrue();

    // 2. Y NO la trada del legacy (que era la misma idea con el precio
    //    aparte): el pedido en espera del v2 son DOS tablas.
    expect(Schema::hasTable('held_orders'))->toBeFalse()
        ->and(Schema::hasTable('held_order_items'))->toBeFalse()
        ->and(Schema::hasTable('held_order_totals'))->toBeFalse();

    // 3. El PRECIO es del item, y los importes son `numeric(25,4)`.
    $columnas = DB::selectOne(
        "SELECT numeric_precision AS precision, numeric_scale AS scale
         FROM information_schema.columns
         WHERE table_name = 'pos_holding_items' AND column_name = 'unit_price'"
    );

    expect((int) $columnas->precision)->toBe(25)
        ->and((int) $columnas->scale)->toBe(4);

    $cantidad = DB::selectOne(
        "SELECT numeric_precision AS precision, numeric_scale AS scale
         FROM information_schema.columns
         WHERE table_name = 'pos_holding_items' AND column_name = 'quantity'"
    );

    expect((int) $cantidad->precision)->toBe(25)
        ->and((int) $cantidad->scale)->toBe(4);

    // 4. Y las CLAVES FORANEAS son reales, con su REGLA de borrado: la linea
    //    cuelga del pedido (CASCADE) y el producto NO se puede borrar con un
    //    pedido en espera encima (RESTRICT).
    //
    //    Y LA REGLA SE MIRA EN EL ESQUEMA, y no provocando el fallo: dentro
    //    de la transaccion de la prueba, una sentencia que viola una FK
    //    ABORTA la transaccion, y despues no se puede ni comprobar nada.
    $reglas = [];

    foreach (DB::select(
        "SELECT tc.constraint_name AS nombre, rc.delete_rule AS regla
         FROM information_schema.table_constraints tc
         JOIN information_schema.referential_constraints rc
           ON rc.constraint_name = tc.constraint_name
          AND rc.constraint_schema = tc.constraint_schema
         WHERE tc.table_name IN ('pos_holdings', 'pos_holding_items')"
    ) as $fila) {
        $reglas[(string) $fila->nombre] = (string) $fila->regla;
    }

    expect($reglas)->toHaveKey('pos_holdings_store_id_foreign')
        ->and($reglas['pos_holdings_store_id_foreign'])->toBe('RESTRICT')
        ->and($reglas)->toHaveKey('pos_holding_items_holding_id_foreign')
        ->and($reglas['pos_holding_items_holding_id_foreign'])->toBe('CASCADE')
        ->and($reglas)->toHaveKey('pos_holding_items_product_id_foreign')
        ->and($reglas['pos_holding_items_product_id_foreign'])->toBe('RESTRICT');

    // 5. Y borrar el pedido SE LLEVA sus lineas (la cascada de la cabecera).
    $escenario = PosFixture::escenario();
    $usuario = pos_holding_usuario($escenario, [Permission::PosHolding->value]);

    $respuesta = $this->actingAs($usuario)->postJson('/caja/apartados', pos_holding_carrito($escenario));

    $holdingId = (int) $respuesta->json('id');

    DB::table('pos_holdings')->where('id', $holdingId)->delete();

    expect(DB::table('pos_holding_items')->where('holding_id', $holdingId)->count())->toBe(0);
});

/**
 * Y LA PANTALLA DICE SI EL USUARIO PUEDE APARTAR: el boton del navegador es
 * una cortesia, y el permiso es la ley.
 */
test('test_la_pantalla_de_la_caja_dice_si_el_usuario_puede_apartar', function () {
    $escenario = PosFixture::escenario();

    // 1. Un rol SIN el permiso de apartar: la pantalla lo dice.
    $sinPermiso = pos_holding_usuario($escenario, [Permission::PosAccess->value]);

    $this->actingAs($sinPermiso)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            ->where('can_hold', false)
            ->etc());

    // 2. Y un rol CON el permiso: la pantalla lo dice tambien.
    $conPermiso = pos_holding_usuario($escenario, [Permission::PosAccess->value, Permission::PosHolding->value]);

    $this->actingAs($conPermiso)
        ->get('/caja')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('pos/index')
            ->where('can_hold', true)
            ->etc());
});

/**
 * Y UN PEDIDO EN ESPERA SIN LINEAS NO ES UN PEDIDO: no se guarda un carrito
 * vacio.
 */
test('test_un_pedido_en_espera_sin_lineas_no_se_guarda', function () {
    $escenario = PosFixture::escenario();
    $usuario = pos_holding_usuario($escenario, [Permission::PosHolding->value]);

    $this->actingAs($usuario)
        ->postJson('/caja/apartados', ['lines' => []])
        ->assertStatus(422)
        ->assertJsonStructure(['errorMsg']);

    expect(DB::table('pos_holdings')->count())->toBe(0)
        ->and(DB::table('pos_holding_items')->count())->toBe(0);
});
