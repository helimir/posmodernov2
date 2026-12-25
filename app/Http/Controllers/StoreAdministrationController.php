<?php

namespace App\Http\Controllers;

use App\Domain\Exceptions\DomainException;
use App\Domain\Stores\BusinessStores;
use App\Domain\Stores\StoreEnrollment;
use App\Support\Audit\AuditWriter;
use App\Support\I18n\TranslationCatalog;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * La ADMINISTRACION de las TIENDAS: las del negocio, y el alta de una.
 *
 * REGLA que fija esta clase: *instalar una tienda es un ACTO de administracion,
 * y por eso tiene su propio permiso* (`store.create`, que **no** es
 * `store.update`: cambiar la configuracion de la tienda ACTIVA es
 * supervisar). Y el alta **dice lo que rechaza**, con el copy del catalogo: un
 * texto escrito en el controlador es un mensaje que nadie traduce y nadie
 * revisa.
 *
 * Y LA LISTA es la de `BusinessStores`: las tiendas DEL NEGOCIO. La tienda de
 * DEMOSTRACION no sale, porque no es una tienda del negocio (sus saldos no se
 * certifican nunca), y la regla es la misma que leen la puerta del arranque y
 * el selector del mostrador (F3-61 y F3-62).
 */
class StoreAdministrationController extends Controller
{
    /**
     * La ACCION de la auditoria: una tienda se ha dado de alta.
     */
    private const ACCION_ALTA = 'store.created';

    /**
     * La ENTIDAD de la auditoria.
     */
    private const ENTIDAD = 'store';

    public function __construct(
        private readonly Connection $connection,
        private readonly AuditWriter $audit,
    ) {}

    /**
     * La PANTALLA de las tiendas.
     *
     * EL CONTRATO de los props es el de
     * `resources/js/pages/stores/index.tsx`:
     *
     *  - `stores`: las tiendas del negocio, `{ id, name, code_name }`.
     *  - `countries`: los paises, `{ id, name, iso_code }`, para el selector.
     *
     * @return array<string, mixed>
     */
    public function index(Request $request): Response
    {
        return Inertia::render('stores/index', [
            'stores' => $this->tiendas(),
            'countries' => $this->paises(),
        ]);
    }

    /**
     * DA DE ALTA una tienda: su nombre, su codigo natural, su pais y su
     * inscripcion fiscal.
     *
     * Y LAS CINCO PIEZAS las pone el DOMINIO (`StoreEnrollment`): el reloj, la
     * inscripcion fiscal, el plan de cuentas por defecto y el medio de pago en
     * efectivo. El controlador no repite ninguna: una segunda copia de la
     * regla es una regla que se queda atras.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $datos = $request->validate([
                'name' => ['required', 'string', 'max:100'],
                'code_name' => ['required', 'string', 'max:55'],
                'country_id' => ['required', 'integer', Rule::exists('countries', 'id')],
                'tax_id' => ['required', 'string', 'max:250'],
            ]);
        } catch (ValidationException $fallo) {
            // EL CONTRATO DE ERROR de la API es un 422 con su `errorMsg`, y el
            // motivo sale del CATALOGO.
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->trans('stores.index.invalid_data'),
            ], 422);
        }

        try {
            $tiendaId = (new StoreEnrollment($this->connection))->enroll(
                name: (string) $datos['name'],
                codeName: (string) $datos['code_name'],
                countryId: (int) $datos['country_id'],
                taxId: (string) $datos['tax_id'],
            );
        } catch (DomainException $fallo) {
            // EL DOMINIO HABLA CODIGOS, y la frase vive en el catalogo: el
            // codigo se resuelve con `translateCode`, que es la misma tabla y
            // la misma cadena de respaldo.
            return response()->json([
                'errorMsg' => app(TranslationCatalog::class)->translateCode(
                    $fallo->errorCode(),
                    $fallo->parameters(),
                ),
            ], 422);
        }

        $this->audit->recordFor(
            $request,
            self::ACCION_ALTA,
            self::ENTIDAD,
            $tiendaId,
            [
                'code_name' => mb_strtoupper(trim((string) $datos['code_name'])),
                'country_id' => (int) $datos['country_id'],
            ],
        );

        return response()->json([
            'id' => $tiendaId,
            'name' => trim((string) $datos['name']),
            'code_name' => mb_strtoupper(trim((string) $datos['code_name'])),
            'country_id' => (int) $datos['country_id'],
        ], 201);
    }

    /**
     * Las TIENDAS DEL NEGOCIO: las que cuentan, y las que no.
     *
     * @return list<array{id: int, name: string, code_name: string|null}>
     */
    private function tiendas(): array
    {
        return (new BusinessStores($this->connection))->ofTheBusiness()['stores'];
    }

    /**
     * Los PAISES, para el selector: el pais es el que trae la moneda y el
     * regimen fiscal de la tienda.
     *
     * @return list<array{id: int, name: string, iso_code: string}>
     */
    private function paises(): array
    {
        return $this->connection->table('countries')
            ->orderBy('name')
            ->get(['id', 'name', 'iso_code'])
            ->map(fn ($fila): array => [
                'id' => (int) $fila->id,
                'name' => (string) $fila->name,
                'iso_code' => (string) $fila->iso_code,
            ])
            ->all();
    }
}
