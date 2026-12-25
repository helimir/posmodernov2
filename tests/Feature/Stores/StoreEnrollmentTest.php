<?php

use App\Domain\Accounting\ChartOfAccounts;
use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Stores\BusinessStores;
use App\Domain\Stores\StoreEnrollment;
use App\Models\Product;
use App\Models\ProductStore;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\PosFixture;

/**
 * F3-71-b1 — EL ALTA DE UNA TIENDA.
 *
 * REGLA que fija: *una tienda se da de alta con su RELOJ, su INSCRIPCION
 * FISCAL, su PLAN DE CUENTAS y su MEDIO DE PAGO EN EFECTIVO*. Antes de esta
 * unidad el unico camino era el SQL.
 *
 * Y LAS CINCO PIEZAS, Y POR QUE CADA UNA:
 *
 *  - el NOMBRE y el CODIGO NATURAL (`code_name`), que es su clave natural;
 *  - el PAIS, del que salen la MONEDA y el PERFIL FISCAL;
 *  - la CONFIGURACION (`store_settings`), con la zona horaria del pais: el
 *    reloj del negocio es un dato de la tienda;
 *  - la INSCRIPCION FISCAL (el identificativo del emisor), sin la cual el
 *    comprobante sale con el identificativo en `null` (art. 8.4);
 *  - el PLAN DE CUENTAS por defecto, sin el cual la caja no cobra; y el MEDIO
 *    DE PAGO EN EFECTIVO, sin el cual la caja no cobra en efectivo.
 *
 * Y LA TIENDA DE DEMOSTRACION SIGUE SIENDO LA DE DEMOSTRACION: su codigo
 * natural no se puede tomar, y la regla de que tienda cuenta es la de
 * `BusinessStores` (F3-61 y F3-62), que no se toca.
 */

/**
 * El PAIS de la tienda: el venezolano, que es el que tiene perfil vigente.
 */
function pais_de_la_tienda(): int
{
    return (int) DB::table('countries')->where('iso_code', 'VE')->value('id');
}

/**
 * La tienda se da de alta con su reloj, su inscripcion fiscal y su plan.
 */
test('test_una_tienda_se_da_de_alta_con_su_reloj_su_inscripcion_fiscal_y_su_plan_de_cuentas', function () {
    PosFixture::escenario();

    $pais = pais_de_la_tienda();

    $tienda = (new StoreEnrollment(DB::connection()))->enroll(
        name: 'Sucursal Norte',
        codeName: 'NORTE',
        countryId: $pais,
        taxId: 'J-12345678-9',
    );

    // 1. LA TIENDA: su nombre, su codigo natural, su pais y su perfil.
    $fila = DB::table('stores')->where('id', $tienda)->first();

    expect($fila)->not->toBeNull('La tienda no se dio de alta.')
        ->and((string) $fila->name)->toBe('Sucursal Norte')
        ->and((string) $fila->code_name)->toBe('NORTE')
        ->and((int) $fila->country_id)->toBe($pais)
        ->and((bool) $fila->status)->toBeTrue();

    // Y DECLARA su perfil fiscal: el regimen de la tienda es un dato de la
    // tienda, y es el vigente de su pais (el mismo resolutor que usa la caja).
    $perfilId = (int) DB::table('fiscal_profiles')
        ->where('country_id', $pais)
        ->whereNull('effective_to')
        ->orderByDesc('id')
        ->value('id');

    expect((int) $fila->fiscal_profile_id)->toBe($perfilId);

    // 2. EL RELOJ: el de la tienda, y el del PAIS.
    $ajustes = DB::table('store_settings')->where('store_id', $tienda)->first();

    expect($ajustes)->not->toBeNull('La tienda no tiene configuracion.')
        ->and((string) $ajustes->timezone)->toBe('America/Caracas');

    // 3. LA INSCRIPCION FISCAL: el identificativo del emisor, con el esquema
    //    que declara su perfil.
    $inscripcion = DB::table('store_fiscal_registrations')->where('store_id', $tienda)->first();

    $esquema = DB::table('fiscal_profiles')->where('id', $perfilId)->value('id_scheme_code');

    expect($inscripcion)->not->toBeNull('La tienda no tiene inscripcion fiscal.')
        ->and((string) $inscripcion->tax_id)->toBe('J-12345678-9')
        ->and((string) $inscripcion->tax_id_scheme)->toBe((string) $esquema)
        ->and((bool) $inscripcion->is_primary)->toBeTrue();

    // 4. EL PLAN DE CUENTAS por defecto: los nueve roles, con su codigo. Sin
    //    el, la caja no resuelve las cuentas y no cobra.
    $plan = new ChartOfAccounts(DB::connection());

    expect($plan->plan($tienda))->toBe([
        'cash' => '1100000',
        'receivable' => '1200000',
        'revenue' => '4010000',
        'tax_payable' => '2110000',
        'liability' => '2100000',
        'equity' => '3100000',
        'inventory' => '1300000',
        'gift_card_liability' => '2120000',
        'inventory_in_transit' => '1310000',
    ])->and($plan->missingRoles($tienda))->toBe([]);

    // 5. Y EL MEDIO DE PAGO EN EFECTIVO: sin el, la caja no cobra en efectivo.
    $medio = DB::table('payment_method_stores')
        ->join('payment_methods', 'payment_methods.id', '=', 'payment_method_stores.payment_method_id')
        ->where('payment_method_stores.store_id', $tienda)
        ->where('payment_methods.type', 'cash')
        ->first();

    expect($medio)->not->toBeNull('La tienda no tiene medio de pago en efectivo.')
        ->and((string) $medio->status)->toBe('active');
});

