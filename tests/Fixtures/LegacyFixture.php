<?php

namespace Tests\Fixtures;

use Illuminate\Support\Facades\DB;

/**
 * El ESPEJO del LEGACY: sus tablas, con las columnas que consulta la
 * EXTRACCION, en el esquema `legacy` de la base de pruebas.
 *
 * POR QUE UN ESPEJO Y NO EL LEGACY DE VERDAD: la CI no tiene MySQL (la puerta
 * de calidad levanta PostgreSQL y Redis, y nada mas), y las consultas del
 * extractor tienen que estar probadas por la suite. El espejo las ejecuta en
 * PostgreSQL, con las MISMAS tablas y los MISMOS nombres: lo que la suite
 * prueba es la CONSULTA, y el ARNES (el ensayo contra el MySQL de verdad, que
 * corre contra el legacy de demostracion) prueba el MOTOR.
 *
 * Y UN ESQUEMA, NO LAS TABLAS SUELTAS: el v2 tiene sus propias `products`,
 * `customers`, `suppliers`, `bank_accounts` y `stores`, y los nombres chocan.
 * Un esquema aparte los separa, y el `search_path` de la conexion `legacy`
 * apunta a el.
 *
 * Y LAS COLUMNAS SON LAS DEL LEGACY, con sus nombres y su semantica: el
 * `balance` y el `due` del cliente son las dos columnas SIN SIGNO del legacy
 * (el espejo no puede declara `UNSIGNED`, que es de MySQL: por eso la
 * aritmetica del signo se hace en el DOMINIO, con `BigDecimal`, y no en el SQL).
 */
final class LegacyFixture
{
    /**
     * El ESQUEMA donde vive el espejo.
     */
    public const ESQUEMA = 'legacy';

    /**
     * PREPARA el espejo: el esquema, sus tablas y la conexion `legacy`.
     */
    public static function preparar(): void
    {
        self::apuntarLaConexion();

        $legacy = DB::connection('legacy');

        $legacy->statement('DROP SCHEMA IF EXISTS '.self::ESQUEMA.' CASCADE');
        $legacy->statement('CREATE SCHEMA '.self::ESQUEMA);

        foreach (self::tablas() as $sql) {
            $legacy->statement($sql);
        }
    }

