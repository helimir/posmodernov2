<?php

namespace App\Domain\Cutover;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Connection;

/**
 * La EXTRACCION del CATALOGO del legacy: las DEFINICIONES y los PRECIOS por
 * tienda, tal y como las tiene el legacy.
 *
 * EL HUECO que esta clase cierra: el `ops:` del corte tenia los saldos, la
 * fiscalidad y las impresoras, pero NADA traia el catalogo. El dia del corte,
 * con el stock cargado y sin un solo producto al que colgarlo, el POS no
 * tiene que vender. Y una cantidad de stock sin el producto al que pertenece
 * no es nada.
 *
 * LO QUE VIENE, Y DE DONDE:
 *
 *  - las TAXONOMIAS (las categorias, las marcas y las unidades): son del
 *    CLIENTE, sus nombres vienen tal cual, y su CODIGO es el del legacy (el
 *    `category_slug`, el `code_name` de la marca y el de la unidad);
 *  - los PRODUCTOS de una TIENDA, con su precio de venta y su coste de
 *    compra: el precio y el coste del legacy son POR TIENDA (viven en
 *    `product_to_store`), y aqui tambien;
 *  - el CATALOGO PROPIO de la aplicacion (las categorias de gasto, los
 *    ingresos y las formas de pago): el legacy lo siembra en INGLES y el v2 lo
 *    tiene en espanol, asi que esto no se copia: se MAPEA (por su
 *    equivalencia) y se dice en voz alta lo que no se pudo mapear.
 *
 * Y LO QUE NO VIENE, Y POR QUE:
 *
 *  - las EXISTENCIAS: el contador de `product_to_store.quantity_in_stock` NO
 *    se lee. El stock es cosa de la importacion de los SALDOS (la que ya
 *    existe), y aqui el catalogo solo trae las DEFINICIONES y los PRECIOS:
 *    dos fuentes para el stock son dos verdades.
 *  - la IDENTIDAD FISCAL de la tienda (el RIF, el regimen, el certificado): el
 *    legacy trae datos de mentira, y el v2 tiene los suyos.
 *  - las SERIES de numeracion fiscal: las tiene el v2, y la numeracion es
 *    atomica: traer las del legacy la romperia.
 *
 * Y LOS PRECIOS DEL LEGACY SON `float`: en MySQL `purchase_price` y
 * `sell_price` son de coma flotante, y un `float` no es un dinero. Aqui el
 * importe se lee COMO TEXTO y se pasa por `BigDecimal` con la escala de las
 * columnas del v2 (`decimal(25,4)`), que es lo que deja el precio con cuatro
 * decimales y sin ruido de coma flotante.
 */
final class LegacyCatalogueExtractor
{
    /**
     * La ESCALA del dinero: la de las columnas del v2 (`decimal(25,4)`).
     */
    private const ESCALA = 4;

    public function __construct(private readonly Connection $connection) {}

    /**
     * El CATALOGO de una tienda del legacy, con sus avisos.
     *
     * @return array{
     *     categories: list<array{code: string, name: string, parent_code: string}>,
     *     brands: list<array{code: string, name: string}>,
     *     units: list<array{code: string, name: string}>,
     *     products: list<array{code: string, name: string, type: string, category_code: string, brand_code: string, unit_code: string, tax_code: string, price: string, cost: string, tax_rate: string}>,
     *     expense_categories: list<array{code: string, name: string}>,
     *     income_sources: list<array{code: string, name: string}>,
     *     payment_methods: list<array{code: string, name: string}>,
     *     avisos: list<array{tipo: string, codigo: string, nombre: string}>
     * }
     */
    public function catalogue(int $storeId): array
    {
        $categorias = $this->categorias();
        $avisos = [];

        $productos = $this->productos($storeId, $avisos);

        return [
            'categories' => $categorias,
            'brands' => $this->marcas(),
            'units' => $this->unidades(),
            'products' => $productos,
            'expense_categories' => $this->categoriasDeGasto(),
            'income_sources' => $this->ingresos(),
            'payment_methods' => $this->mediosDePago($storeId),
            'avisos' => $avisos,
        ];
    }

