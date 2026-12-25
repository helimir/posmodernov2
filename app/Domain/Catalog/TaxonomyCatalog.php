<?php

namespace App\Domain\Catalog;

use App\Domain\Exceptions\DomainErrorCode;
use App\Domain\Exceptions\DomainException;
use Illuminate\Database\Connection;

/**
 * EL CATALOGO MAESTRO: las taxonomias del negocio.
 *
 * REGLA que fija esta clase: *un maestro del catalogo se da de alta, se edita
 * y se apaga; no se borra*. Un maestro que se usa (una categoria con
 * productos, una marca con productos) es un HECHO, y el v2 no borra hechos
 * (ADR-0004): lo apaga. Apagado deja de ofrecerse, encendido lo vuelve a
 * ofrecer, y la fila NO se destruye: los productos que la apuntan siguen
 * apuntando a ella.
 *
 * LAS CUATRO TAXONOMIAS son la misma cosa con distinto nombre: `category`,
 * `brand`, `unit` y `box`. Por eso viven en UN dominio y no en cuatro: el
 * codigo es la clave natural, el nombre no puede estar vacio y se apagan y se
 * encienden igual en las cuatro, y cuatro copias de las reglas son cuatro
 * reglas que se quedan atras.
 *
 * Y EL MAESTRO ES GLOBAL: la marca, la unidad y la caja las comparten todas
 * las tiendas del negocio. Los VINCULOS por tienda (`brand_stores` y los
 * demas) existen en el esquema, pero NADIE los lee: el estado del maestro es
 * el estado de una fila, y el maestro no es de una tienda. (Los que si se leen
 * son los de los medios de pago: `payment_method_stores.status`, y ahi el
 * estado es de la tienda.)
 *
 * Y LA CATEGORIA TIENE PADRE y las demas no: el arbol de categorias es lo que
 * el legacy tenia (`parent_id`), y un padre que no existe, o que es un
 * descendiente de la propia categoria, hace un arbol que no se puede dibujar.
 *
 * Y EL CODIGO es la clave natural: se escribe en el ALTA y NO se edita. Un
 * codigo que cambia es un codigo nuevo, y el corte con el legacy busca por
 * codigo: un codigo que se mueve deja la historia apuntando a otra cosa.
 *
 * @frases copy
 */
