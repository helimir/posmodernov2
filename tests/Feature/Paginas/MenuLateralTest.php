<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\LanguageCatalogSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Tests\Fixtures\PermissionFixture;
use Tests\Fixtures\PosFixture;
use Tests\Support\InterfaceCopyScanner;
use Tests\Support\MenuScanner;

/**
 * F3-43 — EL MENU LATERAL: ninguna pantalla es huerfana.
 *
 * REGLA que fija: *toda pantalla del panel tiene su entrada en el menu, y la
 * entrada se pinta SOLO para quien puede abrirla*.
 *
 * EL HUECO que esta regla cierra: cuatro pantallas existian y se usaban (las
 * cotizaciones de la F3-37, las campanas de la F3-38, las transferencias de la
 * F3-39 y las tarjetas de regalo de la F3-34) y NINGUNA estaba en el menu
 * lateral: se llegaba a ellas por URL, y quien no supiera la URL no llegaba.
 *
 * Y LAS TRES REGLAS del menu, aqui:
 *
 *  - la entrada APUNTA A SU RUTA POR SU NOMBRE (Ziggy), nunca a una URL
 *    escrita a mano: la URL escrita a mano es una segunda verdad, y una ruta
 *    renombrada deja el menu apuntando a un 404 que nadie ve;
 *  - la entrada PIDE EL MISMO PERMISO que protege su pantalla: una entrada
 *    con otro permiso es un enlace roto para quien lo ve;
 *  - el COPY del titulo sale del CATALOGO (area `common`, porque el menu es
 *    un componente de todas las pantallas), nunca de un literal.
 *
 * Y EL MOSTRADOR NO ES UN ENLACE DEL MENU: la caja tiene su propio layout
 * (`pos-layout.tsx`), es un terminal, y no lleva entrada.
 *
 * Y LA REGLA DE LA VISIBILIDAD es la del componente: *la entrada se pinta si
 * el usuario tiene su permiso*. Aqui se comprueba sobre los ROLES POR DEFECTO
 * sembrados (el contador y el cajero), que son los que de verdad se usan.
 */
beforeEach(function () {
    $this->escenario = PosFixture::escenario();

    $this->storeId = (int) $this->escenario['store_id'];

    // El CATALOGO de permisos y los roles por defecto: el menu se pinta con
    // los permisos de la persona, y los roles por defecto son el reparto que
    // de verdad se usa.
    PermissionFixture::catalogo();
});

/**
 * La PERSONA con el ROL por defecto que se le pasa.
 */
function menu_lateral_persona(string $slug, int $storeId): User
{
    $rol = Role::query()->where('slug', $slug)->firstOrFail();

    return PermissionFixture::usuario($rol, $storeId);
}

/**
 * La ENTRADA del menu de una ruta.
 *
 * @return array{titulo: string, url: string, ruta: string|null, icono: string|null, permiso: string|null}
 */
function menu_lateral_entrada(string $ruta): array
{
    foreach (MenuScanner::entradas() as $entrada) {
        if ($entrada['ruta'] === $ruta) {
            return $entrada;
        }
    }

    throw new RuntimeException('El menu no tiene ninguna entrada para la ruta '.$ruta.'.');
}

/**
 * LAS PANTALLAS que estaban huerfanas: las que el menu gana.
 *
 * Y SON CUATRO, y las cuatro son PANTALLAS: las tarjetas de regalo sueltas
 * tienen su backoffice (el que la F3-34 dejo sin hacer), y su entrada abre
 * esa pantalla (y no el recurso JSON que consume la caja).
 *
 * @return list<string>
 */
function menu_lateral_pantallasHuerfanas(): array
{
    return [
        'cotizaciones.index',
        'campanas.index',
        'transferencias.index',
        'tarjetas.index',
    ];
}

/**
 * La PANTALLA que abre cada entrada: el componente de Inertia que se pinta.
 *
 * Y NO UN 200: un 200 tambien lo devuelve un recurso JSON, y quien pincha ve
 * un volcado crudo, no una pantalla. Lo que se afirma es lo que el usuario
 * VE.
 *
 * @return array<string, string>
 */
function menu_lateral_componentes(): array
{
    return [
        'cotizaciones.index' => 'quotations/index',
        'campanas.index' => 'giftcards/index',
        'transferencias.index' => 'inventory/transfers',
        'tarjetas.index' => 'giftcards/cards',
    ];
}

/**
 * LAS CUATRO PANTALLAS QUE ESTABAN HUERFANAS TIENEN ENTRADA: y la entrada
 * apunta a su ruta por su NOMBRE.
 */
test('test_las_pantallas_que_estaban_huerfanas_tienen_entrada_en_el_menu', function () {
    $rutasDelMenu = array_column(MenuScanner::entradasConRuta(), 'ruta');

    foreach (menu_lateral_pantallasHuerfanas() as $ruta) {
        expect($rutasDelMenu)->toContain($ruta);
    }
});

