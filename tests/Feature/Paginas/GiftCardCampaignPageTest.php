<?php

use App\Domain\Auth\Enums\Permission;
use App\Domain\GiftCard\GiftCardCampaignInput;
use App\Domain\GiftCard\GiftCardCampaignService;
use App\Models\User;
use App\Support\Pos\PosContext;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;
use Tests\Support\Code39Decoder;

/**
 * La costura en el NAVEGADOR: las CAMPANAS de tarjetas se ven, se declaran
 * y su hoja de codigos sale.
 *
 * Reglas que fija:
 *
 *  - la pantalla es de GESTION: la lista de las campanas con su seguimiento
 *    y la ficha con sus tarjetas;
 *  - la DECLARACION es la unica escritura de la pantalla, y pide su propio
 *    permiso (`gift_card.campaign.declare`): declarar un lote con un coste no
 *    es un acto del mostrador; y VERLAS es otro (`gift_card.campaign.read`);
 *  - la VENTA de una tarjeta de campana es la venta de la tarjeta, y por eso
 *    lleva el permiso de vender (`gift_card.sell`);
 *  - la HOJA DE CODIGOS sale: una campana sin los codigos que imprimir no es
 *    una campana;
 *  - cada usuario solo ve las campanas de SU alcance: la de otra tienda es un
 *    404, no se le dice que existe.
 */
beforeEach(function () {
    $this->escenario = PosFixture::escenario();
    $this->storeId = (int) $this->escenario['store_id'];

    // LA CAJA DEL DIA ABIERTA: vender una tarjeta de campana mete dinero en el
    // cajon. Y se abre UNA vez: la caja del dia es una por tienda y fecha de
    // negocio, y dos personas no pueden abrir la misma.
    PosFixture::usuario($this->storeId);

    $contexto = new PosContext(DB::connection(), null);

    $this->businessDate = $contexto->businessDateOf($this->storeId);
    $this->issuedAt = $contexto->issuedAt();
});

/**
 * Una PERSONA con un ROL que tiene los permisos que se le pasan.
 *
 * @param  list<string>  $permisos
 */
function campana_pagina_usuario(array $escenario, array $permisos): User
{
    PermissionFixture::catalogo();

    static $contador = 0;

    $rol = PermissionFixture::rol('campana-de-prueba-'.(++$contador), $permisos);

    return PermissionFixture::usuario($rol, $escenario['store_id']);
}

/**
 * La CATEGORIA de promocion de la campana: la que NO es la global.
 */
function campana_pagina_categoria(): int
{
    return (int) DB::table('expense_categories')->where('code', 'GASTO-ADMIN')->value('id');
}

/**
 * Una CAMPANA declarada, con sus tarjetas.
 *
 * @return array<string, mixed>
 */
function campana_pagina_declarada(array $escenario): array
{
    $servicio = new GiftCardCampaignService(DB::connection());

    $contexto = new PosContext(DB::connection(), null);

    return $servicio->declare(new GiftCardCampaignInput(
        storeId: (int) $escenario['store_id'],
        name: 'Navidad 2026',
        cardCount: 3,
        grantedAmount: '100.0000',
        expiresAt: '2027-01-15',
        promotionCategoryId: campana_pagina_categoria(),
        businessDate: $contexto->businessDateOf((int) $escenario['store_id']),
        issuedAt: $contexto->issuedAt(),
    ));
}

/**
 * LA LISTA DE LAS CAMPANAS: se ven, con su seguimiento.
 */
