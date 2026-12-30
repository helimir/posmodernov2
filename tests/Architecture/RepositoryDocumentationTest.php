<?php

/**
 * 0.9.9 — cada decisión estructural queda documentada.
 *
 * Regla que fija: *cada decisión estructural queda documentada*. El repositorio
 * expone los ADR de la fase (uno por decisión) y el README de arranque.
 *
 * El test comprueba la EXISTENCIA y la FORMA de cada ADR (estado, decisión,
 * contexto y consecuencias), no su redacción: un ADR que no dice por qué se
 * decidió lo que se decidió no documenta nada.
 *
 * Y EL RECUENTO ESTA ESCRITO, Y NO ES UN "HAY VARIOS": el septimo ADR es el
 * del pedido (ADR-0007, F3-67), que lo reimplanta como entidad de primera
 * clase, el octavo es el del PRESTAMO (ADR-0008, F3-68), que lo implanta como
 * un credito de primera clase, y el noveno es el del SMS (ADR-0009, F3-79), que
 * lo implanta como un OUTBOX con el transporte por interfaz. Un ADR que se
 * cuelga sin que nadie lo account es una decision estructural sin documentar.
 */
test('test_el_repositorio_contiene_los_nueve_adr_y_el_readme_de_arranque', function () {
    // 1. Los NUEVE ADR, uno por cada decisión estructural de la fase.
    $adrs = glob(base_path('docs/adr/*.md')) ?: [];

    expect($adrs)->toHaveCount(9);

    foreach ($adrs as $adr) {
        $contenido = (string) file_get_contents($adr);

        // El estado: la decisión está ACEPTADA.
        expect($contenido)->toContain('**Estado**: Aceptado');

        // Y las tres partes: el motivo (contexto), la decisión y sus
        // consecuencias.
        expect($contenido)->toContain('## Contexto')
            ->and($contenido)->toContain('## Decisión')
            ->and($contenido)->toContain('## Consecuencias');
    }

    // 2. Y el README de arranque, con las precondiciones y las credenciales.
    $readme = base_path('README.md');

    expect(file_exists($readme))->toBeTrue('El repositorio no tiene README de arranque.');

    $contenido = (string) file_get_contents($readme);

    expect($contenido)->toContain('npm ci')
        ->and($contenido)->toContain('npm run build')
        ->and($contenido)->toContain('php artisan migrate:fresh --seed')
        ->and($contenido)->toContain('test@example.com')
        ->and($contenido)->toContain('PostgreSQL')
        ->and($contenido)->toContain('Redis');
});