final readonly class TaxonomyCatalog
{
    /**
     * LAS TAXONOMIAS: el conjunto CERRADO de lo que se administra.
     *
     * Y LA TABLA es el IDENTIFICADOR: sale de aqui, nunca de la peticion. Un
     * identificador que se interpola sin lista blanca es una inyeccion.
     *
     * @var array<string, array{table: string, parent: bool}>
     */
    public const TAXONOMIAS = [
        'category' => ['table' => 'categories', 'parent' => true],
        'brand' => ['table' => 'brands', 'parent' => false],
        'unit' => ['table' => 'units', 'parent' => false],
        'box' => ['table' => 'boxes', 'parent' => false],
    ];

    /**
     * El tope del CODIGO: el de la columna (`string(50)`).
     */
    private const CODIGO_MAXIMO = 50;

    /**
     * El tope del NOMBRE: el de la columna (`string(255)`).
     */
    private const NOMBRE_MAXIMO = 255;

    public function __construct(private Connection $connection) {}

    /**
     * El ALTA de un maestro del catalogo.
     *
     * Y EL MAESTRO NACE ACTIVO: un maestro nuevo se ofrece, y apagarlo es una
     * decision posterior y explicita.
     *
     * @param  string  $taxonomy  La taxonomia: `category`, `brand`, `unit` o
     *                            `box`.
     * @param  int|null  $parentId  El padre (solo lo tiene la categoria).
     *
     * @throws DomainException Cuando la taxonomia no existe, el codigo esta
     *                         vacio o no cabe, el nombre esta vacio o no cabe,
     *                         el codigo ya esta en uso, o el padre no existe.
     */
    public function create(string $taxonomy, string $code, string $name, ?int $parentId = null): int
    {
        $tabla = $this->table($taxonomy);
        $codigo = $this->code($code);
        $nombre = $this->name($name);

        // La clave natural es UNICA: el error lo dice el DOMINIO, con sus
        // palabras, y no PostgreSQL con las suyas.
        if ($this->exists($tabla, $codigo)) {
            throw new DomainException(DomainErrorCode::CATALOG_CODE_DUPLICATED, ['code' => $codigo]);
        }

        $fila = [
            'code' => $codigo,
            'name' => $nombre,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($this->hasParent($taxonomy)) {
            $fila['parent_id'] = $this->parentId($taxonomy, $parentId);
        }

        return (int) $this->connection->table($tabla)->insertGetId($fila);
    }

    /**
     * La EDICION de un maestro: su NOMBRE (y su padre, si lo tiene).
     *
     * Y EL CODIGO NO SE EDITA: es la clave natural, y una clave natural que
     * se mueve deja la historia apuntando a otra cosa.
     *
     * @throws DomainException Cuando la taxonomia no existe, el maestro no
     *                         existe, el nombre esta vacio o no cabe, o el
     *                         padre no existe (o seria un ciclo).
     */
    public function rename(string $taxonomy, int $id, string $name, ?int $parentId = null): void
    {
        $tabla = $this->table($taxonomy);

        // El maestro tiene que EXISTIR: editar lo que no esta no es editar.
        $this->master($taxonomy, $id);

        $cambios = [
            'name' => $this->name($name),
            'updated_at' => now(),
        ];

        if ($this->hasParent($taxonomy)) {
            $cambios['parent_id'] = $this->parentId($taxonomy, $parentId, $id);
        }

        $this->connection->table($tabla)->where('id', $id)->update($cambios);
    }

    /**
     * APAGA un maestro del catalogo.
     *
     * REGLA que fija este metodo: *apagar no es borrar*. La fila se queda (su
     * historia se queda) y deja de ofrecerse: los productos que la apuntan
     * siguen apuntando a ella, y por eso el producto no se rompe.
     *
     * @throws DomainException Cuando la taxonomia no existe o el maestro no
     *                         existe.
     */
    public function deactivate(string $taxonomy, int $id): void
    {
        $this->master($taxonomy, $id);

        $this->connection->table($this->table($taxonomy))->where('id', $id)->update([
            'is_active' => false,
            'updated_at' => now(),
        ]);
    }

    /**
     * ENCIENDE un maestro apagado.
     *
     * Es lo inverso de apagarlo en el ESTADO: la fila vuelve a ofrecerse y no
     * le pasa nada mas (apagar no quito nada: no habia vinculos que quitar).
     *
     * @throws DomainException Cuando la taxonomia no existe o el maestro no
     *                         existe.
     */
    public function activate(string $taxonomy, int $id): void
    {
        $this->master($taxonomy, $id);

        $this->connection->table($this->table($taxonomy))->where('id', $id)->update([
            'is_active' => true,
            'updated_at' => now(),
        ]);
    }

    /**
     * LOS MAESTROS de una taxonomia: los activos, o todos.
     *
     * Y EL ORDEN es el del NOMBRE (y el id de desempate): una lista que
     * depende del orden en que se escribieron las filas es una lista que
     * cambia sola.
     *
     * @return list<array{id: int, code: string, name: string, is_active: bool, parent_id: int|null}>
     *
     * @throws DomainException Cuando la taxonomia no existe.
     */
    public function all(string $taxonomy, bool $includeInactive = false): array
    {
        $tabla = $this->table($taxonomy);

        $columnas = ['id', 'code', 'name', 'is_active'];

        if ($this->hasParent($taxonomy)) {
            $columnas[] = 'parent_id';
        }

        $consulta = $this->connection->table($tabla)->orderBy('name')->orderBy('id');

        if (! $includeInactive) {
            $consulta->where('is_active', true);
        }

        $filas = $consulta->get($columnas);

        $maestros = [];

        foreach ($filas as $fila) {
            $maestros[] = [
                'id' => (int) $fila->id,
                'code' => (string) $fila->code,
                'name' => (string) $fila->name,
                'is_active' => (bool) $fila->is_active,
                'parent_id' => $this->hasParent($taxonomy) && $fila->parent_id !== null
                    ? (int) $fila->parent_id
                    : null,
            ];
        }

        return $maestros;
    }

    /**
     * La TABLA de una taxonomia: el identificador, que sale de la lista
     * blanca y de ninguna parte mas.
     *
     * @throws DomainException Cuando la taxonomia no existe.
     */
    private function table(string $taxonomy): string
    {
        if (! isset(self::TAXONOMIAS[$taxonomy])) {
            throw new DomainException(DomainErrorCode::CATALOG_TAXONOMY_UNKNOWN, ['taxonomy' => $taxonomy]);
        }

        return self::TAXONOMIAS[$taxonomy]['table'];
    }

    /**
     * ¿Esta taxonomia tiene PADRE? Solo la categoria: el arbol de categorias
     * es lo que el legacy tenia.
     */
    private function hasParent(string $taxonomy): bool
    {
        return self::TAXONOMIAS[$taxonomy]['parent'] ?? false;
    }

    /**
     * El CODIGO: la clave natural del maestro.
     *
     * Y SE ESCRIBE TAL CUAL (recortado), sin mayusculas forzadas: el corte con
     * el legacy trae el codigo del legacy (`alimentos`) y la demostracion
     * trae el suyo (`DEMO-CAT-ALIMENTOS`), y un codigo que cambia al
     * escribirse deja de ser la clave que el corte busca.
     *
     * Y DOS FORMAS DEL MISMO CODIGO SON EL MISMO CODIGO: la unicidad no
     * distingue mayusculas, porque un maestro con dos claves es un maestro
     * que nadie sabe cual es.
     *
     * @throws DomainException Cuando el codigo esta vacio o no cabe.
     */
    private function code(string $code): string
    {
        $codigo = trim($code);

        if ($codigo === '') {
            throw new DomainException(DomainErrorCode::CATALOG_CODE_EMPTY, []);
        }

        if (mb_strlen($codigo) > self::CODIGO_MAXIMO) {
            throw new DomainException(DomainErrorCode::CATALOG_CODE_TOO_LONG, ['max' => self::CODIGO_MAXIMO]);
        }

        return $codigo;
    }

    /**
     * El NOMBRE del maestro: lo que ve la persona.
     *
     * @throws DomainException Cuando el nombre esta vacio o no cabe.
     */
    private function name(string $name): string
    {
        $nombre = trim($name);

        if ($nombre === '') {
            throw new DomainException(DomainErrorCode::CATALOG_NAME_EMPTY, []);
        }

        if (mb_strlen($nombre) > self::NOMBRE_MAXIMO) {
            throw new DomainException(DomainErrorCode::CATALOG_NAME_TOO_LONG, ['max' => self::NOMBRE_MAXIMO]);
        }

        return $nombre;
    }

    /**
     * ¿Ya hay un maestro con este CODIGO? (sin distinguir mayusculas)
     */
    private function exists(string $tabla, string $codigo): bool
    {
        return $this->connection->table($tabla)
            ->whereRaw('upper(code) = ?', [mb_strtoupper($codigo)])
            ->exists();
    }

    /**
     * El MAESTRO de una taxonomia, o un fallo si no existe.
     *
     * @throws DomainException Cuando el maestro no existe.
     */
    private function master(string $taxonomy, int $id): object
    {
        $fila = $this->connection->table($this->table($taxonomy))->where('id', $id)->first();

        if ($fila === null) {
            throw new DomainException(DomainErrorCode::CATALOG_MASTER_NOT_FOUND, ['id' => $id]);
        }

        return $fila;
    }

    /**
     * El PADRE de una categoria: tiene que EXISTIR, y no puede ser un
     * descendiente de la propia categoria.
     *
     * @param  int|null  $maestroId  La categoria que se esta editando (si se
     *                               esta editando).
     *
     * @throws DomainException Cuando el padre no existe o seria un ciclo.
     */
    private function parentId(string $taxonomy, ?int $parentId, ?int $maestroId = null): ?int
    {
        if (! $this->hasParent($taxonomy) || $parentId === null) {
            return null;
        }

        $padre = $this->connection->table('categories')->where('id', $parentId)->first();

        if ($padre === null) {
            throw new DomainException(DomainErrorCode::CATALOG_PARENT_NOT_FOUND, ['parent' => $parentId]);
        }

        // El ARBOL NO TIENE CICLOS: el padre no puede ser la categoria misma
        // ni un descendiente suyo.
        if ($maestroId !== null && $this->isDescendant($maestroId, $parentId)) {
            throw new DomainException(DomainErrorCode::CATALOG_PARENT_CYCLE, ['parent' => $parentId]);
        }

        return $parentId;
    }

    /**
     * ¿La categoria es un DESCENDIENTE de la otra? (sube por el arbol)
     */
    private function isDescendant(int $maestroId, int $parentId): bool
    {
        $actual = $parentId;
        $vistos = [];

        while ($actual !== null && ! isset($vistos[$actual])) {
            if ($actual === $maestroId) {
                return true;
            }

            $vistos[$actual] = true;

            $padre = $this->connection->table('categories')->where('id', $actual)->value('parent_id');
            $actual = $padre === null ? null : (int) $padre;
        }

        return false;
    }
}