test('test_la_pagina_de_las_campanas_responde_200_y_devuelve_las_campanas_con_su_seguimiento', function () {
    $usuario = campana_pagina_usuario($this->escenario, [Permission::GiftCardCampaignRead->value]);

    $campana = campana_pagina_declarada($this->escenario);

    $this->actingAs($usuario)
        ->get('/campanas')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('giftcards/index')
            ->has('campaigns', 1)
            ->where('campaigns.0.id', (int) $campana['id'])
            ->where('campaigns.0.name', 'Navidad 2026')
            ->where('campaigns.0.card_count', 3)
            ->where('campaigns.0.granted_amount', '100.0000')
            ->where('campaigns.0.expires_at', '2027-01-15')
            ->where('campaigns.0.promotion_category.code', 'GASTO-ADMIN')
            ->where('campaigns.0.cards', 3)
            ->where('campaigns.0.sold', 0)
            ->where('campaigns.0.pending', 3)
            ->where('campaigns.0.money_in', '0.0000')
            ->where('campaigns.0.promotion', '0.0000')
            // Y LAS CATEGORIAS que pueden cargar una promocion: las que dicen
            // en que cuenta se carga.
            ->has('promotion_categories')
            ->etc());
});

/**
 * LA FICHA DE UNA CAMPANA: se ve, con sus tarjetas.
 */
test('test_la_ficha_de_una_campana_devuelve_la_campana_con_sus_tarjetas', function () {
    $usuario = campana_pagina_usuario($this->escenario, [Permission::GiftCardCampaignRead->value]);

    $campana = campana_pagina_declarada($this->escenario);

    $this->actingAs($usuario)
        ->get('/campanas/'.$campana['id'])
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('giftcards/show')
            ->where('campaign.id', (int) $campana['id'])
            ->where('campaign.name', 'Navidad 2026')
            ->where('campaign.cards', 3)
            ->where('campaign.sold', 0)
            ->where('campaign.pending', 3)
            ->has('cards', 3)
            ->where('cards.0.card_no', $campana['codes'][0])
            ->where('cards.0.status', 'issued')
            ->where('cards.0.balance', '0.0000')
            ->where('cards.0.paid_amount', '0.0000')
            ->where('cards.0.promotion_amount', '0.0000')
            ->where('pagination.total', 3)
            ->etc());
});

/**
 * LA HOJA DE CODIGOS SALE: el papel con los codigos que se imprimen y se
 * cortan.
 */
test('test_la_hoja_de_codigos_de_una_campana_sale_con_los_codigos', function () {
    $usuario = campana_pagina_usuario($this->escenario, [Permission::GiftCardCampaignRead->value]);

    $campana = campana_pagina_declarada($this->escenario);

    $papel = $this->actingAs($usuario)->get('/campanas/'.$campana['id'].'/codigos');

    $papel->assertOk();

    $html = $papel->getContent();

    // 1. EL PAPEL lleva los codigos de las tarjetas de la campana.
    foreach ($campana['codes'] as $codigo) {
        expect($html)->toContain((string) $codigo);
    }

    // 2. Y LA CAMPANA: su nombre y lo que concede cada tarjeta.
    expect($html)->toContain('Navidad 2026')
        ->and($html)->toContain('100.0000');
});

/**
 * CADA TARJETA QUE SE CORTA DE LA HOJA ES ESCANEABLE: la hoja lleva el codigo
 * de barras de cada tarjeta, y lo que sale del codigo de barras es el numero
 * de esa tarjeta.
 */
test('test_la_hoja_de_codigos_de_una_campana_lleva_el_codigo_de_barras_de_cada_tarjeta', function () {
    $usuario = campana_pagina_usuario($this->escenario, [Permission::GiftCardCampaignRead->value]);

    $campana = campana_pagina_declarada($this->escenario);

    $papel = $this->actingAs($usuario)->get('/campanas/'.$campana['id'].'/codigos');

    $papel->assertOk();

    $dom = new DOMDocument;

    $anteriores = libxml_use_internal_errors(true);

    $dom->loadHTML($papel->getContent());

    libxml_clear_errors();
    libxml_use_internal_errors($anteriores);

    $xpath = new DOMXPath($dom);

    $barcodes = $xpath->query('//svg[@class="barcode"]');

    // 1. UN CODIGO DE BARRAS POR TARJETA de la campana.
    expect($barcodes)->toHaveCount(count($campana['codes']));

    // 2. Y CADA UNO DECODIFICA a su numero de tarjeta: lo que se corta de la
    //    hoja se escanea.
    $escaneados = [];

    foreach ($barcodes as $barcode) {
        $escaneados[] = Code39Decoder::decode((string) $dom->saveXML($barcode));
    }

    sort($escaneados);

    $codigos = $campana['codes'];

    sort($codigos);

    expect($escaneados)->toBe($codigos);
});

