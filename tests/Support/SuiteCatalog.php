<?php

namespace Tests\Support;

use Database\Seeders\LanguageCatalogSeeder;
use Database\Seeders\LegacyTranslationMapSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * EL CATALOGO DE LA SUITE: lo que la base de pruebas tiene SIEMPRE.
 *
 * EL PROBLEMA que esta clase cierra: *el resultado de una prueba dependia de
 * como se ejecuto la suite*. Las pruebas que afirman un mensaje sembraban el
 * catalogo en su `beforeEach`, y el sembrador corria DENTRO de la transaccion
 * que `RefreshDatabase` envuelve: se perdia al terminar la prueba. El
 * resultado decia dependia de si el catalogo estaba sembrado de verdad, y eso
 * no lo decidia la prueba: lo decidia el orden de los ficheros y lo que
 * dejaba la prueba anterior. La primera CI de la F3-21 salio ROJA por eso.
 *
 * LA REGLA que esta clase fija: *el catalogo se siembra UNA VEZ POR SUITE* (al
 * migrar la base, con `SuiteCatalogSeeder`) y **todas** las pruebas ven el
 * mismo catalogo. Y las pruebas que BORRAN la base lo recuperan: el arnes
 * que trunca y el `migrate` que migra vuelven a sembrarlo.
 *
 * Y EL MAPA DE TRADUCCION DEL SYNC VIENE CON EL: `language_translations` es el
 * catalogo del copy y `legacy_translation_map` es el mapa de los
 * identificadores del legacy. Son DOS tablas, pero las dos son DATO sembrado
 * del que la suite depende, y un `TRUNCATE` se lleva las dos.
 *
 * Y LA SIEMBRA ES BARATA: `asegurar()` pregunta primero (una consulta) y solo
 * siembra cuando falta. Sembrar por prueba costaba ~1 s cada vez; sembrar una
 * vez por suite es lo que lo arregla.
 *
 * Y LA SIEMBRA TIENE QUE QUEDAR CONFIRMADA: dentro de la transaccion que
 * `RefreshDatabase` revierte, una siembra se pierde. Por eso `asegurar()` se
 * llama desde los puntos que BORRAN la base, y esos puntos van sin transaccion
 * envolvente (`WithoutWrappingTransaction`).
 */
final class SuiteCatalog
{
    /**
     * La clave CENTINELA: una clave del catalogo que SIEMPRE esta sembrada.
     *
     * Es la que se pregunta para saber si el catalogo esta en pie, y es una
     * clave de verdad (no una marca inventada) para que la pregunta no pueda
     * mentir: si el catalogo esta sembrado, esta esta.
     */
    public const CENTINELA = 'pos.cart.title';

    /**
     * ASEGURA que el catalogo esta sembrado, y lo siembra si falta.
     *
     * Es BARATA: pregunta primero y solo siembra cuando falta. Y es
     * IDEMPOTENTE: sembrar dos veces no duplica ninguna fila.
     */
    public static function asegurar(): void
    {
        if (self::estaSembrado()) {
            return;
        }

        self::sembrar();
    }

    /**
     * SIEMBRA el catalogo de la i18n y el mapa de traduccion del sync.
     *
     * Es idempotente: los dos sembradores se apoyan en la restriccion unica
     * de su tabla, asi que sembrar dos veces actualiza las mismas filas y no
     * duplica ninguna.
     */
    public static function sembrar(): void
    {
        (new LanguageCatalogSeeder)->run();
        (new LegacyTranslationMapSeeder)->run();
    }

    /**
     * ¿El catalogo de la suite esta EN PIE?
     *
     * Son DOS preguntas: la del catalogo del copy y la del mapa de traduccion
     * del sync. Las dos tablas hacen falta: el `TRUNCATE` del arnes se lleva
     * la que declara y deja la otra.
     */
    public static function estaSembrado(): bool
    {
        if (! Schema::hasTable('language_translations') || ! Schema::hasTable('legacy_translation_map')) {
            return false;
        }

        $catalogo = DB::table('language_translations')->where('lang_key', self::CENTINELA)->exists();
        $mapa = DB::table('legacy_translation_map')->exists();

        return $catalogo && $mapa;
    }
}
