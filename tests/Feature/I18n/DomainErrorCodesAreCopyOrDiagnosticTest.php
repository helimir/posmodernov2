<?php

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Support\Domain\DomainErrorResolver;
use App\Support\I18n\TranslationCatalog;

/**
 * F3-27 - EL COPY va al CATALOGO, en los dos idiomas, y el DIAGNOSTICO
 * lleva su frase en el `detail`.
 *
 * REGLA que fija: *el texto va donde le toca*. La frase que una persona puede
 * leer EN UNA PANTALLA es COPY, y sale del CATALOGO (que la traduce); la
 * frase que SOLO ve el operador en la consola o en el log es un DIAGNOSTICO, y
 * viaja en el `detail` del codigo, que es texto libre.
 *
 * Y SON LOS DOS EJEMPLOS DE CADA CLASE: el codigo, el texto del catalogo en
 * los dos idiomas, y el `detail` del diagnostico.
 */
test('test_el_copy_de_pantalla_sale_del_catalogo_en_los_dos_idiomas_y_el_diagnostico_lleva_su_frase_en_el_detail', function () {
    $catalogo = app(TranslationCatalog::class);

    // 1. EL COPY: el codigo se resuelve contra el catalogo, en los dos
    //    idiomas, y sus PARAMETROS son los datos que la frase interpola.
    $copy = new DomainException(DomainErrorCode::FISCAL_CONTINGENCIA_NO_EXISTE, ['form' => 7]);

    expect($copy->errorCode())->toBe('domain.fiscal.contingencia.no_existe')
        ->and($copy->parameters())->toBe(['form' => 7])
        ->and($catalogo->translateCode($copy->errorCode(), $copy->parameters(), 'en'))
        ->toContain('7')
        ->and($catalogo->translateCode($copy->errorCode(), $copy->parameters(), 'es'))
        ->toContain('7')
        ->and($catalogo->translateCode($copy->errorCode(), $copy->parameters(), 'en'))
        ->not->toBe($catalogo->translateCode($copy->errorCode(), $copy->parameters(), 'es'));

    // 2. EL DIAGNOSTICO: el codigo es propio, y su frase viaja en el
    //    `detail` (texto libre, que no se traduce).
    $diagnostico = new DomainException(DomainErrorCode::DELIVERY_DIAGNOSTICO_ACUSE_INEXISTENTE, [
        'detail' => 'El acuse de entrega 12 no existe.',
    ]);

    expect($diagnostico->errorCode())->toBe('domain.delivery.diagnostico.acuse_inexistente')
        ->and($diagnostico->parameters()['detail'])->toBe('El acuse de entrega 12 no existe.')
        ->and($diagnostico->getMessage())->toContain('domain.delivery.diagnostico.acuse_inexistente')
        ->and($diagnostico->getMessage())->toContain('El acuse de entrega 12 no existe.');

    // 3. Y LOS DOS CODIGOS estan DECLARADOS, y el catalogo los tiene: un
    //    codigo sin fila ensena la clave en vez de la frase.
    expect(in_array(DomainErrorCode::FISCAL_CONTINGENCIA_NO_EXISTE, DomainErrorCode::all(), true))->toBeTrue()
        ->and(in_array(DomainErrorCode::DELIVERY_DIAGNOSTICO_ACUSE_INEXISTENTE, DomainErrorCode::all(), true))->toBeTrue()
        ->and($catalogo->translateCode(DomainErrorCode::FISCAL_CONTINGENCIA_NO_EXISTE, ['form' => 7], 'en'))
        ->not->toBe(DomainErrorCode::FISCAL_CONTINGENCIA_NO_EXISTE)
        ->and($catalogo->translateCode(DomainErrorCode::DELIVERY_DIAGNOSTICO_ACUSE_INEXISTENTE, [], 'en'))
        ->not->toBe(DomainErrorCode::DELIVERY_DIAGNOSTICO_ACUSE_INEXISTENTE);
});

/**
 * Y LA CONSOLA SIGUE SIENDO LEGIBLE: un DIAGNOSTICO se ve como EL CODIGO y
 * su `detail`.
 *
 * Y POR QUE NO SE TRADUCE: un diagnostico no lo ve ninguna pantalla (su
 * fallo ocurre en segundo plano, o lo ve el operador en la consola), y su
 * frase viaja en el `detail`, que es texto libre. Traducirlo perderia el
 * dato que lo hace util: el codigo se busca, y el `detail` dice lo que paso.
 */
test('test_un_diagnostico_se_ve_como_el_codigo_y_su_detail_y_no_como_una_frase_traducida', function () {
    $resolver = app(DomainErrorResolver::class);

    $diagnostico = new DomainException(DomainErrorCode::DELIVERY_DIAGNOSTICO_ACUSE_INEXISTENTE, [
        'detail' => 'El acuse de entrega 12 no existe.',
    ]);

    $texto = $resolver->resolve($diagnostico);

    expect($texto)->toContain('domain.delivery.diagnostico.acuse_inexistente')
        ->and($texto)->toContain('El acuse de entrega 12 no existe.');

    // Y el COPY, en cambio, sale del CATALOGO: es el texto de una pantalla.
    $copy = new DomainException(DomainErrorCode::FISCAL_CONTINGENCIA_NO_EXISTE, ['form' => 7]);

    expect($resolver->resolve($copy))->not->toContain('domain.fiscal.contingencia.no_existe')
        ->and($resolver->resolve($copy))->toContain('7');
});