/**
 * NINGUNA ENTRADA ABRE UN RECURSO: toda entrada del menu abre una PANTALLA.
 *
 * Y EL ESCANER LO MIRA: el metodo de la ruta tiene que devolver la pagina de
 * Inertia. Una entrada que abriera un JSON (la de las tarjetas de regalo, que
 * no tienen backoffice) mostraria un volcado crudo a quien pincha.
 */
test('test_ninguna_entrada_del_menu_abre_un_json_en vez_de_una_pantalla', function () {
    $hallazgos = MenuScanner::hallazgos();

    $tipos = array_values(array_unique(array_map(
        static fn (array $hallazgo): string => $hallazgo['tipo'],
        $hallazgos
    )));

    expect($tipos)->not->toContain('la-entrada-no-es-una-pantalla')
        ->and($hallazgos)->toBeEmpty(MenuScanner::mensajeDeFallo($hallazgos));
});

/**
 * Y LA ENTRADA DE LAS TARJETAS DE REGALO ABRE SU BACKOFFICE: una pantalla, no
 * el recurso JSON que consume la caja.
 *
 * Y LA DEUDA DE LA F3-34 ("no hay backoffice de tarjetas") queda CERRADA con
 * esta entrada: quien pincha ve la lista de las tarjetas de la tienda.
 */
test('test_la_entrada_de_las_tarjetas_de_regalo_abre_su_backoffice', function () {
    $entrada = menu_lateral_entrada('tarjetas.index');

    expect($entrada['permiso'])->toBe('gift_card.read')
        ->and($entrada['url'])->toBe("route('tarjetas.index')");

    $usuario = menu_lateral_persona(PermissionSeeder::SLUG_ACCOUNTANT, $this->storeId);

    test()->actingAs($usuario)
        ->get(route('tarjetas.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('giftcards/cards'));
});

/**
 * NINGUNA ENTRADA ESCRIBE LA URL A MANO: nombra su ruta, y la ruta existe.
 *
 * Y EL PERMISO de la entrada es el MISMO que protege su pantalla: una entrada
 * con otro permiso es un enlace que devuelve un 403 a quien lo ve.
 */
test('test_ninguna_entrada_del_menu_escribe_la_url_a_mano_sino_el_nombre_de_su_ruta', function () {
    $hallazgos = MenuScanner::hallazgos();

    expect($hallazgos)->toBeEmpty(MenuScanner::mensajeDeFallo($hallazgos));
});

/**
 * Y EL ESCANER NO ES VACIO: ve la URL escrita a mano.
 *
 * Sin esta prueba, un escaner que no escanea pasaria en verde, y un
 * guardiano que no mira no vigila nada.
 */
test('test_el_escaner_del_menu_ve_una_url_escrita_a_mano', function () {
    $hallazgos = MenuScanner::hallazgos(base_path('tests/Fixtures/MenuFixture.tsx'));

    $tipos = array_values(array_unique(array_map(
        static fn (array $hallazgo): string => $hallazgo['tipo'],
        $hallazgos
    )));

    expect($hallazgos)->not->toBeEmpty('El escaner no encuentra nada: no escanea.')
        ->and($tipos)->toContain('url-a-mano');
});

/**
 * EL MENU DICE LO QUE PUEDES HACER: el contador ve las cotizaciones, las
 * transferencias y las tarjetas de regalo, y NO ve las campanas (que puede
 * leer, pero no declarar).
 */
test('test_el_menu_dice_lo_que_puedes_hacer_y_el_contador_no_ve_las_campanas', function () {
    $contador = menu_lateral_persona(PermissionSeeder::SLUG_ACCOUNTANT, $this->storeId);

    $cajero = menu_lateral_persona(PermissionSeeder::SLUG_CASHIER, $this->storeId);

    // 1. EL PERMISO DE CADA ENTRADA es el de su pantalla.
    expect(menu_lateral_entrada('cotizaciones.index')['permiso'])->toBe('quotation.read')
        ->and(menu_lateral_entrada('transferencias.index')['permiso'])->toBe('transfer.read')
        ->and(menu_lateral_entrada('campanas.index')['permiso'])->toBe('gift_card.campaign.declare');

    // 2. LO QUE VE EL CONTADOR: las tres primeras, y NO las campanas.
    //
    //    Y POR QUE NO LAS VE: el permiso de las campanas esta PARTIDO (leer y
    //    declarar), y el contador PUEDE leerlas (la F3-38 lo dejo escrito) pero
    //    no declararlas: y la entrada del menu es la de declararlas.
    expect($contador->permissions())->toContain('quotation.read')
        ->and($contador->permissions())->toContain('transfer.read')
        ->and($contador->permissions())->toContain('gift_card.read')
        ->and($contador->permissions())->toContain('gift_card.campaign.read')
        ->and($contador->permissions())->not->toContain('gift_card.campaign.declare');

    // 3. Y EL CAJERO VE LAS CAMPANAS: el mostrador es quien declara el lote.
    expect($cajero->permissions())->toContain('gift_card.campaign.declare')
        ->and($cajero->permissions())->toContain('gift_card.campaign.read');
});

/**
 * PINCHAR EN CADA ENTRADA LLEGA A SU PANTALLA: el enlace no esta roto.
 *
 * Y SE AFIRMA LO QUE EL USUARIO VE (el componente de Inertia que se pinta),
 * y NO un 200: un recurso JSON tambien responde 200, y quien pincha en el ve
 * un volcado crudo, no una pantalla.
 *
 * Y SE PRUEBA CON LAS PERSONAS DE VERDAD (el contador y el cajero), porque un
 * enlace que solo funciona con el superusuario no es un enlace.
 */
test('test_pinchar_en_cada_entrada_nueva_del_menu_llega_a_su_pantalla', function () {
    $contador = menu_lateral_persona(PermissionSeeder::SLUG_ACCOUNTANT, $this->storeId);

    $cajero = menu_lateral_persona(PermissionSeeder::SLUG_CASHIER, $this->storeId);

    $componentes = menu_lateral_componentes();

    // 1. EL CAJERO: ve las tres y llega a las tres.
    foreach (menu_lateral_pantallasHuerfanas() as $ruta) {
        $url = route($ruta);

        test()->actingAs($cajero)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component($componentes[$ruta]));
    }

    // 2. Y EL CONTADOR: llega a las que ve (y las campanas no las ve).
    foreach (['cotizaciones.index', 'transferencias.index', 'tarjetas.index'] as $ruta) {
        $url = route($ruta);

        test()->actingAs($contador)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component($componentes[$ruta]));
    }
});

