<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * EL ESTADO DE LA SUITE: lo que la base de pruebas tiene SIEMPRE.
 *
 * REGLA que fija esta clase: *la base de la suite es el ESQUEMA (las
 * migraciones) mas el CATALOGO de la i18n y el mapa del sync*. Ni una fila mas.
 *
 * EL POR QUE: `RefreshDatabase` envuelve cada prueba en una transaccion que
 * se revierte, asi que lo que una prueba escribe **se va con ella**. Las
 * pruebas que escriben **FUERA** de esa transaccion (las que necesitan el
 * `migrate:fresh` dentro, o las que hablan con un servidor de verdad) dejan
 * lo que escriben **CONFIRMADO**, y la siguiente prueba lo encuentra.
 *
 * Y ESO ES LO QUE ROMPIA LA SUITE: `tests/Feature/Domain` y
 * `tests/Feature/I18n` siembran la instalacion de demostracion (productos,
 * categorias, marcas, cuentas...), y `tests/Feature/Accounting` **inserta**
 * sus propias cuentas en `accounts` (cuyo codigo es su clave natural): con el
 * catalogo ya sembrado, el INSERT moría con `accounts_code_unique`. Y al
 * reves, los tests del catalogo **contaban** los productos y las categorias
 * que la semilla habia dejado.
 *
 * O sea: dos pruebas se peleaban por el mismo codigo, y dos pruebas median
 * lo que la otra habia dejado. **NINGUNA PRUEBA DEPENDE DEL ESTADO QUE OTRA
 * DEJO**: el que escribe fuera de la transaccion **devuelve la base**.
 *
 * Y LO QUE SE CONSERVA es el CATALOGO: el catalogo de tipos de asiento (lo
 * siembran las migraciones), el de la i18n y el mapa del sync (los siembra la
 * suite una vez). Son lo unico que la base tiene SIEMPRE, y por eso se
 * conservan. El resto de las tablas se vacian, con su identidad al reiniciar
 * (para que los numeros de fila sean los mismos en cada prueba).
 */
final class SuiteState
{
    /**
     * LAS TABLAS DEL CATALOGO: lo que la base de la suite tiene SIEMPRE.
     *
     * El CATALOGO DE TIPOS DE ASIENTO (lo siembran las MIGRACIONES: M18 y las
     * que despues anaden tipos), el catalogo de la i18n (los idiomas y sus
     * traducciones) y el mapa de traduccion del sync. Un `TRUNCATE` con
     * `CASCADE` no las puede tocar: ninguna tabla truncada tiene una clave
     * foranea hacia ellas.
     *
     * @var list<string>
     */
    private const CATALOGO = [
        'ledger_entry_types',
        'languages',
        'language_translations',
        'legacy_translation_map',
    ];

    /**
     * LAS TABLAS DEL ESTADO: las migraciones.
     *
     * `migrations` dice que migraciones se han hecho: vaciarla diria que
     * ninguna, y la siguiente migracion volveria a correrlas todas.
     *
     * @var list<string>
     */
    private const ESTADO = ['migrations'];

    /**
     * DEVUELVE la base de la suite al estado que tiene al empezar.
     *
     * Y DESPUES SE ASEGURA el catalogo: una prueba que borra la base (con un
     * `migrate:fresh`) lo vuelve a sembrar, pero una que lo vacia a pelo
     * deja la base sin copy, y sin copy las pantallas enseñan la clave.
     */
    public static function restaurar(): void
    {
        $tablas = self::tablas();

        if ($tablas === []) {
            return;
        }

        DB::statement('TRUNCATE '.implode(', ', $tablas).' RESTART IDENTITY CASCADE');

        SuiteCatalog::asegurar();
    }

    /**
     * LAS TABLAS que hay que vaciar: todas menos el catalogo y el estado.
     *
     * @return list<string>
     */
    private static function tablas(): array
    {
        $filas = DB::select(
            'select tablename from pg_tables
              where schemaname = current_schema()
              order by tablename'
        );

        $excluidas = array_merge(self::CATALOGO, self::ESTADO);

        $tablas = [];

        foreach ($filas as $fila) {
            $nombre = (string) $fila->tablename;

            if (in_array($nombre, $excluidas, true)) {
                continue;
            }

            $tablas[] = '"'.$nombre.'"';
        }

        return $tablas;
    }
}
