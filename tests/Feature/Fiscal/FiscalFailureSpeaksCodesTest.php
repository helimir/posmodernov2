<?php

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\FiscalProviderResolver;
use App\Support\Domain\DomainErrorResolver;
use App\Support\I18n\TranslationCatalog;
use Database\Seeders\LanguageCatalogSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\PosFixture;

/**
 * F3-24 - El MOTIVO DEL FALLO FISCAL, en CODIGO (y en el idioma del cajero).
 *
 * REGLA que fija: *el motivo de un fallo fiscal es un CODIGO del dominio, y
 * la frase que ve el cajero sale del CATALOGO*.
 *
 * EL PROBLEMA que esta regla cierra: las clases fiscales lanzaban
 * `RuntimeException` con la frase en castellano DENTRO del codigo, y el
 * corredor de emision copiaba ese mensaje a la respuesta y a la auditoria. El
 * cajero leia castellano compilado: un texto que no se traduce, que no se
 * revisa y que nadie busca. Y la auditoria guardaba una frase en un `jsonb`,
 * que no se puede consultar.
 *
 * Y LAS TRES COSAS QUE TIENEN QUE SER CIERTAS, y las tres se comprueban:
 *
 *  - el DOMINIO lanza un codigo (`domain.fiscal.*`), no una frase;
 *  - la RESPUESTA lleva el TEXTO del catalogo, en el idioma de quien esta
 *    delante de la pantalla;
 *  - la AUDITORIA lleva el codigo y sus parametros, y NO la frase.
 *
 * Y EL `sales.status = 'fiscal_failed'` NO lleva el motivo en una columna de
 * texto: el motivo es el codigo, y el codigo vive en la auditoria.
 */
beforeEach(function () {
    Cache::flush();

    // Los DOS idiomas de la maquina NO pueden decidir lo que se comprueba.
    config([
        'app.locale' => 'en',
        'i18n.fallback_locale' => 'en',
        'fiscal.emission_enabled' => true,
        'fiscal.environment' => 'testing',
    ]);

    // El CATALOGO es DATO: se siembra y se consulta.
    $this->seed(LanguageCatalogSeeder::class);
});

/**
 * El pedido de una venta de dos unidades a 25, con su pago.
 *
 * @param  array<string, int>  $escenario
 * @return array<string, mixed>
 */
function pedido_del_fallo_fiscal(array $escenario): array
{
    return [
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
    ];
}

/**
 * El perfil fiscal PERDIÃ“ el codigo nativo del estado emitido: la emision
 * falla al consolidar y la venta queda en `fiscal_failed`.
 *
 * @param  array<string, int>  $escenario
 */
function perfil_sin_vocabulario(array $escenario): void
{
    DB::table('fiscal_status_vocabularies')
        ->where('fiscal_profile_id', $escenario['profile_id'])
        ->where('generic_status', 'issued')
        ->delete();
}

/**
 * El proveedor del canal declara un TIPO que no existe: el canal no se puede
 * resolver y el cobro no llega ni a empezar.
 *
 * @param  array<string, int>  $escenario
 */
function proveedor_de_tipo_inventado(array $escenario): void
{
    $entorno = DB::table('fiscal_profile_environments')
        ->where('fiscal_profile_id', $escenario['profile_id'])
        ->orderBy('id')
        ->first();

    DB::table('fiscal_providers')
        ->where('id', (int) $entorno->provider_id)
        ->update(['kind' => 'inventado', 'updated_at' => now()]);
}

/**
 * F3-24 - El motivo del fallo fiscal que VE EL CAJERO es el TEXTO del
 * catalogo.
 *
 * REGLA que fija: *la respuesta de la API lleva la FRASE del catalogo, con
 * los parametros del dominio puestos, y no el codigo ni una frase en
 * castellano compilado*.
 */
test('test_el_motivo_del_fallo_fiscal_que_ve_el_cajero_es_el_texto_del_catalogo', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuario($escenario['store_id']);

    perfil_sin_vocabulario($escenario);

    $respuesta = $this->actingAs($usuario)->postJson('/caja/cobrar', pedido_del_fallo_fiscal($escenario));

    // 1. La venta esta COBRADA y el comprobante PENDIENTE: un fallo fiscal no
    //    puede hacer perder una venta.
    $respuesta->assertCreated();

    expect($respuesta->json('fiscal.status'))->toBe('failed');

    // 2. Y el motivo es el TEXTO del catalogo: el del codigo del dominio, con
    //    sus parametros puestos.
    $esperado = app(TranslationCatalog::class)->translateCode(
        DomainErrorCode::FISCAL_PERFIL_SIN_VOCABULARIO,
        ['profile' => (int) $escenario['profile_id'], 'status' => 'issued'],
        'en',
    );

    expect($esperado)->not->toBe('')
        ->and($respuesta->json('fiscal.message'))->toBe($esperado);

    // 3. Y NO es el codigo, ni una frase en castellano compilado, ni el
    //    diagnostico del dominio (`[codigo] parametro=valor`).
    expect($respuesta->json('fiscal.message'))
        ->not->toBe(DomainErrorCode::FISCAL_PERFIL_SIN_VOCABULARIO)
        ->not->toContain(DomainErrorCode::FISCAL_PERFIL_SIN_VOCABULARIO)
        ->not->toContain('El perfil fiscal')
        ->not->toContain('perfil fiscal '.$escenario['profile_id'].' no declara');
});