    /**
     * Las CATEGORIAS del legacy, con el CODIGO del padre.
     *
     * El padre del legacy es un id (`categorys.parent_id`), y aqui viaja como
     * CODIGO: el v2 no entiende los ids del legacy.
     *
     * @return list<array{code: string, name: string, parent_code: string}>
     */
    private function categorias(): array
    {
        $filas = $this->connection->select(
            'SELECT category_id, category_name, category_slug, parent_id FROM categorys ORDER BY category_id'
        );

        $codigos = [];

        foreach ($filas as $fila) {
            $codigos[(int) $fila->category_id] = (string) $fila->category_slug;
        }

        $categorias = [];

        foreach ($filas as $fila) {
            $padre = (int) ($fila->parent_id ?? 0);
            $codigoDelPadre = $padre > 0 ? ($codigos[$padre] ?? '') : '';

            $categorias[] = [
                'code' => (string) $fila->category_slug,
                'name' => (string) $fila->category_name,
                'parent_code' => $codigoDelPadre,
            ];
        }

        return $categorias;
    }

    /**
     * Las MARCAS del legacy: su codigo es el `code_name`.
     *
     * @return list<array{code: string, name: string}>
     */
    private function marcas(): array
    {
        $filas = $this->connection->select('SELECT brand_name, code_name FROM brands ORDER BY brand_id');

        return array_map(
            static fn (object $fila): array => [
                'code' => (string) $fila->code_name,
                'name' => (string) $fila->brand_name,
            ],
            $filas,
        );
    }

    /**
     * Las UNIDADES del legacy: su codigo es el `code_name`.
     *
     * @return list<array{code: string, name: string}>
     */
    private function unidades(): array
    {
        $filas = $this->connection->select('SELECT unit_name, code_name FROM units ORDER BY unit_id');

        return array_map(
            static fn (object $fila): array => [
                'code' => (string) ($fila->code_name ?? ''),
                'name' => (string) $fila->unit_name,
            ],
            $filas,
        );
    }

    /**
     * Los PRODUCTOS de una TIENDA, con su precio y su coste.
     *
     * LA CONSULTA es la del legacy: las definiciones del producto (`products`)
     * con lo que la tienda tiene de ese producto (`product_to_store`), que es
     * donde viven el PRECIO, el COSTE, la MARCA y el IMPUESTO.
     *
     * Y LA FILA CON `status = 0` NO VIENE: una ficha apagada en el legacy es
     * un producto que en esa tienda no se vende.
     *
     * @param  list<array{tipo: string, codigo: string, nombre: string}>  $avisos
     * @return list<array{code: string, name: string, type: string, category_code: string, brand_code: string, unit_code: string, tax_code: string, price: string, cost: string, tax_rate: string}>
     */
    private function productos(int $storeId, array &$avisos): array
    {
        $filas = $this->connection->select(
            'SELECT p.p_id, p.p_code, p.p_name, p.p_type,
                    c.category_slug AS category_slug, c.category_name AS category_name,
                    u.code_name AS unit_code,
                    b.code_name AS brand_code,
                    t.code_name AS tax_code, t.taxrate AS tax_rate,
                    pts.purchase_price, pts.sell_price
             FROM product_to_store pts
             JOIN products p ON p.p_id = pts.product_id
             LEFT JOIN categorys c ON c.category_id = p.category_id
             LEFT JOIN units u ON u.unit_id = p.unit_id
             LEFT JOIN brands b ON b.brand_id = pts.brand_id
             LEFT JOIN taxrates t ON t.taxrate_id = pts.taxrate_id
             WHERE pts.store_id = ? AND pts.status = 1
             ORDER BY p.p_code, p.p_id',
            [$storeId],
        );

        // LOS PRODUCTOS SIN CODIGO Y LOS REPETIDOS: el v2 los identifica por
        // CODIGO, asi que un producto sin codigo no se puede traer y dos
        // productos con el mismo codigo no se pueden distinguir. Los dos se
        // DICEN (con su nombre, para que seccion uno sea el equivocado) y
        // NINGUNO SE INVENTA: aqui no se fabrica un codigo que el legacy no
        // tiene.
        $porCodigo = [];

        foreach ($filas as $fila) {
            $codigo = trim((string) ($fila->p_code ?? ''));

            if ($codigo === '') {
                $avisos[] = [
                    'tipo' => 'sin_codigo',
                    'codigo' => '',
                    'nombre' => (string) $fila->p_name,
                ];

                continue;
            }

            $porCodigo[$codigo][] = $fila;
        }

        $productos = [];

        foreach ($porCodigo as $codigo => $delCodigo) {
            if (count($delCodigo) > 1) {
                foreach ($delCodigo as $fila) {
                    $avisos[] = [
                        'tipo' => 'codigo_repetido',
                        'codigo' => $codigo,
                        'nombre' => (string) $fila->p_name,
                    ];
                }

                continue;
            }

            $productos[] = $this->producto($codigo, $delCodigo[0]);
        }

        return $productos;
    }

