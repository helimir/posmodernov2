<?php

namespace App\Http\Controllers;

use App\Domain\Catalog\TaxonomyCatalog;
use App\Domain\Exceptions\DomainException;
use App\Support\Audit\AuditWriter;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La ADMINISTRACION del CATALOGO MAESTRO: las categorias, las marcas, las
 * unidades y las cajas.
 *
 * REGLA que fija esta clase: *el catalogo maestro se administra desde la
 * aplicacion, y se apaga; no se borra*. Un maestro que se usa es un HECHO, y
 * el v2 no borra hechos (ADR-0004): lo apaga. Apagado deja de ofrecerse,
 * encendido lo vuelve a ofrecer, y la fila NO se destruye: los productos que
 * la apuntan siguen apuntando a ella.
 *
 * Y LAS CUATRO TAXONOMIAS son la misma cosa con distinto nombre, y por eso
 * tienen UNA puerta: la taxonomia va en la URL y el DOMINIO decide que tabla
 * es (la lista blanca es suya). Una taxonomia que no existe no llega ni a la
 * consulta: la ruta la acota.
 *
 * Y LOS MAESTROS SON GLOBALES: los comparten todas las tiendas del negocio, y
 * por eso su fila de auditoria NO lleva tienda. Los vinculos por tienda
 * (`category_stores` y los demas) existen en el esquema y NADIE los lee: no
 * se tocan.
 *
 * Y EL PERMISO DE CADA RUTA es el suyo, y lo dice la ruta (no el
 * controlador): `taxonomy.read` para VER los maestros, `taxonomy.create` para
 * DARLOS DE ALTA (instalar no es supervisar) y `taxonomy.update` para
 * CAMBIARLOS (el nombre, el padre y el estado). Los del catalogo de PRODUCTOS
 * (`catalog.read`, `catalog.create`, `catalog.update`) son otra puerta: no
 * abren esta.
 *
 * Y LA CONSTANCIA: cada escritura deja su fila en `audit_logs`, con quien la
 * hizo y desde donde. Un cambio de administracion que no se puede revisar no
 * es un cambio administrable.
 */
class TaxonomyAdministrationController extends Controller
{
    /**
     * La ACCION de la auditoria: se ha dado de alta un maestro.
     */
    private const ACCION_ALTA = 'taxonomy.created';

    /**
     * La ACCION de la auditoria: se ha editado un maestro (su nombre o su
     * padre).
     */
    private const ACCION_RENOMBRE = 'taxonomy.renamed';

    /**
     * La ACCION de la auditoria: se ha apagado un maestro.
     */
    private const ACCION_APAGADO = 'taxonomy.deactivated';

    /**
     * La ACCION de la auditoria: se ha encendido un maestro.
     */
    private const ACCION_ENCENDIDO = 'taxonomy.activated';

    public function __construct(
        private readonly Connection $connection,
        private readonly AuditWriter $audit,
    ) {}

    /**
     * La PANTALLA de las taxonomias: las cuatro, con sus maestros y su estado.
     *
     * Y LAS CUATRO EN UNA SOLA PANTALLA: son la misma cosa con distinto nombre
     * (lo dice el dominio), y cuatro pantallas serían cuatro copias de la
     * misma pantalla. Y LOS MAESTROS APAGADOS TAMBIEN SE ENSEÑAN: el estado
     * es lo que hay que ver para saber si el negocio lo ofrece, y apagar NO
     * es borrar (ADR-0004): la fila se queda.
     *
     * @return array<string, mixed>
     */
    public function index(Request $request): Response
    {
        return Inertia::render('taxonomies/index', [
            'taxonomies' => $this->taxonomias(),
        ]);
    }

    /**
     * La LISTA de los maestros de una taxonomia: TODOS, con su estado.
     *
     * Y LOS APAGADOS TAMBIEN: el estado (activo o apagado) es lo que hay que
     * ver para saber si el negocio lo ofrece, y un maestro apagado que no sale
     * en la lista es un maestro que no existe a ojos de quien administra.
     */
    public function masters(Request $request, string $taxonomy): JsonResponse
    {
        try {
            $maestros = $this->catalogo()->all($taxonomy, true);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        return response()->json([
            'taxonomy' => $taxonomy,
            'masters' => $maestros,
        ]);
    }

    /**
     * El ALTA de un maestro: su codigo (la clave natural) y su nombre.
     *
     * Y EL MAESTRO NACE ACTIVO: un maestro nuevo se ofrece, y apagarlo es una
     * decision posterior y explicita.
     *
     * Y EL PADRE (solo la categoria): lo declara el DOMINIO, que comprueba
     * que exista y que el arbol no tenga ciclos.
     */
    public function store(Request $request, string $taxonomy): JsonResponse
    {
        try {
            $datos = $request->validate([
                'code' => ['nullable', 'string'],
                'name' => ['nullable', 'string'],
                'parent_id' => ['nullable', 'integer'],
            ]);
        } catch (ValidationException $fallo) {
            // EL CONTRATO DE ERROR de la API es un 422 con su `errorMsg`, y el
            // motivo sale del CATALOGO: un texto escrito en el controlador es un
            // mensaje que nadie traduce y nadie revisa.
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('taxonomies.datos_invalidos'),
            ], 422);
        }

        try {
            $id = $this->catalogo()->create(
                $taxonomy,
                (string) ($datos['code'] ?? ''),
                (string) ($datos['name'] ?? ''),
                $this->padre($datos),
            );
        } catch (DomainException $fallo) {
            // EL DOMINIO HABLA CODIGOS, y la frase vive en el catalogo: el
            // codigo se resuelve con `translateCode`, que es la misma tabla y
            // la misma cadena de respaldo.
            return $this->falloDelDominio($fallo);
        }

