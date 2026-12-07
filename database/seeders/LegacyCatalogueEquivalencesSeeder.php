<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Las EQUIVALENCIAS del catalogo del legacy: de la fila del legacy a la fila
 * del v2.
 *
 * EL PROBLEMA que estas filas resuelven: el legacy siembra su catalogo PROPIO
 * en INGLES ("Employee Salary", "Cash on Delivery", "Others") y el v2 lo tiene
 * en ESPANOL ("Gastos de administracion", "Efectivo", "Otros ingresos"). El
 * nombre que ve la persona que usa la tienda es del v2, asi que el texto del
 * legacy NO se copia: se MAPEA, y lo que no se puede mapear se DICE en voz
 * alta el dia del corte.
 *
 * Y EL MAPA ES DATO, NO CODIGO (ADR-0006): estas filas son la equivalencia, y
 * la equivalencia la declara el MANTENEDOR (que sabe que "Cash on Delivery" y
 * "Efectivo" son lo mismo). Cambiar una equivalencia es sembrar otra fila, no
 * desplegar codigo.
 *
 * LO QUE ESTAS FILAS DICEN, Y LO QUE NO DICEN:
 *
 *  - DICEN que equivalencia hay entre el codigo del legacy y el codigo del
 *    v2. No DICEN el nombre: el nombre es el del v2, y el del legacy solo se
 *    usa para el informe ("no se pudo mapear: Employee Salary").
 *  - NO DICEN el precio, el coste ni la cantidad: eso es el catalogo de
 *    mercaderia, y lo trae la importacion del catalogo (el maestro del legacy
 *    con sus precios por tienda).
 *  - LO QUE NO HAY EQUIVALENCIA NO SE INVENTA: una fila del legacy sin
 *    equivalencia se salta y se dice, porque un nombre ingles en la interfaz
 *    del v2 es un defecto.
 *
 * Es IDEMPOTENTE: el `upsert` se apoya en la restriccion unica
 * `(legacy_table, legacy_code)`, asi que sembrar dos veces actualiza las
 * mismas filas y no duplica ninguna.
 */
class LegacyCatalogueEquivalencesSeeder extends Seeder
{
    /**
     * Las EQUIVALENCIAS: `legacy_table`, `legacy_code`, `new_table`,
     * `new_code` y el POR QUE.
     *
     * Y HAY DOS CLAVES POR FILA: el legacy se sembro en INGLES (el volcado
     * del fabricante) y el legacy ya sembrado en la instalacion del cliente
     * esta en ESPANOL. Las dos claves son la MISMA equivalencia, y las dos se
     * siembran: asi el mapa sirve para el volcado y para la instalacion.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    private const EQUIVALENCIAS = [
        // ---------------------------------------------------------------
        // Las CATEGORIAS DE GASTO: en el legacy son de usuario y en el v2
        // las declara la tienda. La equivalencia la declara el mantenedor.
        // ---------------------------------------------------------------
        [
            'expense_categorys',
            'product_purchase',
            'expense_categories',
            'GASTO-MERCADERIA',
            'La compra de mercaderia del legacy es la compra de mercaderia del v2.',
        ],
        [
            'expense_categorys',
            'compra_de_productos',
            'expense_categories',
            'GASTO-MERCADERIA',
            'La compra de productos del legacy es la compra de mercaderia del v2.',
        ],

        // ---------------------------------------------------------------
        // Los INGRESOS: el legacy siembra el ingreso de la VENTA (que el v2
        // deriva de la venta) y el de "Otros", que si tiene equivalente.
        // ---------------------------------------------------------------
        [
            'income_sources',
            'others',
            'income_sources',
            'INGRESO-OTROS',
            'El ingreso "Others" del legacy es el de "Otros ingresos" del v2.',
        ],
        [
            'income_sources',
            'otros',
            'income_sources',
            'INGRESO-OTROS',
            'El ingreso "Otros" del legacy es el de "Otros ingresos" del v2.',
        ],

        // ---------------------------------------------------------------
        // Los MEDIOS DE PAGO: el TIPO es lo que decide si un pago es un cobro
        // o una deuda, y el v2 ya lo declara en su propia fila.
        // ---------------------------------------------------------------
        [
            'pmethods',
            'cod',
            'payment_methods',
            'EFECTIVO',
            'El pago contra entrega del legacy es el efectivo del v2.',
        ],
        [
            'pmethods',
            'credit',
            'payment_methods',
            'CREDITO',
            'El credito del legacy es el medio de credito del v2.',
        ],
        [
            'pmethods',
            'credito',
            'payment_methods',
            'CREDITO',
            'El credito del legacy es el medio de credito del v2.',
        ],
        [
            'pmethods',
            'gift_card',
            'payment_methods',
            'TARJETA-REGALO',
            'La tarjeta de regalo del legacy es la del v2.',
        ],

        // ---------------------------------------------------------------
        // El IMPUESTO del legacy: una tasa del legacy es una CATEGORIA del
        // v2 (el v2 no guarda un porcentaje en el producto). El POR QUE dice
        // lo que hay que mirar: el porcentaje lo decide el perfil fiscal del
        // v2, y la importacion AVISA cuando los dos no coinciden.
        // ---------------------------------------------------------------
        [
            'taxrates',
            'GGX',
            'tax_categories',
            'gravable',
            'La tasa que el legacy aplica a los productos es la categoria gravable del v2; el porcentaje lo declara el perfil fiscal del v2.',
        ],
    ];

    /**
     * Siembra las equivalencias.
     */
    public function run(): void
    {
        $now = now();

        $filas = [];

        foreach (self::EQUIVALENCIAS as $equivalencia) {
            $filas[] = [
                'legacy_table' => $equivalencia[0],
                'legacy_code' => $equivalencia[1],
                'new_table' => $equivalencia[2],
                'new_code' => $equivalencia[3],
                'note' => $equivalencia[4],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('legacy_catalogue_equivalences')->upsert(
            $filas,
            ['legacy_table', 'legacy_code'],
            ['new_table', 'new_code', 'note', 'updated_at'],
        );
    }
}
