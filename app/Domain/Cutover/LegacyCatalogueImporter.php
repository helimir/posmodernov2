<?php

namespace App\Domain\Cutover;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use App\Domain\Fiscal\StoreFiscalProfileResolver;
use App\Domain\Fiscal\TaxRateResolver;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DateTimeImmutable;
use Illuminate\Database\Connection;

/**
 * La CARGA del CATALOGO del legacy: las definiciones y los precios, en el v2.
 *
 * REGLA que fija esta clase: *el catalogo se carga de un fichero, no a mano*.
 * El catalogo escala con el negocio (cientos de productos) y el dia del corte
 * no puede depender de que alguien escriba un `tinker` por producto. El
 * fichero sale del legacy (que es donde esta el catalogo) y entra en el v2 con
 * una sola operacion.
 *
 * Y EL CATALOGO Y EL STOCK SON DOS IMPORTACIONES DISTINTAS, Y NINGUNA ESCRIBE
 * EN EL TERRENO DE LA OTRA: esta clase trae las DEFINICIONES (el producto, su
 * categoria, su marca, su unidad, su impuesto y sus PRECIOS) y NO toca las
 * EXISTENCIAS. Las existencias las trae la importacion de los SALDOS, que ya
 * existe, y alli se certifican. Dos fuentes para el stock son dos verdades, y
 * una cantidad de stock sin el producto al que pertenece no es nada.
 *
 * Y LA IDENTIFICACION ES POR CODIGO, NO POR ID: el legacy identifica por id
 * (el `category_id` de un producto es un id, y el `taxrate_id` tambien), y el
 * v2 por codigo. Aqui se resuelve o se CREA por codigo (la clave natural), de
 * manera que el mismo catalogo importado dos veces NO duplica nada: lo
 * actualiza.
 *
 * Y EL CATALOGO PROPIO DE LA APLICACION NO SE COPIA: SE TRADUCE. Las
 * categorias de gasto, los ingresos y las formas de pago del legacy estan en
 * INGLES, y el v2 los tiene en ESPANOL. Aqui NO se crea ninguna fila de esas
 * tres familias: se MAPEA cada fila del legacy contra la tabla de
 * EQUIVALENCIAS (`legacy_catalogue_equivalences`, que es DATO y no codigo), y
 * lo que no se pudo mapear se DICE EN VOZ ALTA, porque un nombre ingles en la
 * interfaz del v2 es un defecto. Los nombres de los productos, de las
 * categorias, de las marcas y de las unidades son del cliente y vienen tal
 * cual.
 *
 * Y LA IMPORTACION ES ATOMICA: un error en una linea aborta el fichero entero
 * (o entra todo el fichero o no entra nada).
 *
 * @frases diagnostico
 */
final class LegacyCatalogueImporter
{
    /**
     * La ESCALA del dinero: la de las columnas del v2 (`decimal(25,4)`).
     */
    private const ESCALA = 4;

    /**
     * Las FAMILIAS del catalogo PROPIO de la aplicacion: las del legacy y las
     * del v2.
     *
     * @var array<string, array{legacy: string, nuevo: string}>
     */
    private const FAMILIAS_PROPIAS = [
        'expense_categories' => ['legacy' => 'expense_categorys', 'nuevo' => 'expense_categories'],
        'income_sources' => ['legacy' => 'income_sources', 'nuevo' => 'income_sources'],
        'payment_methods' => ['legacy' => 'pmethods', 'nuevo' => 'payment_methods'],
    ];

    /**
     * La TABLA del legacy donde vive el IMPUESTO: su tasa.
     */
    private const TABLA_DE_IMPUESTO = 'taxrates';

    /**
     * La TABLA del v2 donde vive la CATEGORIA fiscal.
     */
    private const TABLA_DE_CATEGORIA_FISCAL = 'tax_categories';

    /**
     * Los CODIGOS de los maestros, ya resueltos: codigo => identificador.
     *
     * @var array<string, array<string, int>>
     */
    private array $codigos = [
        'categories' => [],
        'brands' => [],
        'units' => [],
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly StoreFiscalProfileResolver $profiles,
        private readonly TaxRateResolver $rates,
    ) {}