/**
 * F3-24 - El codigo del fallo fiscal se resuelve en los DOS idiomas.
 *
 * REGLA que fija: *el mismo codigo dice dos cosas distintas segun el idioma
 * de quien esta delante de la pantalla*.
 */
test('test_el_codigo_del_fallo_fiscal_se_resuelve_en_los_dos_idiomas', function () {
    $fallo = new DomainException(
        DomainErrorCode::FISCAL_PERFIL_SIN_VOCABULARIO,
        ['profile' => 7, 'status' => 'issued'],
    );

    $catalogo = app(TranslationCatalog::class);

    $ingles = $catalogo->translateCode(DomainErrorCode::FISCAL_PERFIL_SIN_VOCABULARIO, ['profile' => 7, 'status' => 'issued'], 'en');
    $espanol = $catalogo->translateCode(DomainErrorCode::FISCAL_PERFIL_SIN_VOCABULARIO, ['profile' => 7, 'status' => 'issued'], 'es');

    // 1. Los dos idiomas DICEN cosas distintas: si fueran iguales, esta
    //    prueba no probaria nada.
    expect($ingles)->not->toBe($espanol)
        ->and($ingles)->toContain('fiscal profile')
        ->and($espanol)->toContain('perfil fiscal');

    // 2. Y el RESOLUTOR (el de la F3-21) es el que traduce: una sola verdad.
    expect(app(DomainErrorResolver::class)->resolve($fallo))->toBe($ingles)
        ->and($ingles)->toContain('7')
        ->and($ingles)->not->toContain('{profile}')
        ->and($ingles)->not->toContain('{status}');
});

/**
 * F3-24 - La auditoria del fallo fiscal guarda el CODIGO y sus PARAMETROS.
 *
 * REGLA que fija: *una auditoria es un registro de MAQUINA*. Lo que se
 * consulta es el codigo; la frase se resuelve si hace falta. Un texto en
 * castellano dentro de un `jsonb` no se puede consultar.
 */
test('test_la_auditoria_del_fallo_fiscal_guarda_el_codigo_y_sus_parametros_y_no_la_frase', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuario($escenario['store_id']);

    perfil_sin_vocabulario($escenario);

    $respuesta = $this->actingAs($usuario)->postJson('/caja/cobrar', pedido_del_fallo_fiscal($escenario));

    $respuesta->assertCreated();

    $saleId = (int) $respuesta->json('sale_id');

    // 1. La fila de la auditoria existe, con la accion y la entidad de siempre.
    $fila = DB::table('audit_logs')
        ->where('action', 'fiscal_issuance_failed')
        ->where('entity_type', 'sale')
        ->where('entity_id', $saleId)
        ->orderByDesc('id')
        ->first();

    expect($fila)->not->toBeNull('La auditoria del fallo fiscal no existe: el motivo se pierde.');

    $contexto = json_decode((string) $fila->context, true);

    // 2. Y el contexto es el CODIGO y sus PARAMETROS.
    expect($contexto)->toBeArray()
        ->and($contexto)->toHaveKey('code')
        ->and($contexto['code'])->toBe(DomainErrorCode::FISCAL_PERFIL_SIN_VOCABULARIO)
        ->and($contexto)->toHaveKey('parameters')
        ->and($contexto['parameters'])->toHaveCount(2)
        ->and($contexto['parameters'])->toHaveKey('profile')
        ->and($contexto['parameters']['profile'])->toBe((int) $escenario['profile_id'])
        ->and($contexto['parameters'])->toHaveKey('status')
        ->and($contexto['parameters']['status'])->toBe('issued');

    // 3. Y NO lleva la frase: ni la del catalogo, ni la que estaba compilada
    //    en el codigo, ni la clave `message` de antes.
    $serializado = (string) json_encode($contexto);

    expect($contexto)->not->toHaveKey('message')
        ->and($serializado)->not->toContain('The fiscal profile')
        ->and($serializado)->not->toContain('El perfil fiscal')
        ->and($serializado)->not->toContain('perfil fiscal '.$escenario['profile_id'].' no declara');
});

/**
 * F3-24 - La venta en `fiscal_failed` NO lleva el motivo en una columna de
 * texto.
 *
 * REGLA que fija: *el motivo es el codigo*. `sales.status` dice que la
 * emision fallo; el codigo dice por que, y vive en la auditoria. Una columna
 * de texto con la frase en la venta seria el castellano compilado en otro
 * sitio.
 */
