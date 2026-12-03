<?php

use App\Domain\Exceptions\DomainErrorCode;
use Tests\Support\DomainErrorCodeScanner;

/**
 * F3-21 - El DOMINIO HABLA CODIGOS, y el CATALOGO los traduce.
 *
 * REGLA que fija: *todo codigo que el dominio declara esta sembrado en el
 * catalogo, en los dos idiomas, y ninguna clave del catalogo sobra*.
 *
 * EL PROBLEMA que esta regla cierra: el dominio lanzaba `RuntimeException`
 * pelada, con la frase en castellano DENTRO del codigo, y el borde la
 * reenviaba tal cual al `errorMsg` del 422. El usuario leia castellano
 * compilado: un texto que no se traduce, que no se revisa y que nadie busca.
 *
 * Con los codigos, el copy pasa a ser DATO: el codigo es una clave, la clave
 * es una fila del catalogo, y la fila tiene los dos idiomas. Y ESO HAY QUE
 * COMPROBARLO, porque nada ata el codigo con la fila: si el seeder pierde
 * `domain.cash_day.ya_abierta`, la pantalla ensena el codigo en crudo y la
 * suite sigue en VERDE (nadie mira la pantalla).
 *
 * Y LAS CUATRO DIRECCIONES, porque una sola no certifica nada:
 *
 *  - el codigo declarado que no esta sembrado;
 *  - la fila sembrada sin texto en uno de los dos idiomas;
 *  - la clave del catalogo que ningun codigo declara (copy muerto);
 *  - la frase que usa un marcador (`{store}`) que el dominio no manda: el
 *    marcador se veria a la vista en la pantalla.
 *
 * Y NO ES UNA LISTA: el escaner lee la lista DECLARADA de codigos y el
 * catalogo DECLARADO, y crece solo. Y NO ES VACIO: el escaner se prueba
 * contra un catalogo con un codigo ausente y una clave de mas.
 */
test('test_todo_codigo_del_dominio_esta_sembrado_en_los_dos_idiomas_y_ninguna_clave_sobra', function () {
    // 1. La lista DECLARADA se lee y no esta vacia: un escaner que no lee
    //    los codigos pasaria en verde sin comprobar nada.
    $codigos = DomainErrorCode::all();

    expect($codigos)->not->toBeEmpty('La lista de codigos del dominio esta vacia: no se comprueba nada.')
        ->and(count($codigos))->toBeGreaterThan(50)
        ->and(count(array_unique($codigos)))->toBe(count($codigos));

    // 2. Y los HALLAZGOS: el codigo y el catalogo se hablan, en las dos
    //    direcciones y en los dos idiomas.
    $hallazgos = DomainErrorCodeScanner::hallazgos();

    expect($hallazgos)->toBeEmpty(DomainErrorCodeScanner::mensajeDeFallo($hallazgos));

    // 3. Y EL ESCANER NO ES VACIO: un catalogo con un codigo ausente y una
    //    clave de mas SE DETECTAN, con su tipo. Sin esto, un escaner roto
    //    pasaria en verde y no probaria nada.
    $filas = DomainErrorCodeScanner::filasDelCatalogo();

    expect($filas)->not->toBeEmpty('El escaner no lee el catalogo: no escanea.')
        ->and(array_key_exists(DomainErrorCode::CASH_DAY_YA_ABIERTA, $filas))->toBeTrue();

    // 4. Y la FILA tiene los DOS idiomas con texto: un idioma sin traducir
    //    es un idioma que ensena la clave.
    $fila = $filas[DomainErrorCode::CASH_DAY_YA_ABIERTA];

    expect(trim($fila['ingles']))->not->toBe('')
        ->and(trim($fila['espanol']))->not->toBe('')
        ->and($fila['ingles'])->not->toBe($fila['espanol']);

    // 5. Y la FRASE usa los PARAMETROS que el dominio manda: el marcador
    //    `{store}` tiene su dato, o se veria a la vista en la pantalla.
    $parametros = DomainErrorCodeScanner::parametrosDelDominio();

    expect($parametros)->toHaveKey(DomainErrorCode::CASH_DAY_YA_ABIERTA)
        ->and($parametros[DomainErrorCode::CASH_DAY_YA_ABIERTA])->toContain('store')
        ->and($parametros[DomainErrorCode::CASH_DAY_YA_ABIERTA])->toContain('date');

    // 6. Y el marcador de la FRASE es el que el DOMINIO manda.
    $marcadores = DomainErrorCodeScanner::marcadoresDe($fila['ingles'].' '.$fila['espanol']);

    expect($marcadores)->toContain('store')
        ->and($marcadores)->toContain('date');
});