/**
 * LA ENTRADA DE LAS COTIZACIONES SIGUE MARCADA EN LA FICHA: una entrada es de
 * la SECCION, no de una pantalla suelta.
 *
 * Y LA REGLA que lo marca es el PREFIJO: la ficha cuelga de la lista, y la
 * lista cuelga de la seccion.
 */
test('test_la_entrada_de_cotizaciones_sigue_marcada_en_la_ficha_de_una_cotizacion', function () {
    $entrada = menu_lateral_entrada('cotizaciones.index');

    $ficha = route('cotizaciones.show', 123);

    expect($entrada['url'])->toBe("route('cotizaciones.index')")
        ->and($ficha)->toStartWith(route('cotizaciones.index').'/');
});

/**
 * Y LO MISMO CON LAS DEMAS SECCIONES: la ficha cuelga de su entrada.
 */
test('test_cada_ficha_cuelga_de_la_entrada_de_su_seccion', function () {
    $secciones = [
        'cotizaciones.index' => 'cotizaciones.show',
        'campanas.index' => 'campanas.show',
        'transferencias.index' => 'transferencias.show',
    ];

    foreach ($secciones as $entrada => $ficha) {
        expect(route($ficha, 123))->toStartWith(route($entrada).'/');
    }
});

/**
 * EL COPY DE LAS ENTRADAS VIENE DEL CATALOGO: no hay literales, y las claves
 * nuevas estan sembradas.
 *
 * Y EL AREA es el `common`: el menu es un componente de TODAS las pantallas, y
 * una clave de otra area no llegaria a las pantallas que no la declaran.
 */
test('test_el_copy_de_las_entradas_nuevas_sale_del_catalogo_y_no_de_un_literal', function () {
    // 1. LAS CLAVES NUEVAS del area `common`, sembradas en los dos idiomas.
    $nuevas = [
        'common.quotations',
        'common.gift_card_campaigns',
        'common.transfers',
    ];

    $sembrador = new LanguageCatalogSeeder;

    foreach (['en', 'es'] as $idioma) {
        $catalogo = $sembrador->catalogoDe($idioma);

        foreach ($nuevas as $clave) {
            expect($catalogo)->toHaveKey($clave);
        }
    }

    // 2. Y EL MENU NO TIENE COPY A PELO: el escaner lo mira y no encuentra
    //    nada.
    $hallazgos = InterfaceCopyScanner::hallazgos(base_path('resources/js/components'));

    expect($hallazgos)->toBeEmpty(InterfaceCopyScanner::mensajeDeFallo($hallazgos));
});

/**
 * LA CAJA DEL MOSTRADOR NO ES UN ENLACE DEL MENU: es un terminal, con su
 * propio layout.
 */
test('test_la_caja_del_mostrador_no_es_una_entrada_del_menu', function () {
    $rutasDelMenu = array_column(MenuScanner::entradasConRuta(), 'ruta');

    expect($rutasDelMenu)->not->toContain('caja.index');

    // Y EL LAYOUT DEL MOSTRADOR NO TRAE EL MENU: el mostrador es la pantalla
    // COMPLETA, sin navegacion lateral.
    $layout = (string) file_get_contents(base_path('resources/js/layouts/pos-layout.tsx'));

    expect($layout)->not->toContain('AppSidebar')
        ->and($layout)->not->toContain('app-sidebar');
});

/**
 * Y LA RUTA DE LA CAJA SIGUE SIENDO UN TERMINAL: existe, y es la del
 * mostrador.
 */
test('test_la_ruta_de_la_caja_sigue_siendo_del_mostrador', function () {
    $ruta = Route::getRoutes()->getByName('caja.index');

    expect($ruta)->not->toBeNull()
        ->and($ruta->uri())->toBe('caja')
        ->and($ruta->getName())->toBe('caja.index');
});
