<?php

/**
 * F3-57 — EL CSS TERMICO VIVE EN UN SOLO SITIO.
 *
 * Reglas que fija:
 *
 *  - EL PAPEL TERMICO (80 mm, la tipografia, el contenedor) es el MISMO para el
 *    Z y para el comprobante fiscal, porque salen por la MISMA impresora. Y su
 *    CSS estaba COPIADO en las dos vistas: una copia se queda vieja y las dos
 *    acaban dejando de ser el mismo papel.
 *  - Y AHORA VIVE EN LOS PARTIALS COMPARTIDOS: cada vista lo incluye y
 *    conserva SUS reglas propias encima (las del Z y las del comprobante).
 *  - Y EL CSS QUE SALE ES EL MISMO QUE SALIA ANTES: reglas y orden. El bloque
 *    de impresion va DESPUES de las reglas de cada documento, y por eso es un
 *    partial aparte (un solo include lo moveria antes).
 */
test('test_el_css_termico_compartido_vive_en_los_partials_y_cada_documento_conserva_el_suyo', function () {
    $parcial = resource_path('views/partials/thermal-paper.blade.php');
    $impresion = resource_path('views/partials/thermal-print.blade.php');

    // 1. Los DOS partials existen: la base del papel y el bloque de impresion.
    expect(file_exists($parcial))->toBeTrue()
        ->and(file_exists($impresion))->toBeTrue();

    $z = file_get_contents(resource_path('views/cash/z.blade.php'));
    $c = file_get_contents(resource_path('views/receipts/show.blade.php'));

    // 2. LAS DOS VISTAS LOS USAN.
    expect($z)->toContain("@include('partials.thermal-paper')")
        ->and($c)->toContain("@include('partials.thermal-paper')")
        ->and($z)->toContain("@include('partials.thermal-print')")
        ->and($c)->toContain("@include('partials.thermal-print')");

    // 3. Y NINGUNA DE LAS DOS VISTAS VUELVE A COPIAR LA BASE: si la copia,
    //    el partial deja de ser la verdad y las dos vuelven a ser papeles
    //    distintos.
    expect($z)->not->toContain('@page')
        ->and($c)->not->toContain('@page');

    // 4. Y CADA DOCUMENTO CONSERVA SUS REGLAS PROPIAS.
    expect($z)->toContain('.z__denomination')
        ->and($c)->toContain('.receipt__party');
});