/**
 * La tienda dada de alta es una TIENDA DEL NEGOCIO, y la de demostracion
 * sigue siendo la de demostracion: la regla de que tienda cuenta es la de
 * `BusinessStores` y no se toca.
 */
test('test_la_tienda_dada_de_alta_es_del_negocio_y_la_de_demostracion_sigue_siendolo', function () {
    PosFixture::escenario();

    $tienda = (new StoreEnrollment(DB::connection()))->enroll(
        name: 'Sucursal Norte',
        codeName: 'NORTE',
        countryId: pais_de_la_tienda(),
        taxId: 'J-12345678-9',
    );

    $negocio = (new BusinessStores(DB::connection()))->ofTheBusiness();

    expect($negocio['stores'])->toHaveCount(1)
        ->and((int) $negocio['stores'][0]['id'])->toBe($tienda)
        // Y la de demostracion sigue EXCLUIDA: sus saldos no se certifican
        // nunca, y la cuenta es la misma de siempre.
        ->and($negocio['demo_excluded'])->toBe(1);
});

/**
 * EL CODIGO NATURAL es la clave natural de la tienda: no se puede repetir.
 */
test('test_el_codigo_natural_repetido_no_da_de_alta_una_segunda_tienda', function () {
    PosFixture::escenario();

    $alta = (new StoreEnrollment(DB::connection()))->enroll(
        name: 'Sucursal Norte',
        codeName: 'NORTE',
        countryId: pais_de_la_tienda(),
        taxId: 'J-12345678-9',
    );

    expect($alta)->toBeGreaterThan(0);

    try {
        (new StoreEnrollment(DB::connection()))->enroll(
            name: 'Sucursal Sur',
            codeName: 'NORTE',
            countryId: pais_de_la_tienda(),
            taxId: 'J-98765432-1',
        );

        $this->fail('El alta acepto un codigo natural que ya estaba en uso.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::STORES_CODIGO_REPETIDO);
    }

    // Y NO SE HA CREADO UNA SEGUNDA TIENDA: el alta es de todo o de nada.
    expect(DB::table('stores')->where('code_name', 'NORTE')->count())->toBe(1);
});

/**
 * EL CODIGO NATURAL se NORMALIZA: en mayusculas y sin espacios, como los
 * codigos contables.
 *
 * Y EL MOTIVO: un codigo tecleado de dos maneras es dos tiendas, y la clave
 * natural tiene que ser la misma. Sin esta regla, "Sucursal Norte" y
 * "SUCURSALNORTE" serian dos tiendas del negocio con la misma intention.
 */
test('test_el_codigo_natural_se_normaliza_en_mayusculas_y_sin_espacios', function () {
    PosFixture::escenario();

    $tienda = (new StoreEnrollment(DB::connection()))->enroll(
        name: 'Sucursal Norte',
        codeName: '  sucursal norte ',
        countryId: pais_de_la_tienda(),
        taxId: 'J-12345678-9',
    );

    expect((string) DB::table('stores')->where('id', $tienda)->value('code_name'))->toBe('SUCURSALNORTE');

    // Y EL MISMO codigo, escrito de otra manera, NO es una segunda tienda.
    try {
        (new StoreEnrollment(DB::connection()))->enroll(
            name: 'Sucursal Norte (otra)',
            codeName: 'Sucursal  Norte',
            countryId: pais_de_la_tienda(),
            taxId: 'J-98765432-1',
        );

        $this->fail('El alta acepto un codigo natural que ya estaba en uso.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::STORES_CODIGO_REPETIDO);
    }
});

/**
 * El codigo natural de la tienda DE DEMOSTRACION no se puede tomar: la demo
 * seguiria siendo la de demostracion, y el negocio tendria una tienda de
 * mentira.
 */
test('test_el_codigo_natural_de_la_demostracion_no_se_puede_tomar', function () {
    PosFixture::escenario();

    try {
        (new StoreEnrollment(DB::connection()))->enroll(
            name: 'Sucursal Norte',
            codeName: BusinessStores::DEMO_CODE_NAME,
            countryId: pais_de_la_tienda(),
            taxId: 'J-12345678-9',
        );

        $this->fail('El alta acepto el codigo natural de la tienda de demostracion.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::STORES_CODIGO_DE_DEMOSTRACION);
    }

    expect(DB::table('stores')->where('name', 'Sucursal Norte')->count())->toBe(0);
});

/**
 * Un pais SIN perfil fiscal vigente NO da de alta una tienda: sin regimen no
 * hay serie de documento, y una tienda sin serie no cobra.
 */
test('test_un_pais_sin_perfil_fiscal_vigente_no_da_de_alta_una_tienda', function () {
    PosFixture::escenario();

    $pais = (int) DB::table('countries')->insertGetId([
        'iso_code' => 'XX',
        'name' => 'Pais sin perfil fiscal',
        'locale' => 'es-XX',
        'timezone' => 'UTC',
        'default_currency_id' => null,
        'phone_format' => '+00',
        'document_id_format' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    try {
        (new StoreEnrollment(DB::connection()))->enroll(
            name: 'Sucursal Sin Perfil',
            codeName: 'SIN-PERFIL',
            countryId: $pais,
            taxId: 'J-12345678-9',
        );

        $this->fail('El alta acepto un pais sin perfil fiscal vigente.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::STORES_PAIS_SIN_PERFIL_VIGENTE);
    }

    // Y NO QUEDA UNA TIENDA A MEDIAS: el alta es de todo o de nada.
    expect(DB::table('stores')->where('code_name', 'SIN-PERFIL')->count())->toBe(0);
});

/**
 * LA PUERTA DEL ARRANQUE con una tienda recien dada de alta: NO bloquea, y
 * no se esconde por que.
 *
 * Y EL MOTIVO es que una tienda recien creada NO TIENE NADA QUE CERTIFICAR:
 * ni stock, ni deudas y ni cuenta de caja. Los requisitos de la puerta son
 * lo que el negocio TIENE (mas lo que esta cargado), y una tienda nueva no
 * tiene nada de eso: la cuenta de caja es un SALDO, y un saldo lo firma una
 * persona, no el sistema.
 */
test('test_la_tienda_recien_dada_de_alta_no_bloquea_el_arranque_operativo', function () {
    PosFixture::escenario();

    (new StoreEnrollment(DB::connection()))->enroll(
        name: 'Sucursal Norte',
        codeName: 'NORTE',
        countryId: pais_de_la_tienda(),
        taxId: 'J-12345678-9',
    );

    $codigo = Artisan::call('ops:check-opening-balances');
    $salida = Artisan::output();

    // La puerta PASA: la tienda nueva no aporta ningun requisito.
    expect($codigo)->toBe(0)
        // Y NO la nombra: no hay nada que le falte.
        ->and($salida)->not->toContain('Sucursal Norte');
});

/**
 * Y LA PUERTA LA CUENTA en cuanto la tienda tiene algo que certificar: no
 * la ignora, la nombra y dice que le falta.
 */
test('test_la_puerta_del_arranque_nombra_lo_que_le_falta_a_la_tienda_recien_dada_de_alta', function () {
    PosFixture::escenario();

    $tienda = (new StoreEnrollment(DB::connection()))->enroll(
        name: 'Sucursal Norte',
        codeName: 'NORTE',
        countryId: pais_de_la_tienda(),
        taxId: 'J-12345678-9',
    );

    // La tienda NUEVA, con stock y SIN certificar.
    $producto = Product::create(['code' => 'CAFE-001', 'name' => 'Café molido']);

    ProductStore::create([
        'product_id' => $producto->id,
        'store_id' => $tienda,
        'quantity_in_stock' => '12.0000',
    ]);

    $codigo = Artisan::call('ops:check-opening-balances');
    $salida = Artisan::output();

    // La puerta BLOQUEA, y NOMBRA a la tienda y lo que le falta.
    expect($codigo)->toBe(1)
        ->and($salida)->toContain('[saldo de stock] Tienda: Sucursal Norte | Producto: Café molido');
});
