<?php

namespace Tests\Support;

use Illuminate\Database\Seeder;

/**
 * LA SEMILLA DE LA SUITE: el CATALOGO de la i18n y el MAPA de traduccion del
 * sync, y nada mas.
 *
 * QUE CORRE ESTA SEMILLA: la de `RefreshDatabase`. El `migrate:fresh` que la
 * suite hace al empezar lleva `--seeder=<esta clase>`, y eso siembra el
 * catalogo **UNA VEZ POR SUITE**, CONFIRMADO (fuera de la transaccion que
 * envuelve cada prueba, que se revierte).
 *
 * Y SOLO ESTOS DOS: la semilla de la tienda de demostracion NO entra. La suite
 * necesita el CATALOGO (el copy es DATO y sin el las pantallas enseñan la
 * clave), no la tienda: la tienda de demostracion es de otra unidad.
 *
 * Y POR QUE EL MAPA DEL SYNC VIENE CON EL: el mapa de traduccion del legacy
 * (`legacy_translation_map`) es DATO sembrado, como el catalogo, y el traductor
 * del sync lo lee de ahi. Son DOS tablas (`language_translations` y
 * `legacy_translation_map`), y las dos se siembran juntas porque las dos son
 * de la suite y un `TRUNCATE` se lleva las dos.
 */
class SuiteCatalogSeeder extends Seeder
{
    /**
     * Siembra el catalogo y el mapa de traduccion del sync.
     */
    public function run(): void
    {
        SuiteCatalog::sembrar();
    }
}