    /**
     * CARGA el catalogo del legacy en una tienda del v2.
     *
     * @param  int  $storeId  La tienda del v2.
     * @param  array<string, list<array<string, string>>>  $catalogo  Las lineas del CSV, por familia.
     * @return array{creados: array<string, int>, actualizados: array<string, int>, mapeados: list<array<string, string>>, sin_mapear: list<array<string, string>>, avisos: list<array<string, string>>}
     *
     * @throws DomainException Cuando una linea no es valida: el fichero entero
     *                         se rechaza.
     */
    public function import(int $storeId, array $catalogo): array
    {
        $informe = [
            'creados' => [
                'categorias' => 0, 'marcas' => 0, 'unidades' => 0,
                'productos' => 0, 'fichas' => 0, 'medios_de_pago' => 0,
            ],
            'actualizados' => [
                'categorias' => 0, 'marcas' => 0, 'unidades' => 0,
                'productos' => 0, 'fichas' => 0, 'medios_de_pago' => 0,
            ],
            'mapeados' => [],
            'sin_mapear' => [],
            'avisos' => [],
        ];

        // El PERFIL FISCAL de la tienda: sin el no hay donde buscar la
        // categoria fiscal del producto. Se resuelve ANTES de la transaccion
        // (que es donde se falla, si se falla).
        $perfil = $this->perfil($storeId, $informe);

        $this->connection->transaction(function () use ($storeId, $catalogo, $perfil, &$informe): void {
            $this->categorias($catalogo['categories'] ?? [], $informe);
            $this->marcas($catalogo['brands'] ?? [], $informe);
            $this->unidades($catalogo['units'] ?? [], $informe);
            $this->productos($storeId, $catalogo['products'] ?? [], $perfil, $informe);
            $this->catalogoPropio($storeId, $catalogo, $informe);
        });

        return $informe;
    }