test('test_la_venta_en_fiscal_failed_no_lleva_el_motivo_en_una_columna_de_texto', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuario($escenario['store_id']);

    perfil_sin_vocabulario($escenario);

    $respuesta = $this->actingAs($usuario)->postJson('/caja/cobrar', pedido_del_fallo_fiscal($escenario));

    $respuesta->assertCreated();

    $saleId = (int) $respuesta->json('sale_id');

    // 1. La venta esta en `fiscal_failed`.
    expect(DB::table('sales')->where('id', $saleId)->value('status'))->toBe('fiscal_failed');

    // 2. Y la tabla `sales` NO tiene ninguna columna de MOTIVO.
    $columnasDeMotivo = array_values(array_filter(
        Schema::getColumnListing('sales'),
        static fn (string $columna): bool => preg_match('/motivo|reason|mensaje|message|detalle|detail|error/i', $columna) === 1,
    ));

    expect($columnasDeMotivo)->toBeEmpty('La venta tiene una columna de motivo: el motivo es el codigo.');

    // 3. Y NINGUN valor de la fila lleva el codigo ni la frase.
    $valores = array_values(array_filter(
        array_map(
            static fn (mixed $valor): string => is_scalar($valor) ? (string) $valor : '',
            (array) DB::table('sales')->where('id', $saleId)->first(),
        ),
        static fn (string $valor): bool => $valor !== '',
    ));

    $texto = implode(' | ', $valores);

    expect($texto)->toContain('fiscal_failed')
        ->and($texto)->not->toContain(DomainErrorCode::FISCAL_PERFIL_SIN_VOCABULARIO)
        ->and($texto)->not->toContain('perfil fiscal');
});

/**
 * F3-24 - Las clases fiscales lanzan el CODIGO del dominio.
 *
 * REGLA que fija: *el dominio fiscal habla codigos, no frases*. El resolutor
 * del canal (sin entorno de emision) lanza la clase base de la F3-21, con su
 * codigo y sus parametros.
 */
test('test_las_clases_fiscales_lanzan_el_codigo_del_dominio_y_no_una_frase', function () {
    $escenario = PosFixture::escenario();

    // 1. El perfil SIN entorno de emision: el resolutor del canal falla con
    //    el codigo, no con la frase que estaba en el codigo.
    DB::table('fiscal_profile_environments')
        ->where('fiscal_profile_id', $escenario['profile_id'])
        ->delete();

    try {
        (new FiscalProviderResolver(DB::connection()))->resolve($escenario['document_series_id']);

        $this->fail('El resolutor del canal no fallo: el perfil no tiene entorno de emision.');
    } catch (DomainException $fallo) {
        expect($fallo->errorCode())->toBe(DomainErrorCode::FISCAL_PERFIL_SIN_ENTORNO)
            ->and($fallo->parameters())->toBe([
                'profile' => (int) $escenario['profile_id'],
                'environment' => 'testing',
            ]);
    }

    // 2. Y el mensaje de la excepcion es el DIAGNOSTICO (el codigo y sus
    //    parametros), no la frase que ve el cajero.
    try {
        (new FiscalProviderResolver(DB::connection()))->resolve($escenario['document_series_id']);
    } catch (DomainException $fallo) {
        expect($fallo->getMessage())->toContain(DomainErrorCode::FISCAL_PERFIL_SIN_ENTORNO)
            ->and($fallo->getMessage())->not->toContain('no tiene ningun entorno de emision');
    }
});

/**
 * F3-24 - El `errorMsg` de la API lleva el TEXTO del catalogo.
 *
 * REGLA que fija: *la carta de error no cambia de forma, pero lo que dice sale
 * del catalogo*. Un canal que no se puede resolver responde 422 con el
 * `errorMsg` resuelto.
 */
test('test_el_error_msg_de_la_api_del_fallo_fiscal_es_el_texto_del_catalogo', function () {
    $escenario = PosFixture::escenario();
    $usuario = PosFixture::usuario($escenario['store_id']);

    proveedor_de_tipo_inventado($escenario);

    $respuesta = $this->actingAs($usuario)->postJson('/caja/cobrar', pedido_del_fallo_fiscal($escenario));

    $respuesta->assertStatus(422);

    $esperado = app(TranslationCatalog::class)->translateCode(
        DomainErrorCode::FISCAL_CANAL_DESCONOCIDO,
        ['kind' => 'inventado', 'allowed' => 'printer, pac, portal'],
        'en',
    );

    expect($respuesta->json('errorMsg'))->toBe($esperado)
        ->and($respuesta->json('errorMsg'))->not->toBe(DomainErrorCode::FISCAL_CANAL_DESCONOCIDO)
        ->and($respuesta->json('errorMsg'))->not->toContain('El proveedor')
        ->and($respuesta->json('errorMsg'))->not->toContain('declara el tipo');
});
