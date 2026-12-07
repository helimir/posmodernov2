<?php

namespace App\Domain\Cutover;

/**
 * El CSV del CATALOGO: el fichero que sale de la extraccion es el que el
 * import del v2 espera.
 *
 * REGLA que fija esta clase: *el fichero que sale de la extraccion es el que
 * el import del v2 espera*. Ni uno parecido ni uno con las mismas filas en otro
 * orden: las mismas familias, las mismas columnas y el mismo formato decimal.
 *
 * Y LAS MISMAS DOS CLASES DE REGLAS que la extraccion de las cifras (F3-35):
 *
 *  - la clase de las CIFRAS: el precio y el coste viajan CON SU SIGNO, tal
 *    cual, con la escala de cuatro decimales del v2 (`decimal(25,4)`). No se
 *    invierten (el signo del cliente del legacy SI se invierte, porque el v2
 *    guarda una cantidad con sentido contrario) ni se recortan (una deuda no
 *    es negativa, pero un precio si puede ser una devolucion). Y un importe de
 *    CERO es un importe de cero: no es "no hay importe".
 *  - la clase de los IDENTIFICADORES: lo que viaja es el CODIGO de la entidad,
 *    nunca el id de la fila del legacy. El producto viaja con su `p_code`, la
 *    categoria con su `category_slug`, la marca y la unidad con su
 *    `code_name`, y el impuesto con el codigo de su tasa. Los ids del legacy
 *    (`p_id`, `category_id`, `brand_id`, `unit_id`, `taxrate_id`) no los
 *    entiende el v2.
 *
 * Y UN FICHERO POR FAMILIA, y no un fichero con una columna de familia: cada
 * familia tiene SUS columnas, y un fichero con las columnas de todas
 * acabaria siendo un fichero con celdas vacias que nadie sabe de que familia
 * son. Cada fichero lleva su cabecera, que es su contrato.
 */
final class LegacyCatalogueCsv
{
    /**
     * Las FAMILIAS del catalogo: su fichero y sus columnas.
     *
     * @var array<string, array{fichero: string, columnas: list<string>}>
     */
    public const FAMILIAS = [
        'categories' => [
            'fichero' => 'categories.csv',
            'columnas' => ['code', 'name', 'parent_code'],
        ],
        'brands' => [
            'fichero' => 'brands.csv',
            'columnas' => ['code', 'name'],
        ],
        'units' => [
            'fichero' => 'units.csv',
            'columnas' => ['code', 'name'],
        ],
        'products' => [
            'fichero' => 'products.csv',
            'columnas' => [
                'code', 'name', 'type', 'category_code', 'brand_code', 'unit_code',
                'tax_code', 'price', 'cost', 'tax_rate',
            ],
        ],
        'expense_categories' => [
            'fichero' => 'expense_categories.csv',
            'columnas' => ['code', 'name'],
        ],
        'income_sources' => [
            'fichero' => 'income_sources.csv',
            'columnas' => ['code', 'name'],
        ],
        'payment_methods' => [
            'fichero' => 'payment_methods.csv',
            'columnas' => ['code', 'name'],
        ],
    ];

    /**
     * Las LINEAS del CSV, por familia.
     *
     * @param  array<string, list<array<string, string>>>  $catalogue  El catalogo del legacy.
     * @return array<string, list<array<string, string>>>
     */
    public static function lineas(array $catalogue): array
    {
        $lineas = [];

        foreach (self::FAMILIAS as $familia => $contrato) {
            $lineas[$familia] = [];

            foreach ($catalogue[$familia] ?? [] as $fila) {
                $linea = [];

                foreach ($contrato['columnas'] as $columna) {
                    $linea[$columna] = (string) ($fila[$columna] ?? '');
                }

                $lineas[$familia][] = $linea;
            }
        }

        return $lineas;
    }

    /**
     * La CABECERA de un fichero de familia: sus columnas.
     *
     * @param  string  $familia  La familia.
     */
    public static function cabecera(string $familia): string
    {
        return implode(',', self::FAMILIAS[$familia]['columnas']);
    }
}