    /**
     * SEMBRA los datos de DEMOSTRACION del legacy: los mismos que el volcado
     * del legacy trae (con ids de fila distintos de los ids de entidad, para
     * que se vea que el codigo que viaja es el de la ENTIDAD).
     *
     * Y TAMBIEN EL CATALOGO: las taxonomias (categorias, marcas, unidades y
     * las tasas de impuesto), los precios del legacy (que son `float` en el
     * legacy y `numeric(25,4)` aqui), y las TRAMPAS del catalogo: un producto
     * SIN CODIGO, dos productos con el MISMO codigo y una ficha de tienda con
     * `status = 0` (que no viene).
     */
    public static function sembrar(): void
    {
        $p = self::ESQUEMA.'.';

        $legacy = DB::connection('legacy');

        $legacy->statement("INSERT INTO {$p}products (p_id, p_code, p_name, p_type, category_id, unit_id) VALUES
            (1, '84719278', 'hp core i5', 'standard', 1, 2),
            (2, '93376297', 'INKA KOLA', 'standard', 6, 2),
            (3, '63168163', 'PALTA', 'standard', 6, 2),
            (4, '54738453', 'SODA FIELD', 'standard', 3, 2),
            (5, '931240157', 'CHOCMAN', 'standard', 3, 2),
            (6, '41137501', 'PAVO', 'standard', 2, 2),
            (7, NULL, 'PRODUCTO SIN CODIGO', 'standard', 3, 2),
            (8, 'REPETIDO', 'PRIMER REPETIDO', 'standard', 3, 2),
            (9, 'REPETIDO', 'SEGUNDO REPETIDO', 'standard', 3, 2)");

        $legacy->statement("INSERT INTO {$p}product_to_store (id, product_id, store_id, quantity_in_stock, purchase_price, sell_price, brand_id, taxrate_id, status) VALUES
            (11, 1, 1, 89.0000, 2500, 3000, 1, 2, 1),
            (12, 2, 1, 48.0000, 5, 7.5, NULL, 2, 1),
            (13, 3, 1, 9.0000, 3.2, 3.5, NULL, 2, 1),
            (14, 4, 1, 21.0000, 1.8, 2, NULL, 2, 1),
            (15, 5, 1, 55.0000, 1.5, 1.7, NULL, 2, 1),
            (16, 3, 2, 4.0000, 5, 7.5, NULL, 2, 1),
            (17, 6, 1, 0.0000, 0, 210, NULL, 2, 1),
            (18, 7, 1, 0.0000, 10, 20, NULL, 2, 1),
            (19, 8, 1, 0.0000, 30, 40, NULL, 2, 1),
            (20, 9, 1, 0.0000, 50, 60, NULL, 2, 1),
            (21, 6, 2, 0.0000, 0, 210, NULL, 2, 0)");

        $legacy->statement("INSERT INTO {$p}categorys (category_id, category_name, category_slug, parent_id) VALUES
            (1, 'uncategory', 'uncategory', 0),
            (2, 'CARNES', 'carnes', 0),
            (3, 'ABARROTES', 'abarrotes', 0),
            (6, 'BEBIDAS', 'bebidas', 0),
            (7, 'LACTEOS', 'lacteos', 2)");

        $legacy->statement("INSERT INTO {$p}brands (brand_id, brand_name, code_name) VALUES
            (1, 'No brand', 'no_brand'),
            (2, 'INKA KOLA', 'inka_kola'),
            (3, 'COCA COLA', 'coca_cola')");

        $legacy->statement("INSERT INTO {$p}units (unit_id, unit_name, code_name) VALUES
            (1, 'Pieces', 'pieces'),
            (2, 'Unidades', 'unidades')");

        $legacy->statement("INSERT INTO {$p}taxrates (taxrate_id, taxrate_name, code_name, taxrate) VALUES
            (1, 'GST @0%', 'GG0', 0.0000),
            (2, 'GST @18%', 'GGX', 18.0000),
            (3, 'No Tax', 'no_tax', 0.0000)");

        $legacy->statement("INSERT INTO {$p}pmethods (pmethod_id, name, code_name) VALUES
            (1, 'Cash on Delivery', 'cod'),
            (2, 'Bkash', 'bkash'),
            (3, 'Gift card', 'gift_card'),
            (4, 'Credit', 'credit'),
            (5, 'VISA', 'visa')");

        $legacy->statement("INSERT INTO {$p}pmethod_to_store (p2s_id, ppmethod_id, store_id, status) VALUES
            (1, 1, 1, 1),
            (2, 2, 1, 1),
            (3, 3, 1, 1),
            (4, 4, 1, 1),
            (5, 5, 1, 1)");

        $legacy->statement("INSERT INTO {$p}expense_categorys (category_id, category_name, category_slug) VALUES
            (1, 'Employee Salary', 'employee_salary'),
            (9, 'Product Purchase', 'product_purchase')");

        $legacy->statement("INSERT INTO {$p}income_sources (source_id, source_name, source_slug) VALUES
            (1, 'Sell', 'sell'),
            (4, 'Others', 'others')");

        $legacy->statement("INSERT INTO {$p}customers (customer_id, customer_name) VALUES
            (1, 'JUAN DE LA VEGA'),
            (2, 'JOSE TORRES'),
            (3, 'ROBER CARLOS')");

        $legacy->statement("INSERT INTO {$p}customer_to_store (c2s_id, customer_id, store_id, balance, due) VALUES
            (901, 1, 1, 697.0000, 0.0000),
            (902, 2, 1, 5000.0000, 0.0000),
            (903, 3, 1, 492.5000, 0.2250),
            (904, 3, 2, 100.0000, 0.0000)");

        $legacy->statement("INSERT INTO {$p}suppliers (sup_id, sup_name, code_name) VALUES
            (1, 'No Supplier', 'no_supplier'),
            (2, 'BAKUS', '51')");

        $legacy->statement("INSERT INTO {$p}supplier_to_store (s2s_id, sup_id, store_id, balance) VALUES
            (801, 2, 1, 40.0000),
            (802, 1, 1, -25.0000),
            (803, 2, 2, 10.0000)");

        $legacy->statement("INSERT INTO {$p}bank_accounts (id, account_name, account_no) VALUES
            (1, 'Default Account', '1234567890')");

        $legacy->statement("INSERT INTO {$p}bank_account_to_store
            (ba2s, store_id, account_id, deposit, withdraw, transfer_from_other, transfer_to_other) VALUES
            (701, 1, 1, 55808.9400, 266181.6860, 0.0000, 0.0000),
            (702, 2, 1, 0.0000, 147745.0000, 0.0000, 0.0000)");
    }

    /**
     * Las TABLAS del espejo: las del legacy, con las columnas que consulta la
     * extraccion.
     *
     * @return list<string>
     */
    private static function tablas(): array
    {
        $p = self::ESQUEMA.'.';

        return [
            "CREATE TABLE {$p}products (
                p_id integer NOT NULL,
                p_code varchar(50) DEFAULT NULL,
                p_name varchar(100) NOT NULL,
                p_type varchar(20) NOT NULL DEFAULT 'standard',
                category_id integer NOT NULL DEFAULT 0,
                unit_id integer NOT NULL DEFAULT 0,
                PRIMARY KEY (p_id)
            )",
            "CREATE TABLE {$p}product_to_store (
                id integer NOT NULL,
                product_id integer NOT NULL,
                store_id integer NOT NULL DEFAULT 1,
                quantity_in_stock numeric(25, 4) NOT NULL DEFAULT 0,
                purchase_price numeric(25, 4) NOT NULL DEFAULT 0,
                sell_price numeric(25, 4) NOT NULL DEFAULT 0,
                brand_id integer DEFAULT NULL,
                taxrate_id integer DEFAULT NULL,
                status smallint NOT NULL DEFAULT 1,
                PRIMARY KEY (id)
            )",
            "CREATE TABLE {$p}categorys (
                category_id integer NOT NULL,
                category_name varchar(60) NOT NULL,
                category_slug varchar(60) NOT NULL,
                parent_id integer DEFAULT NULL,
                PRIMARY KEY (category_id)
            )",
            "CREATE TABLE {$p}brands (
                brand_id integer NOT NULL,
                brand_name varchar(100) NOT NULL,
                code_name varchar(100) NOT NULL,
                PRIMARY KEY (brand_id)
            )",
            "CREATE TABLE {$p}units (
                unit_id integer NOT NULL,
                unit_name varchar(100) NOT NULL,
                code_name varchar(50) DEFAULT NULL,
                PRIMARY KEY (unit_id)
            )",
            "CREATE TABLE {$p}taxrates (
                taxrate_id integer NOT NULL,
                taxrate_name varchar(55) NOT NULL,
                code_name varchar(55) DEFAULT NULL,
                taxrate numeric(25, 4) NOT NULL DEFAULT 0,
                status smallint NOT NULL DEFAULT 1,
                PRIMARY KEY (taxrate_id)
            )",
            "CREATE TABLE {$p}pmethods (
                pmethod_id integer NOT NULL,
                name varchar(100) NOT NULL,
                code_name varchar(50) NOT NULL,
                PRIMARY KEY (pmethod_id)
            )",
            "CREATE TABLE {$p}pmethod_to_store (
                p2s_id integer NOT NULL,
                ppmethod_id integer NOT NULL,
                store_id integer NOT NULL DEFAULT 1,
                status smallint NOT NULL DEFAULT 1,
                PRIMARY KEY (p2s_id)
            )",
            "CREATE TABLE {$p}expense_categorys (
                category_id integer NOT NULL,
                category_name varchar(60) NOT NULL,
                category_slug varchar(60) NOT NULL,
                status smallint NOT NULL DEFAULT 1,
                PRIMARY KEY (category_id)
            )",
            "CREATE TABLE {$p}income_sources (
                source_id integer NOT NULL,
                source_name varchar(60) NOT NULL,
                source_slug varchar(60) NOT NULL,
                status smallint NOT NULL DEFAULT 1,
                PRIMARY KEY (source_id)
            )",
            "CREATE TABLE {$p}customers (
                customer_id integer NOT NULL,
                customer_name varchar(100) NOT NULL,
                PRIMARY KEY (customer_id)
            )",
            "CREATE TABLE {$p}customer_to_store (
                c2s_id integer NOT NULL,
                customer_id integer NOT NULL,
                store_id integer NOT NULL DEFAULT 1,
                balance numeric(25, 4) NOT NULL DEFAULT 0,
                due numeric(25, 4) NOT NULL DEFAULT 0,
                status smallint NOT NULL DEFAULT 1,
                PRIMARY KEY (c2s_id)
            )",
            "CREATE TABLE {$p}suppliers (
                sup_id integer NOT NULL,
                sup_name varchar(100) NOT NULL,
                code_name varchar(55) DEFAULT NULL,
                PRIMARY KEY (sup_id)
            )",
            "CREATE TABLE {$p}supplier_to_store (
                s2s_id integer NOT NULL,
                sup_id integer NOT NULL,
                store_id integer NOT NULL DEFAULT 1,
                balance numeric(25, 4) NOT NULL DEFAULT 0,
                status smallint NOT NULL DEFAULT 1,
                PRIMARY KEY (s2s_id)
            )",
            "CREATE TABLE {$p}bank_accounts (
                id integer NOT NULL,
                account_name varchar(255) NOT NULL,
                account_no varchar(255) NOT NULL,
                PRIMARY KEY (id)
            )",
            "CREATE TABLE {$p}bank_account_to_store (
                ba2s integer NOT NULL,
                store_id integer NOT NULL,
                account_id integer NOT NULL,
                deposit numeric(25, 4) NOT NULL DEFAULT 0,
                withdraw numeric(25, 4) NOT NULL DEFAULT 0,
                transfer_from_other numeric(25, 4) NOT NULL DEFAULT 0,
                transfer_to_other numeric(25, 4) NOT NULL DEFAULT 0,
                status smallint NOT NULL DEFAULT 1,
                PRIMARY KEY (ba2s)
            )",
        ];
    }

    /**
     * La CONEXION `legacy` apunta al espejo: la misma base de pruebas, con el
     * `search_path` en el esquema del legacy.
     */
    private static function apuntarLaConexion(): void
    {
        $principal = config('database.connections.pgsql');

        config(['database.connections.legacy' => array_merge(
            config('database.connections.legacy'),
            [
                'driver' => 'pgsql',
                'host' => $principal['host'],
                'port' => $principal['port'],
                'database' => $principal['database'],
                'username' => $principal['username'],
                'password' => $principal['password'],
                'charset' => 'utf8',
                'prefix' => '',
                'prefix_indexes' => true,
                'search_path' => self::ESQUEMA.',public',
                'sslmode' => 'prefer',
            ],
        )]);

        DB::purge('legacy');
    }
}
