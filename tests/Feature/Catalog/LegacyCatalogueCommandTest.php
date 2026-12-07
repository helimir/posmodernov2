<?php

use App\Models\Product;
use Database\Seeders\AccountingCatalogSeeder;
use Database\Seeders\DemoPaymentMethodSeeder;
use Database\Seeders\LegacyCatalogueEquivalencesSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\CatalogFixture;
use Tests\Fixtures\LegacyFixture;

/**
 * F3-36-T — el CATALOGO del legacy pasa al v2: se saca con un script, se carga
 * con un comando, y no duplica nada.
 *
 * EL HUECO QUE ESTA UNIDAD CIERRA: el `ops:` del corte tenia los saldos, la
 * fiscalidad y las impresoras, pero NADA traia el catalogo. El dia del corte
 * el POS tiene que vender, y el stock lo traen los saldos: una cantidad de
 * stock sin el producto al que pertenece no es nada.
 *
 * Reglas que fija:
 *
 *  - la EXTRACCION consulta al legacy el catalogo (las taxonomias, los
 *    productos con sus precios por tienda, y el catalogo PROPIO de la
 *    aplicacion) y escribe un CSV por familia, con la cabecera de esa familia;
 *  - la IMPORTACION se come esos CSV: resuelve o crea POR CODIGO (el legacy
 *    identifica por id, y el v2 por codigo), de manera que el mismo catalogo
 *    importado dos veces NO duplica nada;
 *  - el CATALOGO NUNCA escribe EXISTENCIAS (las traen los saldos) y los saldos
 *    NO traen definiciones: son dos importaciones, y ninguna escribe en el
 *    terreno de la otra;
 *  - el PRECIO y el COSTO vienen del legacy POR TIENDA, con la escala de
 *    cuatro decimales del v2 (`decimal(25,4)`), y nunca como un `float`;
 *  - el CATALOGO PROPIO de la aplicacion (las categorias de gasto, los
 *    ingresos y las formas de pago) NO SE COPIA: el legacy lo tiene en ingles
 *    y el v2 en espanol, asi que se MAPEA por su equivalencia y se DICE EN VOZ
 *    ALTA lo que no se pudo mapear (un nombre ingles en la interfaz es un
 *    defecto);
 *  - lo que el v2 NO adopta del legacy (la identidad fiscal de la tienda, las
 *    series de numeracion y las existencias) no se toca, y se dice;
 *  - la IMPORTACION es ATOMICA: un error en una linea aborta el fichero
 *    entero.
 */

/**
 * El ESCENARIO: el legacy con su catalogo y el v2 con sus catálogos propios.
 *
 * @return array{store_id: int, profile_id: int, tax_category_id: int}
 */
function escenario_del_catalogo_legacy(): array
{
    LegacyFixture::preparar();
    LegacyFixture::sembrar();

    $escena = CatalogFixture::escenario();

    // Los CATALOGOS PROPIOS del v2 (con sus nombres en espanol) y las
    // EQUIVALENCIAS con el legacy: son el dato que hace la traduccion.
    (new PaymentMethodSeeder)->run();
    (new DemoPaymentMethodSeeder)->run();
    (new AccountingCatalogSeeder)->run();
    (new LegacyCatalogueEquivalencesSeeder)->run();

    return $escena;
}

/**
 * Un DIRECTORIO de catalogo (donde la extraccion escribe sus CSV).
 */
function directorio_del_catalogo_legacy(): string
{
    $ruta = sys_get_temp_dir().'/catalogo-'.bin2hex(random_bytes(6));

    mkdir($ruta, 0o777, true);

    return $ruta;
}

/**
 * Las LINEAS de un CSV del catalogo, sin la cabecera.
 *
 * @return list<string>
 */
function lineas_del_catalogo(string $ruta): array
{
    $lineas = array_map('trim', file($ruta, FILE_IGNORE_NEW_LINES) ?: []);

    return array_values(array_filter($lineas, static fn (string $linea): bool => $linea !== ''));
}

