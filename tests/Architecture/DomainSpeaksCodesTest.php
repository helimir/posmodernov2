<?php

use Tests\Support\DomainLiteralScanner;

/**
 * F3-27 - El DOMINIO HABLA CODIGOS, ENTERO.
 *
 * REGLA que fija: *el DOMINIO no lanza una frase: lanza un CODIGO*. Y el
 * texto va donde le toca: el de una PANTALLA, al CATALOGO (en los dos
 * idiomas); el de un OPERADOR (la consola o el log), al `detail` del codigo.
 *
 * EL PROBLEMA que esta regla cierra: la F3-21 dio al dominio una excepcion
 * TIPADA con un codigo, y la F3-24 la extdio al camino de la emision. Pero
 * el INTERIOR del dominio seguia hablando en castellano: 149 `throw` con un
 * literal dentro, y el que los escribia no era el que los leia. Una frase en
 * el codigo no se traduce, no se revisa y no se busca, y NADA lo ata: una
 * frase nueva deja la suite en VERDE porque nadie mira el codigo del dominio.
 *
 * EL CRITERIO, Y POR QUE ES EL DE "QUIEN LEE EL TEXTO": una frase que una
 * persona puede leer EN UNA PANTALLA es COPY (sale del catalogo); una frase
 * que SOLO ve el operador en la consola o en el log es un DIAGNOSTICO (viaja
 * en el `detail` del codigo). El texto del COMPROBANTE FISCAL no es copy: las
 * plantillas (`ReceiptTemplate`, `ContingencyFormTemplate`) imprimen el
 * documento, y sus tokens son DATOS DEL PERFIL (F1 art. 8), no copy de la
 * aplicacion. Y la ENTREGA en segundo plano es diagnostico: su fallo no lo ve
 * ninguna persona.
 *
 * Y EL ESCANER LO VIGILA CON UNA LISTA POSITIVA: los diagnosticos son
 * legitimos (su frase va en el `detail`), y sin la lista el guardian se
 * apagaria con ellos. La lista vive en un solo sitio
 * (`DomainLiteralScanner`), y las clases que AUN lanzan su frase estan
 * tambien en ella, con su motivo: es la DEUDA con nombre.
 */
test('test_el_dominio_no_lanza_una_frase_sino_un_codigo', function () {
    // 1. El DOMINIO no lanza frases: los hallazgos son cero.
    $hallazgos = DomainLiteralScanner::hallazgos();

    expect($hallazgos)->toBeEmpty(DomainLiteralScanner::mensajeDeFallo($hallazgos));

    // 2. Y EL ESCANER NO ES VACIO: un fichero que lanza una frase SE
    //    DETECTA. Sin esto, un escaner roto pasaria en verde.
    $delFixture = array_values(array_filter(
        DomainLiteralScanner::hallazgos(base_path('tests/Fixtures')),
        static fn (array $hallazgo): bool => str_ends_with($hallazgo['ruta'], 'tests/Fixtures/DomainLiteralFixture.php')
    ));

    expect($delFixture)->not->toBeEmpty('El escaner no encuentra nada: no escanea.')
        ->and(array_map(static fn (array $h): string => $h['tipo'], $delFixture))
        ->toContain('frase-sin-codigo');
});

/**
 * Y EL CRITERIO esta ESCRITO Y POR CLASE, y el inventario dice CUANTAS
 * frases hay de cada tipo.
 *
 * Y EL INVENTARIO ES EL DEL CONTRATO: las 35 frases de la F3-27, partidas en
 * copy de pantalla y diagnostico de operador. El recuento solo BAJA: la
 * deuda con nombre se convierte en codigos, y el numero dice cuanto queda.
 */
test('test_el_criterio_de_cada_clase_del_dominio_esta_escrito_en_su_docblock', function () {
    $inventario = DomainLiteralScanner::inventario();

    // 1. El INVENTARIO: 35 frases, en los dos tipos.
    expect($inventario['total'])->toBe(35)
        ->and($inventario['copy'])->toBe(25)
        ->and($inventario['diagnostico'])->toBe(10)
        ->and($inventario['copy'] + $inventario['diagnostico'])->toBe($inventario['total']);

    // 2. Y cada clase del inventario DECLARA su tipo: el docblock es donde
    //    se lee, y el escaner lo comprueba.
    expect($inventario['clases'])->toHaveCount(10)
        ->and(array_keys($inventario['clases']))->toContain(
            'app/Domain/Fiscal/ContingencyService.php',
            'app/Domain/Fiscal/ReceiptDelivery.php'
        );
});
