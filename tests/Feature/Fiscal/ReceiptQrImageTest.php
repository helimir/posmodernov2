<?php

use App\Models\Country;
use App\Models\Currency;
use App\Models\FiscalProfile;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithoutWrappingTransaction;

/**
 * F3-06 — el QR como IMAGEN: el hueco, escrito.
 *
 * REGLA que fija: *el QR viaja como TEXTO porque el repositorio no puede
 * dibujarlo*. Hoy `fiscal_documents.qr_content` es una cadena y el papel
 * imprime esa cadena: no hay ninguna imagen de QR en ninguna parte.
 *
 * Y POR QUE SIGUE SIENDO UN HUECO, Y NO UN ARREGLO:
 *
 *  - DIBUJAR UN QR NECESITA UNA LIBRERIA. Ni `composer.json` ni
 *    `package.json` declaran ninguna, y anadir una dependencia es una
 *    DECISION DEL MANTENEDOR: este repositorio no gana dependencias por su
 *    cuenta;
 *  - LA PROVIDENCIA NO LO PIDE: el QR no figura en el texto de las dos
 *    providencias, asi que no es un requisito legal (esta verificado en el
 *    research). Su contenido es OPCIONAL POR CANAL, y lo produce el proveedor
 *    fiscal a partir de los tokens que declara el perfil.
 *  - EL CONTENIDO YA EXISTE: `LocalPrinterProvider::contenidoQr()` lo arma
 *    con los tokens que declara el perfil (`qr_required_tokens`), y sin
 *    tokens el contenido es NULO. Un QR mal hecho es PEOR que ningun QR.
 *
 * Y ESTE TEST ES LA ALARMA: cuando la libreria entre, este test falla y
 * avisa de que hay que dibujar la imagen. Es el unico sitio donde el hueco
 * esta escrito en codigo.
 */
uses(WithoutWrappingTransaction::class);

beforeEach(function () {
    DB::statement(
        'TRUNCATE users, currencies, countries, stores, products, customers, payment_methods, sales'
        .' RESTART IDENTITY CASCADE'
    );
});

afterEach(function () {
    DB::statement(
        'TRUNCATE users, currencies, countries, stores, products, customers, payment_methods, sales'
        .' RESTART IDENTITY CASCADE'
    );
});

/**
 * Una tienda con su usuario y un comprobante EMITIDO que trae contenido de QR.
 *
 * @return array<string, mixed>
 */
function escenario_del_qr(): array
{
    $currency = Currency::create([
        'code' => 'ZZA',
        'name' => 'Moneda de prueba',
        'decimals' => 2,
    ]);

    $country = Country::create([
        'iso_code' => 'ZZ',
        'name' => 'Pais de prueba',
        'default_currency_id' => $currency->id,
    ]);

    $profile = FiscalProfile::create([
        'country_id' => $country->id,
        'code' => 'ZZ_MAIN',
        'name' => 'Perfil de prueba',
        'signer_model' => 'printer',
        'default_currency_id' => $currency->id,
    ]);

    $store = Store::create(['name' => 'Tienda del QR']);

    $usuario = User::factory()->create();

    DB::table('user_stores')->insert([
        'user_id' => $usuario->id,
        'store_id' => $store->id,
        'status' => 'active',
        'sort_order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $documentId = DB::table('fiscal_documents')->insertGetId([
        'fiscal_profile_id' => $profile->id,
        'store_id' => $store->id,
        'document_type' => 'invoice',
        'status' => 'issued',
        'number' => 77,
        'issue_date' => '2026-11-04',
        'issued_at' => '2026-11-04 15:30:45+00',
        'currency_id' => $currency->id,
        'subtotal' => '50.0000',
        'tax_total' => '8.0000',
        'total_amount' => '58.0000',
        // El CONTENIDO del QR: lo produce el proveedor fiscal con los tokens
        // que declara el perfil. Aqui se pone a mano para probar el papel.
        'qr_content' => 'document_number=ZZ-00000077&control_number=00-00000077',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [
        'usuario' => $usuario,
        'store_id' => (int) $store->id,
        'document_id' => $documentId,
    ];
}

/**
 * Las DEPENDENCIAS que declara el repositorio, de PHP y de JavaScript.
 *
 * @return list<string>
 */
function dependencias_del_repositorio(): array
{
    $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);

    $package = json_decode((string) file_get_contents(base_path('package.json')), true);

    $php = array_keys((array) ($composer['require'] ?? []));
    $php = array_merge($php, array_keys((array) ($composer['require-dev'] ?? [])));

    $js = array_keys((array) ($package['dependencies'] ?? []));
    $js = array_merge($js, array_keys((array) ($package['devDependencies'] ?? [])));

    return array_merge($php, $js);
}

/**
 * El QR del comprobante se imprime como TEXTO, y el hueco de la imagen esta
 * escrito.
 *
 * REGLA que fija: *el QR no se dibuja como imagen mientras el repositorio no
 * tenga una libreria que lo dibuje*. Y lo que se imprime es el CONTENIDO, que
 * es lo que el documento declara.
 */
test('test_el_qr_del_comprobante_viaja_como_texto_mientras_el_repositorio_no_tenga_una_libreria_que_lo_dibuje', function () {
    $escenario = escenario_del_qr();

    $respuesta = $this->actingAs($escenario['usuario'])
        ->get('/comprobantes/'.$escenario['document_id']);

    $respuesta->assertOk();

    $html = $respuesta->getContent();

    // 1. El papel lleva el CONTENIDO del QR, que es lo que el documento
    //    declara.
    expect($html)->toContain('document_number=ZZ-00000077')
        ->and($html)->toContain('control_number=00-00000077');

    // 2. Y NO lleva una imagen: ninguna libreria del repositorio sabe
    //    dibujar un QR, y un QR dibujado a mano seria un QR mal hecho.
    expect($html)->not->toContain('<img')
        ->and($html)->not->toContain('data:image/png')
        ->and($html)->not->toContain('data:image/svg');

    // 3. Y EL REPOSITORIO NO DECLARA NINGUNA LIBRERIA DE QR. Esta es la
    //    alarma: cuando una entre, este test falla y hay que dibujar la
    //    imagen. Anadir una dependencia es una decision del mantenedor.
    $conQr = array_values(array_filter(
        dependencias_del_repositorio(),
        static fn (string $dependencia): bool => str_contains(strtolower($dependencia), 'qr')
            || str_contains(strtolower($dependencia), 'qrcode'),
    ));

    expect($conQr)->toBe([], 'El repositorio ya declara una libreria de QR: '
        .'hay que dibujar la imagen y cambiar este test. Las declaradas son: '
        .implode(', ', $conQr));
});
