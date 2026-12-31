<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * El esquema lo dan las MIGRACIONES y los datos los SEEDERS: el
     * `migrate:fresh --seed` es el camino de la instalacion.
     *
     * Los seeders van en este orden, y el orden NO es cosmetico: es el ORDEN
     * DE DEPENDENCIAS del grafo de llaves foraneas.
     *
     *  1. `LedgerEntryTypeSeeder`: el catalogo de tipos de asiento. El
     *     `LedgerWriter` consulta el catalogo por codigo, asi que sin el
     *     catalogo no hay libro.
     *  2. `LegacyTranslationMapSeeder`: el mapa de traduccion del terminal
     *     legacy. Sin el, el adaptador del sync rechaza cualquier lote real.
     *  2. `LegacyCatalogueEquivalencesSeeder`: las EQUIVALENCIAS del catalogo
     *     del legacy (las categorias de gasto, los ingresos, las formas de pago
     *     y el impuesto). Sin ellas, la importacion del catalogo no puede
     *     TRADUCIR el catalogo propio de la aplicacion, y lo que no se puede
     *     traducir se dice en voz alta el dia del corte.
     *  3. `TaxonomySeeder`: las monedas, los paises y los formatos numericos.
     *     El perfil fiscal los necesita (`fiscal_profiles.country_id` y
     *     `default_currency_id`).
     *  4. `DemoStoreSeeder`: la tienda de demostracion, con su configuracion y
     *     su cuenta de caja. Las SERIES son por tienda, asi que la tienda tiene
     *     que existir antes de sembrarlas.
     *  5. `PermissionSeeder`: el CATALOGO de permisos, los roles por defecto
     *     y su matriz. Va DESPUES de la tienda porque el ambito del cajero es
     *     la tienda de demostracion (`role_store_scopes.store_id`).
     *  6. `ChartOfAccountsSeeder`: el CATALOGO de cuentas y el PLAN de la
     *     tienda de demostracion. El plan es POR TIENDA, asi que la tienda
     *     tiene que existir antes, y el checkout no resuelve el plan sin el.
     *  7. `PaymentMethodSeeder`: el medio de pago de CREDITO y su vinculo por
     *     tienda. El vinculo es por tienda, asi que la tienda tiene que existir
     *     antes.
     *  7. `DemoPaymentMethodSeeder`: el medio de pago de EFECTIVO de la tienda
     *     de demostracion, que es lo que le permite al mostrador cobrar en
     *     efectivo. Va despues del maestro de medios de pago y necesita la
     *     tienda.
     *  8. `AccountingCatalogSeeder`: los CATALOGOS del modulo de gastos,
     *     ingresos y banca: las categorias de gasto, los origenes de ingreso y
     *     la cuenta bancaria de la tienda. Depende del PLAN DE CUENTAS: las
     *     cuentas que declara son las del catalogo (`accounts`), asi que sin el
     *     plan no hay donde cargar un gasto.
     *  8. `FiscalProfileSeeder`: el perfil fiscal de cada pais, con sus tipos
     *     de documento, su vocabulario de estados, su catalogo de claves, sus
     *     categorias de IVA con sus tasas y sus dos series.
     *  9. `DemoCatalogSeeder`: el CATALOGO de demostracion: las categorias,
     *     las marcas, las unidades y las cajas, los productos con su ficha de
     *     tienda, el stock que sale de una COMPRA real y el cliente de
     *     demostracion. Depende de la TIENDA y del PERFIL FISCAL (necesita la
     *     tienda donde vender y las categorias fiscales de sus productos): sin
     *     catalogo, una instalacion nueva no puede cobrar nada.
     *  10. `FiscalProviderSeeder`: el canal fiscal por defecto (el proveedor
     *     local de rol dual y su entorno, con los banderas del despliegue que
     *     dice el interruptor `fiscal.environment`). Depende del perfil: el
     *     entorno pertenece al perfil.
     *  11. `SmsProviderSeeder`: el CATALOGO de TRANSPORTES del SMS: el local
     *     (que no sale a la red) y el Twilio (el primer transporte real, con
     *     el prefijo de sus credenciales, nunca las credenciales). No depende
     *     de nada, asi que va despues del canal fiscal, que es su hermano.
     *  12. `DemoPrintTargetSeeder`: el DESTINO DE IMPRESION de la tienda de
     *     demostracion (el del agente LAN) y su impresora del catalogo.
     *     Depende de la TIENDA, y va despues del canal fiscal porque el
     *     destino es lo que hace que el ticket del cobro se encole.
     *  13. `OpeningBalancesSeeder`: el saldo de apertura de caja de la tienda,
     *     SIN CERTIFICAR (la certificacion es un acto humano).
     *  14. `DemoUsersSeeder`: las personas de demostracion CON SU ROL: el
     *     superusuario y el cajero. Van al final porque necesitan los roles y
     *     el vinculo con la tienda.
     *  15. `CashDenominationSeeder`: el CATALOGO de DENOMINACIONES de la
     *     tienda de demostracion: las piezas de su moneda, que son DATO del
     *     negocio. Va al final porque necesita la MONEDA de la tienda, y la
     *     moneda sale del perfil fiscal.
     *  16. `LanguageCatalogSeeder`: el CATALOGO de la i18n: los idiomas y sus
     *     traducciones. El copy de la aplicacion es DATO, y va en la base:
     *     sin el, las pantallas enseñan la clave en vez del texto.
     *
     * Las CATEGORIAS DE IVA y las TASAS los siembra `FiscalProfileSeeder` y no
     * `TaxonomySeeder` porque son datos POR PERFIL (`tax_categories.
     * fiscal_profile_id`): sembrarlos desde el seeder de catalogos exigiria que
     * el perfil existiera antes que el pais que lo referencia, y el perfil
     * depende del pais. Es un ciclo, y el corte lo marca el grafo de llaves
     * foraneas, no el nombre del seeder.
     *
     * Todos son IDEMPOTENTES: sembrar dos veces no duplica ninguna fila.
     */
    public function run(): void
    {
        $this->call([
            LedgerEntryTypeSeeder::class,
            LegacyTranslationMapSeeder::class,
            LegacyCatalogueEquivalencesSeeder::class,
            TaxonomySeeder::class,
            DemoStoreSeeder::class,
            PermissionSeeder::class,
            ChartOfAccountsSeeder::class,
            PaymentMethodSeeder::class,
            DemoPaymentMethodSeeder::class,
            AccountingCatalogSeeder::class,
            FiscalProfileSeeder::class,
            DemoCatalogSeeder::class,
            FiscalProviderSeeder::class,
            SmsProviderSeeder::class,
            MessageTemplateSeeder::class,
            DemoPrintTargetSeeder::class,
            OpeningBalancesSeeder::class,
            DemoUsersSeeder::class,
            CashDenominationSeeder::class,
            LanguageCatalogSeeder::class,
        ]);
    }
}