/**
 * LA EXTRACCION SACA EL CATALOGO DEL LEGACY A LOS CSV QUE EL IMPORT ACEPTA:
 * un fichero por familia, con la cabecera de esa familia, y el producto con
 * su codigo, su tipo, su categoria, su marca, su unidad, su impuesto y sus
 * PRECIOS.
 */
test('test_la_extraccion_saca_el_catalogo_del_legacy_a_los_csv_que_el_import_acepta', function () {
    escenario_del_catalogo_legacy();

    $dir = directorio_del_catalogo_legacy();

    $codigo = Artisan::call('ops:extract-legacy-catalogue', [
        '--store' => 1,
        '--out' => $dir,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0);

    // 1. Un FICHERO por familia, y el nombre del fichero es su familia.
    foreach ([
        'categories', 'brands', 'units', 'products',
        'expense_categories', 'income_sources', 'payment_methods',
    ] as $familia) {
        expect(file_exists($dir.'/'.$familia.'.csv'))->toBeTrue("No se ha escrito el fichero de {$familia}.");
    }

    // 2. La CABECERA de cada fichero es su contrato.
    expect(trim((string) file_get_contents($dir.'/categories.csv')))->toStartWith('code,name,parent_code')
        ->and(trim((string) file_get_contents($dir.'/brands.csv')))->toStartWith('code,name')
        ->and(trim((string) file_get_contents($dir.'/products.csv')))
        ->toStartWith('code,name,type,category_code,brand_code,unit_code,tax_code,price,cost,tax_rate');

    $cuerpo = array_slice(lineas_del_catalogo($dir.'/products.csv'), 1);

    // 3. El PRODUCTO con el CODIGO del legacy (no su id), su tipo, su
    //    categoria, su marca, su unidad y su impuesto, y sus PRECIOS con la
    //    escala de cuatro decimales del v2.
    expect($cuerpo)->toContain('84719278,hp core i5,product,uncategory,no_brand,unidades,GGX,3000.0000,2500.0000,18.0000')
        ->and($cuerpo)->toContain('93376297,INKA KOLA,product,bebidas,,unidades,GGX,7.5000,5.0000,18.0000');

    // 4. Y LAS TAXONOMIAS con el codigo del legacy (el `category_slug`, el
    //    `code_name`), nunca con su id.
    $categorias = array_slice(lineas_del_catalogo($dir.'/categories.csv'), 1);

    expect($categorias)->toContain('carnes,CARNES,')
        ->and($categorias)->toContain('lacteos,LACTEOS,carnes');

    $salida = Artisan::output();

    // 5. Y NO SE PISA UNA EXTRACCION ANTERIOR.
    $codigo = Artisan::call('ops:extract-legacy-catalogue', [
        '--store' => 1,
        '--out' => $dir,
    ]);

    expect($codigo)->toBe(1)
        ->and(Artisan::output())->toContain('--force');
});

/**
 * EL PRECIO Y EL COSTO VIENEN DEL LEGACY POR TIENDA, con la escala de cuatro
 * decimales del v2 (y nunca como un `float`).
 */
test('test_el_precio_y_el_coste_vienen_del_legacy_por_tienda_y_con_cuatro_decimales', function () {
    $escena = escenario_del_catalogo_legacy();

    // La SEGUNDA tienda: la del v2, con el mismo pais que la de demostracion
    // (para que el perfil fiscal se resuelva igual).
    $pais = DB::table('stores')->where('id', $escena['store_id'])->value('country_id');

    $otra = CatalogFixture::tienda('Sucursal Norte', 'NORTE');

    DB::table('stores')->where('id', $otra->id)->update(['country_id' => $pais]);

    // La EXTRACCION de la tienda 1 del legacy, cargada en la tienda 1 del v2.
    $dirDeLaPrimera = directorio_del_catalogo_legacy();

    Artisan::call('ops:extract-legacy-catalogue', ['--store' => 1, '--out' => $dirDeLaPrimera]);
    Artisan::call('ops:import-legacy-catalogue', ['--store' => $escena['store_id'], '--dir' => $dirDeLaPrimera]);

    // Y LA EXTRACCION de la tienda 2 del legacy, cargada en la otra tienda.
    $dirDeLaSegunda = directorio_del_catalogo_legacy();

    Artisan::call('ops:extract-legacy-catalogue', ['--store' => 2, '--out' => $dirDeLaSegunda]);
    Artisan::call('ops:import-legacy-catalogue', ['--store' => $otra->id, '--dir' => $dirDeLaSegunda]);

    $primera = DB::table('product_stores')->where('store_id', $escena['store_id'])->get();
    $segunda = DB::table('product_stores')->where('store_id', $otra->id)->get();

    // El PRODUCTO 63168163 (PALTA): el legacy lo tiene a 3.2000 de coste y a
    // 3.5000 de precio en la tienda 1, y a 5.0000 y 7.5000 en la tienda 2.
    $palta = Product::query()->where('code', '63168163')->first();

    $fichaDeLaPrimera = $primera->firstWhere('product_id', $palta->id);
    $fichaDeLaSegunda = $segunda->firstWhere('product_id', $palta->id);

    expect((string) $fichaDeLaPrimera->sell_price)->toBe('3.5000')
        ->and((string) $fichaDeLaPrimera->purchase_price)->toBe('3.2000')
        ->and((string) $fichaDeLaSegunda->sell_price)->toBe('7.5000')
        ->and((string) $fichaDeLaSegunda->purchase_price)->toBe('5.0000');

    // Y EL PRECIO DEL LEGACY, QUE ES UN `float`, LLEGA COMO DECIMAL: el del
    // producto 84719278 es 3000 en el legacy, y aqui es 3000.0000.
    $portatil = $primera->firstWhere(
        'product_id',
        Product::query()->where('code', '84719278')->value('id'),
    );

    expect((string) $portatil->sell_price)->toBe('3000.0000')
        ->and((string) $portatil->purchase_price)->toBe('2500.0000');
});

/**
 * EL CATALOGO NUNCA ESCRIBE EXISTENCIAS: las traen los saldos, y dos fuentes
 * para el stock son dos verdades.
 */
test('test_el_catalogo_nunca_escribe_existencias', function () {
    $escena = escenario_del_catalogo_legacy();

    $dir = directorio_del_catalogo_legacy();

    Artisan::call('ops:extract-legacy-catalogue', ['--store' => 1, '--out' => $dir]);

    $codigo = Artisan::call('ops:import-legacy-catalogue', [
        '--store' => $escena['store_id'],
        '--dir' => $dir,
    ]);

    expect($codigo)->toBe(0);

    // El CONTADOR del legacy (89 unidades del 84719278) NO ha entrado: el
    // catalogo no toca las existencias.
    foreach (DB::table('product_stores')->where('store_id', $escena['store_id'])->get() as $ficha) {
        expect((string) $ficha->quantity_in_stock)->toBe('0.0000');
    }

    // Y NO HAY LOTES: el stock no se inventa, se cuenta.
    expect(DB::table('inventory_lots')->count())->toBe(0);
});

/**
 * LA IMPORTACION ES IDEMPOTENTE: repetirla ACTUALIZA, no duplica (ni el
 * producto, ni su ficha, ni su precio por tienda).
 */
test('test_importar_el_catalogo_dos_veces_no_duplica_nada', function () {
    $escena = escenario_del_catalogo_legacy();

    $dir = directorio_del_catalogo_legacy();

    Artisan::call('ops:extract-legacy-catalogue', ['--store' => 1, '--out' => $dir]);
    Artisan::call('ops:import-legacy-catalogue', ['--store' => $escena['store_id'], '--dir' => $dir]);

    $antes = [
        'products' => DB::table('products')->count(),
        'product_stores' => DB::table('product_stores')->count(),
        'categories' => DB::table('categories')->count(),
        'brands' => DB::table('brands')->count(),
        'units' => DB::table('units')->count(),
    ];

    $precios = DB::table('product_stores')->orderBy('product_id')->pluck('sell_price', 'product_id')->all();

    $codigo = Artisan::call('ops:import-legacy-catalogue', [
        '--store' => $escena['store_id'],
        '--dir' => $dir,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        // Y NO HA CAMBIADO NADA: ni una fila mas, ni un precio mas.
        ->and(DB::table('products')->count())->toBe($antes['products'])
        ->and(DB::table('product_stores')->count())->toBe($antes['product_stores'])
        ->and(DB::table('categories')->count())->toBe($antes['categories'])
        ->and(DB::table('brands')->count())->toBe($antes['brands'])
        ->and(DB::table('units')->count())->toBe($antes['units'])
        ->and(DB::table('product_stores')->orderBy('product_id')->pluck('sell_price', 'product_id')->all())
        ->toBe($precios)
        // Y EL COMANDO LO DICE.
        ->and($salida)->toContain('Creados: 0 | Actualizados: 0');
});

/**
 * LO QUE EL LEGACY NO IDENTIFICA, NO SE INVENTA: un producto SIN CODIGO no se
 * puede traer (el v2 lo identifica por codigo) y dos productos con el MISMO
 * codigo no se pueden distinguir. Los dos se DICEN.
 */
test('test_un_producto_sin_codigo_o_con_codigo_repetido_no_se_inventa', function () {
    $escena = escenario_del_catalogo_legacy();

    $dir = directorio_del_catalogo_legacy();

    $codigo = Artisan::call('ops:extract-legacy-catalogue', ['--store' => 1, '--out' => $dir]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0)
        // Y LO DICE, CON NOMBRE.
        ->and($salida)->toContain('PRODUCTO SIN CODIGO')
        ->and($salida)->toContain('REPETIDO');

    Artisan::call('ops:import-legacy-catalogue', ['--store' => $escena['store_id'], '--dir' => $dir]);

    // Los NUEVE productos del legacy: menos el que no tiene codigo, menos los
    // dos que lo comparten.
    expect(DB::table('products')->count())->toBe(6)
        ->and(DB::table('products')->where('code', 'REPETIDO')->count())->toBe(0);
});

/**
 * EL CATALOGO PROPIO DE LA APLICACION NO SE COPIA: SE TRADUCE. El legacy lo
 * tiene en ingles y el v2 en espanol, asi que se mapea por su equivalencia, y
 * lo que no se puede mapear SE DICE EN VOZ ALTA.
 */
test('test_el_catalogo_propio_del_legacy_se_mapea_y_los_ingleses_no_se_copian', function () {
    $escena = escenario_del_catalogo_legacy();

    // Una tienda que NO es la de demostracion: sus medios de pago no estan
    // seedados, asi que los tiene que traer la importacion.
    $otra = CatalogFixture::tienda('Sucursal Norte', 'NORTE');

    $dir = directorio_del_catalogo_legacy();

    Artisan::call('ops:extract-legacy-catalogue', ['--store' => 1, '--out' => $dir]);

    $codigo = Artisan::call('ops:import-legacy-catalogue', [
        '--store' => $otra->id,
        '--dir' => $dir,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0);

    // 1. NINGUN NOMBRE EN INGLES DEL LEGACY SE CUELA EN EL v2.
    expect(DB::table('expense_categories')->where('name', 'Employee Salary')->count())->toBe(0)
        ->and(DB::table('expense_categories')->where('name', 'Product Purchase')->count())->toBe(0)
        ->and(DB::table('income_sources')->where('name', 'Sell')->count())->toBe(0)
        ->and(DB::table('income_sources')->where('name', 'Others')->count())->toBe(0)
        ->and(DB::table('payment_methods')->where('name', 'Bkash')->count())->toBe(0)
        ->and(DB::table('payment_methods')->where('name', 'VISA')->count())->toBe(0);

    // 2. Y LO QUE NO SE PUDO MAPEAR SE DICE, CON SU NOMBRE.
    expect($salida)->toContain('SIN MAPEAR')
        ->and($salida)->toContain('Bkash')
        ->and($salida)->toContain('VISA')
        ->and($salida)->toContain('Employee Salary')
        ->and($salida)->toContain('Sell');

    // 3. Y LO QUE SI SE MAPEO, TIENE SU VINCULO CON LA TIENDA: sin el, la caja
    //    de esa tienda no tiene con que cobrar.
    $efectivo = DB::table('payment_methods')->where('code', 'EFECTIVO')->value('id');

    expect($efectivo)->not->toBeNull()
        ->and(DB::table('payment_method_stores')
            ->where('payment_method_id', $efectivo)
            ->where('store_id', $otra->id)
            ->count())->toBe(1);
});

/**
 * EL IMPUESTO DEL LEGACY SE RESUELVE POR SU EQUIVALENCIA (el v2 no guarda un
 * porcentaje en el producto, sino una CATEGORIA), y el desajuste de
 * porcentajes SE AVISA: el porcentaje lo declara el perfil fiscal del v2.
 */
test('test_el_impuesto_del_legacy_se_resuelve_por_equivalencia_y_el_desajuste_se_avisa', function () {
    $escena = escenario_del_catalogo_legacy();

    $dir = directorio_del_catalogo_legacy();

    Artisan::call('ops:extract-legacy-catalogue', ['--store' => 1, '--out' => $dir]);

    $codigo = Artisan::call('ops:import-legacy-catalogue', [
        '--store' => $escena['store_id'],
        '--dir' => $dir,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0);

    // La CATEGORIA FISCAL del v2 (la 'gravable' del perfil de la tienda) es la
    // que se le pone a la ficha: el legacy lo guarda POR TIENDA.
    $ficha = DB::table('product_stores')
        ->where('store_id', $escena['store_id'])
        ->where('product_id', Product::query()->where('code', '84719278')->value('id'))
        ->first();

    expect((int) $ficha->tax_category_id)->toBe($escena['tax_category_id']);

    // Y EL DESAJUSTE SE AVISA: el legacy cobra el 18% y el v2 el 16%.
    expect($salida)->toContain('18')
        ->and($salida)->toContain('16');
});

/**
 * UN COSTE A CERO NO ES UN COSTE: se traslada tal cual (que es lo que dice el
 * legacy) y se AVISA.
 */
test('test_un_coste_a_cero_no_es_un_coste_y_se_avisa', function () {
    $escena = escenario_del_catalogo_legacy();

    $dir = directorio_del_catalogo_legacy();

    Artisan::call('ops:extract-legacy-catalogue', ['--store' => 1, '--out' => $dir]);

    $codigo = Artisan::call('ops:import-legacy-catalogue', [
        '--store' => $escena['store_id'],
        '--dir' => $dir,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(0);

    // El producto 41137501 (PAVO) tiene el coste a CERO en el legacy.
    $ficha = DB::table('product_stores')
        ->where('store_id', $escena['store_id'])
        ->where('product_id', Product::query()->where('code', '41137501')->value('id'))
        ->first();

    expect((string) $ficha->purchase_price)->toBe('0.0000')
        ->and($salida)->toContain('coste del legacy es CERO');
});

/**
 * LA IMPORTACION ES ATOMICA: un error en una linea aborta el fichero entero
 * (o entra todo el fichero o no entra nada).
 */
test('test_la_importacion_del_catalogo_es_atomica', function () {
    $escena = escenario_del_catalogo_legacy();

    $dir = directorio_del_catalogo_legacy();

    Artisan::call('ops:extract-legacy-catalogue', ['--store' => 1, '--out' => $dir]);

    // Un fichero con un precio que no es un importe.
    file_put_contents(
        $dir.'/products.csv',
        "code,name,type,category_code,brand_code,unit_code,tax_code,price,cost,tax_rate\n"
        ."X-1,Producto roto,product,,,,,NO-ES-UN-IMPORTE,1.0000,\n"
    );

    $codigo = Artisan::call('ops:import-legacy-catalogue', [
        '--store' => $escena['store_id'],
        '--dir' => $dir,
    ]);
    $salida = Artisan::output();

    expect($codigo)->toBe(1)
        ->and($salida)->toContain('no ha entrado nada')
        // Y NADA HA ENTRADO: ni el producto, ni las taxonomias que ya se
        // habian escrito en la misma transaccion.
        ->and(DB::table('products')->count())->toBe(0)
        ->and(DB::table('categories')->count())->toBe(0)
        ->and(DB::table('product_stores')->count())->toBe(0);
});