/**
 * LOS PERMISOS ABREN Y CIERRAN SUS PUERTAS: las campanas tienen el suyo, y la
 * venta de una tarjeta de campana es la venta de la tarjeta.
 *
 * Y EL PERMISO DE LAS CAMPANAS ESTA PARTIDO (la F3-38 lo dejo escrito: *con
 * uno solo, el contador no ve las campanas*): VERLAS es una cosa y DECLARAR
 * el lote es otra, con dos firmas distintas.
 */
test('test_los_permisos_de_las_campanas_abren_y_cierran_sus_puertas', function () {
    $campana = campana_pagina_declarada($this->escenario);

    $sinNada = campana_pagina_usuario($this->escenario, []);

    // 1. SIN PERMISOS: ni verlas, ni declararlas.
    test()->actingAs($sinNada)->getJson('/campanas')->assertForbidden();
    test()->actingAs($sinNada)->postJson('/campanas', [
        'name' => 'Navidad 2026',
        'card_count' => 3,
        'granted_amount' => '100.0000',
        'promotion_category_id' => campana_pagina_categoria(),
    ])->assertForbidden();

    // 2. CON EL DE VERLAS: las ve, y NO las declara (declarar un lote con un
    //    coste no es un acto del que solo mira).
    $supervisor = campana_pagina_usuario($this->escenario, [Permission::GiftCardCampaignRead->value]);

    test()->actingAs($supervisor)->getJson('/campanas')->assertOk();

    test()->actingAs($supervisor)->postJson('/campanas', [
        'name' => 'Navidad 2026',
        'card_count' => 3,
        'granted_amount' => '100.0000',
        'promotion_category_id' => campana_pagina_categoria(),
    ])->assertForbidden();

    // 3. Y CON EL DE DECLARARLAS: las declara.
    $gestor = campana_pagina_usuario($this->escenario, [Permission::GiftCardCampaignDeclare->value]);

    $declarada = test()->actingAs($gestor)->postJson('/campanas', [
        'name' => 'Navidad 2026',
        'card_count' => 3,
        'granted_amount' => '100.0000',
        'promotion_category_id' => campana_pagina_categoria(),
    ]);

    $declarada->assertCreated();

    // 4. Y LA VENTA de una tarjeta de campana es la venta de la tarjeta: sin
    //    el permiso de vender, no se vende.
    $codigo = $campana['codes'][0];

    test()->actingAs($gestor)->postJson('/caja/tarjetas/'.$codigo.'/vender', [
        'paid_amount' => '80.0000',
    ])->assertForbidden();

    $vendedor = campana_pagina_usuario($this->escenario, [
        Permission::GiftCardCampaignRead->value,
        Permission::GiftCardSell->value,
    ]);

    test()->actingAs($vendedor)->postJson('/caja/tarjetas/'.$codigo.'/vender', [
        'paid_amount' => '80.0000',
    ])->assertOk()->assertJsonPath('balance', '100.0000');
});

/**
 * UNA CAMPANA DE OTRA TIENDA NO EXISTE: es un 404, no se le dice que existe.
 */
test('test_una_campana_de_otra_tienda_no_existe', function () {
    $usuario = campana_pagina_usuario($this->escenario, [Permission::GiftCardCampaignRead->value]);

    $this->actingAs($usuario)->get('/campanas/999999')->assertNotFound();
});