    /**
     * Un PRODUCTO: su definicion y su precio de esta tienda.
     *
     * @return array{code: string, name: string, type: string, category_code: string, brand_code: string, unit_code: string, tax_code: string, price: string, cost: string, tax_rate: string}
     */
    private function producto(string $codigo, object $fila): array
    {
        return [
            'code' => $codigo,
            'name' => (string) $fila->p_name,
            // El legacy distingue 'standard' de 'service'; el v2 distingue
            // 'product' de 'service'.
            'type' => ((string) $fila->p_type) === 'service' ? 'service' : 'product',
            'category_code' => (string) ($fila->category_slug ?? ''),
            'brand_code' => (string) ($fila->brand_code ?? ''),
            'unit_code' => (string) ($fila->unit_code ?? ''),
            'tax_code' => (string) ($fila->tax_code ?? ''),
            'price' => self::decimal($fila->sell_price ?? '0'),
            'cost' => self::decimal($fila->purchase_price ?? '0'),
            'tax_rate' => self::decimal($fila->tax_rate ?? '0'),
        ];
    }

    /**
     * Las CATEGORIAS DE GASTO del legacy: en INGLES, y el v2 las tiene en
     * espanol. No se copian: se mapean.
     *
     * @return list<array{code: string, name: string}>
     */
    private function categoriasDeGasto(): array
    {
        $filas = $this->connection->select(
            'SELECT category_name, category_slug FROM expense_categorys WHERE status = 1 ORDER BY category_id'
        );

        return array_map(
            static fn (object $fila): array => [
                'code' => (string) $fila->category_slug,
                'name' => (string) $fila->category_name,
            ],
            $filas,
        );
    }

    /**
     * Los INGRESOS del legacy: en INGLES, y el v2 los tiene en espanol. No se
     * copian: se mapean.
     *
     * @return list<array{code: string, name: string}>
     */
    private function ingresos(): array
    {
        $filas = $this->connection->select(
            'SELECT source_name, source_slug FROM income_sources WHERE status = 1 ORDER BY source_id'
        );

        return array_map(
            static fn (object $fila): array => [
                'code' => (string) $fila->source_slug,
                'name' => (string) $fila->source_name,
            ],
            $filas,
        );
    }

    /**
     * Los MEDIOS DE PAGO de una TIENDA del legacy: en INGLES, y el v2 los tiene
     * en espanol. No se copian: se mapean.
     *
     * @return list<array{code: string, name: string}>
     */
    private function mediosDePago(int $storeId): array
    {
        $filas = $this->connection->select(
            'SELECT pm.name, pm.code_name
             FROM pmethod_to_store p2s
             JOIN pmethods pm ON pm.pmethod_id = p2s.ppmethod_id
             WHERE p2s.store_id = ? AND p2s.status = 1
             ORDER BY pm.pmethod_id',
            [$storeId],
        );

        return array_map(
            static fn (object $fila): array => [
                'code' => (string) $fila->code_name,
                'name' => (string) $fila->name,
            ],
            $filas,
        );
    }

    /**
     * Un DECIMAL con la escala del dinero, como texto.
     *
     * EL PRECIO DEL LEGACY ES UN `float`: se lee como texto y se pasa por
     * `BigDecimal`, que es lo que deja el precio con la escala de la columna
     * del v2 sin el ruido de la coma flotante.
     */
    private static function decimal(mixed $valor): string
    {
        if (is_float($valor)) {
            $valor = rtrim(rtrim(number_format($valor, 10, '.', ''), '0'), '.');
        }

        return (string) BigDecimal::of((string) $valor)->toScale(self::ESCALA, RoundingMode::HALF_UP);
    }
}
