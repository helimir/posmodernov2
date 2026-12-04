<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\SuiteCatalogSeeder;

abstract class TestCase extends BaseTestCase
{
    /**
     * LA SEMILLA DE LA SUITE: lo que la base de pruebas tiene SIEMPRE.
     *
     * `RefreshDatabase` migra la base UNA VEZ por proceso, y este es el
     * seeder que corre con ella: el CATALOGO de la i18n y el MAPA de
     * traduccion del sync.
     *
     * REGLA que fija: *la suite tiene el catalogo sembrado, y todas las
     * pruebas ven el MISMO catalogo*. Antes cada prueba que afirmaba un
     * mensaje sembraba el catalogo en su `beforeEach` (~380 filas x 2 idiomas
     * por prueba, y la siembra se perdia al terminar), asi que el resultado de
     * una prueba dependia de como se ejecuto la suite: eso no es una garantia,
     * es una loteria.
     *
     * Y LA SEMILLA VA FUERA DE LA TIENDA DE DEMOSTRACION: la suite necesita
     * el catalogo, no la tienda.
     */
    protected string $seeder = SuiteCatalogSeeder::class;
}
