<?php

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Support\Domain\DomainErrorResolver;
use App\Support\I18n\TranslationCatalog;
use Database\Seeders\LanguageCatalogSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * F3-21 - El BORDE resuelve el CODIGO del dominio con el CATALOGO.
 *
 * REGLA que fija: *el `errorMsg` del 422 es el TEXTO del catalogo, con los
 * parametros del dominio interpolados*.
 *
 * EL PROBLEMA que esta regla cierra: el dominio lanzaba `RuntimeException`
 * pelada y el borde reenviaba su mensaje tal cual. El usuario leia castellano
 * compilado. Con el codigo, el texto sale del catalogo: se traduce, se
 * revisa y se busca.
 *
 * Y EL CONTRATO NO CAMBIA: la carta de error sigue siendo
 * `{"errorMsg": "..."}` con un 422. Lo que cambia es DE DONDE sale el texto.
 *
 * Y LOS TRES CASOS que el resolutor tiene que acertar:
 *
 *  - el codigo esta en el catalogo: sale la FRASE, en el idioma activo, con
 *    los parametros puestos;
 *  - el codigo NO esta en el catalogo: sale el CODIGO (visible, nunca
 *    vacio), porque un fallo sin texto es un fallo sin informacion;
 *  - la frase usa un marcador que el dominio no manda: el marcador se VE.
 *    Es mejor que un texto mudo, y el escaner lo avisa.
 */
beforeEach(function () {
    Cache::flush();

    // Los DOS idiomas de la maquina NO pueden decidir lo que se comprueba.
    config([
        'app.locale' => 'en',
        'i18n.fallback_locale' => 'en',
    ]);

    // El CATALOGO es DATO: se siembra y se consulta.
    $this->seed(LanguageCatalogSeeder::class);
});

/**
 * F3-21 - El codigo del DOMINIO se resuelve con el CATALOGO.
 *
 * REGLA que fija: *el texto que ve la persona sale del catalogo, con los
 * parametros del dominio dentro*.
 */
test('test_el_codigo_del_dominio_se_resuelve_con_el_texto_del_catalogo', function () {
    $fallo = new DomainException(
        DomainErrorCode::CASH_DAY_YA_ABIERTA,
        ['store' => 7, 'date' => '2026-12-03'],
    );

    $texto = app(DomainErrorResolver::class)->resolve($fallo);

    // 1. Y el texto es el del CATALOGO, no el codigo.
    expect($texto)->not->toBe(DomainErrorCode::CASH_DAY_YA_ABIERTA)
        ->and($texto)->toContain('7')
        ->and($texto)->toContain('2026-12-03')
        ->and($texto)->not->toContain('{store}')
        ->and($texto)->not->toContain('{date}');

    // 2. Y el texto es el MISMO que el que resuelve el catalogo: una sola
    //    verdad, y no dos copias del interpolador.
    $catalogo = app(TranslationCatalog::class);

    expect($texto)->toBe($catalogo->translateCode(
        DomainErrorCode::CASH_DAY_YA_ABIERTA,
        ['store' => 7, 'date' => '2026-12-03'],
    ));
});

/**
 * F3-21 - El codigo se resuelve en el IDIOMA ACTIVO, en los dos.
 *
 * REGLA que fija: *el mismo codigo dice dos cosas distintas segun el idioma
 * de quien esta delante de la pantalla*.
 */
test('test_el_codigo_del_dominio_se_resuelve_en_los_dos_idiomas', function () {
    $fallo = new DomainException(
        DomainErrorCode::CASH_DAY_YA_ABIERTA,
        ['store' => 7, 'date' => '2026-12-03'],
    );

    $catalogo = app(TranslationCatalog::class);

    $ingles = $catalogo->translateCode(DomainErrorCode::CASH_DAY_YA_ABIERTA, ['store' => 7, 'date' => '2026-12-03'], 'en');
    $espanol = $catalogo->translateCode(DomainErrorCode::CASH_DAY_YA_ABIERTA, ['store' => 7, 'date' => '2026-12-03'], 'es');

    // Los dos idiomas DICEN cosas distintas: si fueran iguales, esta prueba
    // no probaria nada.
    expect($ingles)->not->toBe($espanol)
        ->and($ingles)->toContain('cash register')
        ->and($espanol)->toContain('caja');
});

/**
 * F3-21 - Un codigo que NO esta en el catalogo se ve COMO CODIGO.
 *
 * REGLA que fija: *el codigo es VISIBLE y nunca vacio*. Un fallo sin texto es
 * un fallo sin informacion, y el codigo es al menos algo que se puede
 * buscar. Y el escaner de codigos avisa de que ese codigo no esta sembrado.
 */
test('test_un_codigo_que_no_esta_en_el_catalogo_se_ve_como_codigo', function () {
    $fallo = new DomainException('domain.inventado.nada', ['x' => 1]);

    $texto = app(DomainErrorResolver::class)->resolve($fallo);

    expect($texto)->toBe('domain.inventado.nada')
        ->and($texto)->not->toBe('');
});

/**
 * F3-21 - El RESPALDO del dominio nunca esta vacio.
 *
 * REGLA que fija: *una excepcion del dominio que cae en un `catch` generico
 * sigue enseNando su mensaje de respaldo*. Un respaldo mudo seria un fallo
 * sin diagnostico, y el diagnostico es lo que se busca en el log.
 */
test('test_el_respaldo_del_dominio_no_esta_vacio_y_dice_el_codigo', function () {
    $sinParametros = new DomainException(DomainErrorCode::POS_SIN_TIENDA_ACTIVA);

    expect($sinParametros->getMessage())->not->toBe('')
        ->and($sinParametros->getMessage())->toContain(DomainErrorCode::POS_SIN_TIENDA_ACTIVA);

    $conParametros = new DomainException(
        DomainErrorCode::CASH_DAY_YA_ABIERTA,
        ['store' => 7, 'date' => '2026-12-03'],
    );

    expect($conParametros->getMessage())->not->toBe('')
        ->and($conParametros->getMessage())->toContain(DomainErrorCode::CASH_DAY_YA_ABIERTA)
        ->and($conParametros->getMessage())->toContain('store=7')
        ->and($conParametros->getMessage())->toContain('date=2026-12-03');
});

/**
 * F3-21 - La CARTA DE ERROR no cambia de forma.
 *
 * REGLA que fija: *el 422 con `{"errorMsg": "..."}` es el de siempre*. El
 * texto sale del catalogo, pero la carta es la misma.
 */
test('test_la_carta_de_error_sigue_siendo_el_422_con_el_error_msg', function () {
    $controlador = new class extends Controller
    {
        public function fallo(DomainException $fallo): JsonResponse
        {
            return $this->falloDelDominio($fallo);
        }
    };

    $respuesta = $controlador->fallo(new DomainException(
        DomainErrorCode::CASH_DAY_YA_ABIERTA,
        ['store' => 7, 'date' => '2026-12-03'],
    ));

    $datos = $respuesta->getData(true);

    expect($respuesta->getStatusCode())->toBe(422)
        ->and($datos)->toHaveKey('errorMsg')
        ->and((string) $datos['errorMsg'])->toContain('7');
});