    /**
     * Las CATEGORIAS del catalogo, por su codigo.
     *
     * @param  list<array<string, string>>  $lineas
     * @param  array<string, mixed>  $informe
     */
    private function categorias(array $lineas, array &$informe): void
    {
        foreach ($lineas as $linea) {
            $codigo = $this->valida($linea, 'code', 'la categoria');

            $estado = $this->escribe('categories', ['code' => $codigo], [
                'code' => $codigo,
                'name' => $linea['name'] ?? '',
            ]);

            $this->cuenta($estado, 'categorias', $informe);
            $this->codigos['categories'][$codigo] = (int) $this->connection->table('categories')
                ->where('code', $codigo)->value('id');
        }

        // El PADRE, en una segunda pasada: el padre tiene que existir antes
        // de que un hijo lo apunte.
        foreach ($lineas as $linea) {
            $codigo = $linea['code'] ?? '';
            $padre = trim((string) ($linea['parent_code'] ?? ''));

            if ($padre === '') {
                continue;
            }

            $idDelPadre = $this->codigos['categories'][$padre] ?? null;

            if ($idDelPadre === null) {
                $informe['avisos'][] = [
                    'familia' => 'categories',
                    'codigo' => $codigo,
                    'detalle' => "la categoria declara el padre '{$padre}' y el catalogo no lo tiene",
                ];

                continue;
            }

            $id = $this->codigos['categories'][$codigo] ?? null;

            if ($id === null) {
                continue;
            }

            $this->connection->table('categories')->where('id', $id)->update([
                'parent_id' => $idDelPadre,
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Las MARCAS del catalogo, por su codigo.
     *
     * @param  list<array<string, string>>  $lineas
     * @param  array<string, mixed>  $informe
     */
    private function marcas(array $lineas, array &$informe): void
    {
        foreach ($lineas as $linea) {
            $codigo = $this->valida($linea, 'code', 'la marca');

            $estado = $this->escribe('brands', ['code' => $codigo], [
                'code' => $codigo,
                'name' => $linea['name'] ?? '',
            ]);

            $this->cuenta($estado, 'marcas', $informe);
            $this->codigos['brands'][$codigo] = (int) $this->connection->table('brands')
                ->where('code', $codigo)->value('id');
        }
    }

    /**
     * Las UNIDADES del catalogo, por su codigo.
     *
     * @param  list<array<string, string>>  $lineas
     * @param  array<string, mixed>  $informe
     */
    private function unidades(array $lineas, array &$informe): void
    {
        foreach ($lineas as $linea) {
            $codigo = $this->valida($linea, 'code', 'la unidad');

            $estado = $this->escribe('units', ['code' => $codigo], [
                'code' => $codigo,
                'name' => $linea['name'] ?? '',
            ]);

            $this->cuenta($estado, 'unidades', $informe);
            $this->codigos['units'][$codigo] = (int) $this->connection->table('units')
                ->where('code', $codigo)->value('id');
        }
    }

    /**
     * Los PRODUCTOS del catalogo, con su FICHA de tienda y sus PRECIOS.
     *
     * LA FICHA es lo que hace que el producto se venda en ESA tienda, y lo que
     * lleva el PRECIO (el que se vende) y el COSTE (la base del margen). Y lo
     * que NO lleva son las EXISTENCIAS: el stock es cosa de la importacion de
     * los saldos, y aqui no se escribe.
     *
     * @param  list<array<string, string>>  $lineas
     * @param  array<string, mixed>  $informe
     */
    private function productos(int $storeId, array $lineas, ?int $perfil, array &$informe): void
    {
        foreach ($lineas as $linea) {
            $codigo = $this->valida($linea, 'code', 'el producto');

            $categoria = $this->idDe('categories', $linea['category_code'] ?? '', 'categoria', $codigo);
            $marca = $this->idDe('brands', $linea['brand_code'] ?? '', 'marca', $codigo);
            $unidad = $this->idDe('units', $linea['unit_code'] ?? '', 'unidad', $codigo);

            $estado = $this->escribe('products', ['code' => $codigo], [
                'code' => $codigo,
                'name' => $linea['name'] ?? '',
                'type' => ($linea['type'] ?? '') === 'service' ? 'service' : 'product',
                'category_id' => $categoria,
                'brand_id' => $marca,
                'unit_id' => $unidad,
            ]);

            $this->cuenta($estado, 'productos', $informe);

            $id = (int) $this->connection->table('products')->where('code', $codigo)->value('id');

            $precio = $this->importe($linea['price'] ?? '', 'el precio', $codigo);
            $coste = $this->importe($linea['cost'] ?? '', 'el coste', $codigo);

            // EL COSTE A CERO NO ES UN COSTE: se traslada tal cual (que es lo
            // que dice el legacy) y se AVISA, porque un coste de cero no es un
            // coste: es una ficha sin el dato.
            if ($coste === '0.0000') {
                $informe['avisos'][] = [
                    'familia' => 'products',
                    'codigo' => $codigo,
                    'detalle' => 'el coste del legacy es CERO: un coste a cero no es un coste, y se traslada tal cual',
                ];
            }

            // El IMPUESTO del legacy es POR TIENDA (vive en la ficha del
            // legacy), asi que aqui es el OVERRIDE de la tienda: el producto no
            // lleva la tasa en si, la lleva la ficha de la tienda.
            $impuesto = $this->impuesto($linea['tax_code'] ?? '', $linea['tax_rate'] ?? '', $perfil, $codigo, $informe);

            $estado = $this->escribe('product_stores', ['product_id' => $id, 'store_id' => $storeId], [
                'product_id' => $id,
                'store_id' => $storeId,
                'tax_category_id' => $impuesto,
                'purchase_price' => $coste,
                'sell_price' => $precio,
                // EL STOCK NO SE ESCRIBE AQUI: lo trae la importacion de los
                // saldos, y el cache se refresca desde los lotes.
                'quantity_in_stock' => '0.0000',
                'status' => 'active',
                'sort_order' => 0,
            ]);

            $this->cuenta($estado, 'fichas', $informe);
        }
    }

    /**
     * El CATALOGO PROPIO de la aplicacion: se MAPEA, no se copia.
     *
     * @param  array<string, list<array<string, string>>>  $catalogo
     * @param  array<string, mixed>  $informe
     */
    private function catalogoPropio(int $storeId, array $catalogo, array &$informe): void
    {
        foreach (self::FAMILIAS_PROPIAS as $familia => $tablas) {
            foreach ($catalogo[$familia] ?? [] as $linea) {
                $codigo = (string) ($linea['code'] ?? '');
                $nombre = (string) ($linea['name'] ?? '');

                $equivalencia = $this->connection->table('legacy_catalogue_equivalences')
                    ->where('legacy_table', $tablas['legacy'])
                    ->where('legacy_code', $codigo)
                    ->first();

                if ($equivalencia === null || $equivalencia->new_code === null) {
                    $informe['sin_mapear'][] = [
                        'familia' => $familia,
                        'legacy' => $codigo,
                        'nombre' => $nombre,
                        'motivo' => 'no hay equivalencia declarada',
                    ];

                    continue;
                }

                $destino = $this->connection->table($tablas['nuevo'])
                    ->where('code', $equivalencia->new_code)
                    ->first();

                if ($destino === null) {
                    $informe['sin_mapear'][] = [
                        'familia' => $familia,
                        'legacy' => $codigo,
                        'nombre' => $nombre,
                        'motivo' => "la equivalencia apunta a '{$equivalencia->new_code}' y el v2 no tiene esa fila",
                    ];

                    continue;
                }

                $informe['mapeados'][] = [
                    'familia' => $familia,
                    'legacy' => $codigo,
                    'nombre' => $nombre,
                    'nuevo' => (string) $equivalencia->new_code,
                    'destino' => (string) $destino->name,
                ];

                if ($familia === 'payment_methods') {
                    $this->vinculoDeMedioDePago((int) $destino->id, $storeId, $informe);
                }
            }
        }
    }

    /**
     * El VINCULO del medio de pago con la tienda.
     *
     * Sin el, la caja de esa tienda no tiene CON QUE COBRAR: los medios de
     * pago se leen por tienda (`payment_method_stores`).
     *
     * @param  array<string, mixed>  $informe
     */
    private function vinculoDeMedioDePago(int $medioId, int $storeId, array &$informe): void
    {
        $estado = $this->escribe('payment_method_stores', ['payment_method_id' => $medioId, 'store_id' => $storeId], [
            'payment_method_id' => $medioId,
            'store_id' => $storeId,
            'status' => 'active',
            'sort_order' => 0,
        ]);

        $this->cuenta($estado, 'medios_de_pago', $informe);
    }

    /**
     * La CATEGORIA FISCAL del producto, por la equivalencia del impuesto del
     * legacy.
     *
     * Y SI NO HAY EQUIVALENCIA, NO HAY TRATAMIENTO FISCAL: el producto se
     * queda sin la categoria de la tienda, y se dice. Un producto sin
     * tratamiento fiscal no se cobra en silencio: la ficha avisa.
     *
     * @param  array<string, mixed>  $informe
     */
    private function impuesto(string $codigo, string $porcentaje, ?int $perfil, string $producto, array &$informe): ?int
    {
        if ($codigo === '') {
            return null;
        }

        $equivalencia = $this->connection->table('legacy_catalogue_equivalences')
            ->where('legacy_table', self::TABLA_DE_IMPUESTO)
            ->where('legacy_code', $codigo)
            ->first();

        if ($equivalencia === null || $equivalencia->new_code === null) {
            $informe['avisos'][] = [
                'familia' => 'products',
                'codigo' => $producto,
                'detalle' => "el legacy aplica el impuesto '{$codigo}' y no hay equivalencia: el producto se queda sin tratamiento fiscal",
            ];

            return null;
        }

        if ($perfil === null) {
            $informe['avisos'][] = [
                'familia' => 'products',
                'codigo' => $producto,
                'detalle' => 'la tienda no tiene perfil fiscal: el producto se queda sin tratamiento fiscal',
            ];

            return null;
        }

        $categoria = $this->connection->table(self::TABLA_DE_CATEGORIA_FISCAL)
            ->where('fiscal_profile_id', $perfil)
            ->where('code', $equivalencia->new_code)
            ->first();

        if ($categoria === null) {
            $informe['avisos'][] = [
                'familia' => 'products',
                'codigo' => $producto,
                'detalle' => "la equivalencia del impuesto apunta a '{$equivalencia->new_code}' y el perfil fiscal de la tienda no tiene esa categoria",
            ];

            return null;
        }

        $this->comparaElPorcentaje((int) $categoria->id, $porcentaje, $codigo, $producto, $informe);

        return (int) $categoria->id;
    }

    /**
     * COMPARA el porcentaje del legacy con el del v2, y AVISA si no coinciden.
     *
     * EL PORCENTAJE LO DECLARA EL PERFIL FISCAL del v2, no el legacy: asi que
     * una diferencia no es un error del import, es un hecho que hay que ver
     * antes del corte (el legacy puede estar cobrando una tasa que ya no es
     * la del pais).
     *
     * @param  array<string, mixed>  $informe
     */
    private function comparaElPorcentaje(int $categoriaId, string $porcentaje, string $codigo, string $producto, array &$informe): void
    {
        if ($porcentaje === '') {
            return;
        }

        $tasa = $this->rates->resolve($categoriaId, new DateTimeImmutable('today'));

        if ($tasa === null) {
            return;
        }

        if (BigDecimal::of($porcentaje)->isEqualTo(BigDecimal::of($tasa['percentage']))) {
            return;
        }

        $informe['avisos'][] = [
            'familia' => 'products',
            'codigo' => $producto,
            'detalle' => sprintf(
                'el legacy aplica el impuesto %s al %s%% y el v2 cobra el %s%%: la equivalencia la declara el mantenedor',
                $codigo,
                rtrim(rtrim($porcentaje, '0'), '.'),
                rtrim(rtrim((string) $tasa['percentage'], '0'), '.')
            ),
        ];
    }

    /**
     * EL PERFIL FISCAL de la tienda: sin el no hay donde buscar la categoria
     * fiscal del producto.
     *
     * @param  array<string, mixed>  $informe
     */
    private function perfil(int $storeId, array &$informe): ?int
    {
        try {
            return $this->profiles->resolve($storeId, now()->format('Y-m-d'));
        } catch (DomainException $fallo) {
            $informe['avisos'][] = [
                'familia' => 'products',
                'codigo' => '',
                'detalle' => 'la tienda no tiene perfil fiscal vigente: los productos se quedan sin tratamiento fiscal',
            ];

            return null;
        }
    }

    /**
     * El IDENTIFICADOR de un maestro por su codigo.
     *
     * Un codigo VACIO es "no tiene": el producto se queda sin esa cosa. Un
     * codigo que NO SE RESUELVE es un ERROR: el fichero entero se rechaza,
     * porque un producto con la clasificacion perdida es un catalogo roto.
     */
    private function idDe(string $familia, string $codigo, string $que, string $producto): ?int
    {
        $codigo = trim($codigo);

        if ($codigo === '') {
            return null;
        }

        $id = $this->codigos[$familia][$codigo] ?? null;

        if ($id === null) {
            throw new DomainException(
                DomainErrorCode::CUTOVER_DIAGNOSTICO_CATALOGO_CLASIFICACION_DESCONOCIDA,
                [
                    'detail' => "El producto {$producto} declara {$que} \"{$codigo}\" y el catalogo no la tiene.",
                ]
            );
        }

        return $id;
    }

    /**
     * UNA FILA de un maestro: creada, actualizada, o sin cambios.
     *
     * REGLA que fija este metodo: *lo que no cambia no se escribe*. Importar
     * el mismo catalogo dos veces no puede dejar el catalogo "tocado" (con su
     * `updated_at` cambiado) cuando los datos son los mismos: la segunda
     * importacion tiene que decir que no ha cambiado nada.
     *
     * @param  array<string, mixed>  $donde
     * @param  array<string, mixed>  $valores
     * @return string `creado`, `actualizado` o `sin_cambios`.
     */
    private function escribe(string $tabla, array $donde, array $valores): string
    {
        $consulta = $this->connection->table($tabla);

        foreach ($donde as $columna => $valor) {
            $consulta->where($columna, $valor);
        }

        $actual = $consulta->first();

        if ($actual === null) {
            $this->connection->table($tabla)->insert(
                $valores + ['created_at' => now(), 'updated_at' => now()]
            );

            return 'creado';
        }

        $cambios = [];

        foreach ($valores as $columna => $valor) {
            if ((string) ($actual->{$columna} ?? '') !== (string) $valor) {
                $cambios[$columna] = $valor;
            }
        }

        if ($cambios === []) {
            return 'sin_cambios';
        }

        $this->connection->table($tabla)->where('id', $actual->id)->update(
            $cambios + ['updated_at' => now()]
        );

        return 'actualizado';
    }

    /**
     * CUENTA lo que ha pasado con una familia.
     *
     * @param  array<string, mixed>  $informe
     */
    private function cuenta(string $estado, string $familia, array &$informe): void
    {
        if ($estado === 'creado') {
            $informe['creados'][$familia]++;

            return;
        }

        if ($estado === 'actualizado') {
            $informe['actualizados'][$familia]++;
        }
    }

    /**
     * VALIDA una linea antes de escribirla.
     *
     * @param  array<string, string>  $linea
     *
     * @throws DomainException Cuando la linea no es valida.
     */
    private function valida(array $linea, string $columna, string $que): string
    {
        $valor = trim((string) ($linea[$columna] ?? ''));

        if ($valor === '') {
            throw new DomainException(
                DomainErrorCode::CUTOVER_DIAGNOSTICO_CATALOGO_CODIGO_FALTANTE,
                ['detail' => "Falta el codigo de {$que} en el fichero del catalogo."]
            );
        }

        return $valor;
    }

    /**
     * Un IMPORTE del fichero, con la escala de la columna del v2.
     *
     * @throws DomainException Cuando el importe no es un decimal valido.
     */
    private function importe(string $valor, string $que, string $codigo): string
    {
        $valor = trim($valor);

        if (preg_match('/^-?\d+(\.\d+)?$/', $valor) !== 1) {
            throw new DomainException(
                DomainErrorCode::CUTOVER_DIAGNOSTICO_CATALOGO_IMPORTE_INVALIDO,
                ['detail' => "El {$que} del producto {$codigo} (\"{$valor}\") no es un importe valido."]
            );
        }

        return (string) BigDecimal::of($valor)->toScale(self::ESCALA, RoundingMode::HALF_UP);
    }
}