        $maestro = $this->maestro($taxonomy, $id);

        $this->audit->recordFor(
            $request,
            self::ACCION_ALTA,
            $taxonomy,
            $id,
            $this->contexto($maestro, $taxonomy),
        );

        return response()->json($maestro, 201);
    }

    /**
     * La EDICION de un maestro: su NOMBRE (y su padre, si lo tiene).
     *
     * Y EL CODIGO NO SE EDITA: es la clave natural, y una clave natural que
     * se mueve deja la historia apuntando a otra cosa.
     */
    public function update(Request $request, string $taxonomy, int $master): JsonResponse
    {
        try {
            $datos = $request->validate([
                'name' => ['nullable', 'string'],
                'parent_id' => ['nullable', 'integer'],
            ]);
        } catch (ValidationException $fallo) {
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('taxonomies.datos_invalidos'),
            ], 422);
        }

        try {
            $this->catalogo()->rename(
                $taxonomy,
                $master,
                (string) ($datos['name'] ?? ''),
                $this->padre($datos),
            );
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        $maestro = $this->maestro($taxonomy, $master);

        $this->audit->recordFor(
            $request,
            self::ACCION_RENOMBRE,
            $taxonomy,
            $master,
            $this->contexto($maestro, $taxonomy),
        );

        return response()->json($maestro);
    }

    /**
     * APAGAR un maestro: deja de ofrecerse y SU FILA SE QUEDA (con su
     * historia). Los productos que la apuntan siguen apuntando a ella, y por
     * eso el producto no se rompe.
     */
    public function deactivate(Request $request, string $taxonomy, int $master): JsonResponse
    {
        try {
            $this->catalogo()->deactivate($taxonomy, $master);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        $maestro = $this->maestro($taxonomy, $master);

        $this->audit->recordFor(
            $request,
            self::ACCION_APAGADO,
            $taxonomy,
            $master,
            $this->contexto($maestro, $taxonomy),
        );

        return response()->json($maestro);
    }

    /**
     * ENCENDER un maestro apagado: la fila vuelve a ofrecerse y no le pasa
     * nada mas (apagar no quito nada: no habia vinculos que quitar).
     */
    public function activate(Request $request, string $taxonomy, int $master): JsonResponse
    {
        try {
            $this->catalogo()->activate($taxonomy, $master);
        } catch (DomainException $fallo) {
            return $this->falloDelDominio($fallo);
        }

        $maestro = $this->maestro($taxonomy, $master);

        $this->audit->recordFor(
            $request,
            self::ACCION_ENCENDIDO,
            $taxonomy,
            $master,
            $this->contexto($maestro, $taxonomy),
        );

        return response()->json($maestro);
    }

    /**
     * El DOMINIO de los maestros: el que tiene las reglas.
     */
    private function catalogo(): TaxonomyCatalog
    {
        return new TaxonomyCatalog($this->connection);
    }

    /**
     * LAS CUATRO TAXONOMIAS, con sus maestros.
     *
     * Y EL ORDEN es el del DOMINIO (`TaxonomyCatalog::TAXONOMIAS`): las cuatro
     * son la misma cosa con distinto nombre, y el orden es el del que las
     * declara, no uno escrito en la pantalla.
     *
     * @return list<array{
     *     key: string,
     *     has_parent: bool,
     *     masters: list<array{id: int, code: string, name: string, is_active: bool, parent_id: int|null}>
     * }>
     */
    private function taxonomias(): array
    {
        $taxonomias = [];

        foreach (TaxonomyCatalog::TAXONOMIAS as $nombre => $definicion) {
            $taxonomias[] = [
                'key' => $nombre,
                // SOLO LA CATEGORIA tiene padre: el arbol de categorias es lo
                // que el legacy tenia.
                'has_parent' => (bool) ($definicion['parent'] ?? false),
                'masters' => $this->catalogo()->all($nombre, true),
            ];
        }

        return $taxonomias;
    }

    /**
     * El MAESTRO de una taxonomia, tal y como lo ve el DOMINIO.
     *
     * Y SE DEVUELVE EL QUE EL DOMINIO DICE, no el que la peticion pedia: la
     * respuesta es el estado de AHORA, con el nombre que se guardo y con el
     * estado que tiene.
     *
     * @return array{id: int, code: string, name: string, is_active: bool, parent_id: int|null}
     */
    private function maestro(string $taxonomy, int $id): array
    {
        foreach ($this->catalogo()->all($taxonomy, true) as $maestro) {
            if ($maestro['id'] === $id) {
                return $maestro;
            }
        }

        // El maestro se acaba de escribir o de apagar: si no esta, el dominio
        // ya habria fallado. Esta linea no se alcanza, y se dice para que no
        // se crea que hay un camino sin comprobar.
        return [
            'id' => $id,
            'code' => '',
            'name' => '',
            'is_active' => false,
            'parent_id' => null,
        ];
    }

    /**
     * El PADRE de una categoria: lo que llega en la peticion.
     *
     * @param  array<string, mixed>  $datos
     */
    private function padre(array $datos): ?int
    {
        if (! isset($datos['parent_id']) || $datos['parent_id'] === null) {
            return null;
        }

        return (int) $datos['parent_id'];
    }

    /**
     * El CONTEXTO de la auditoria: que maestro se toco y como se llama.
     *
     * @param  array{id: int, code: string, name: string, is_active: bool, parent_id: int|null}  $maestro
     * @return array<string, mixed>
     */
    private function contexto(array $maestro, string $taxonomy): array
    {
        return [
            'taxonomy' => $taxonomy,
            'code' => $maestro['code'],
            'name' => $maestro['name'],
        ];
    }
}
